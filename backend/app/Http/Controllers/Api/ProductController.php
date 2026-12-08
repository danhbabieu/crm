<?php

namespace App\Http\Controllers\Api;

use App\Enums\PermissionKey;
use App\Enums\ProductGroup;
use App\Enums\ProductStatus;
use App\Exceptions\InvalidMedia;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MaintenanceEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MediaPipeline;
use App\Services\NotificationRouter;
use App\Services\ProductFieldAccess;
use App\Services\ProductPricingPolicy;
use App\Services\StockLocation;
use App\Services\ProductSearch;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductSearch $search,
        private readonly ProductService $service,
        private readonly ProductPricingPolicy $pricing,
        private readonly ProductFieldAccess $fieldAccess,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters=$request->validate([
            'rod_count'=>'nullable|integer|between:1,20','hammer_count'=>'nullable|integer|between:1,20',
            'location_code'=>'nullable|in:STORE,CASE_WORK,SERVICE_QUEUE,TRANSIT,OTHER',
            'min_price'=>'nullable|integer|min:0','max_price'=>'nullable|integer|min:0',
        ]);
        $products = $this->search->search(
            $request->user(),
            $request->string('q')->value(),
            $request->string('group')->value(),
            $request->string('status')->value(),
            $request->string('sort')->value(),
            $request->string('direction')->value(),
            max(1,min(100000,$request->integer('page',1))),
            $request->string('work')->value(),
            $filters,
        );

        return response()->json(['data' => array_map(fn (Product $product): array => $this->payload($request->user(), $product), $products)]);
    }

    public function nextCode(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('inventory.manage') || $request->user()->role?->key === 'ACCOUNTANT', 403);

        return response()->json(['editable_fields'=>$this->fieldAccess->editableFields($request->user()),'code' => (string) (1 + DB::table('product_number_series')->where('id', 1)->value('last_number'))]);
    }

    public function comment(Request $request, Product $product): JsonResponse
    {
        $visible=Product::whereKey($product->id);
        $this->search->applyVisibility($visible,$request->user());
        abort_unless($visible->exists(),404);
        $data = $request->validate(['body' => 'required|string|max:2000']);
        $comment = DB::transaction(function () use ($product, $request, $data) {
            $comment = $product->comments()->create(['body' => $data['body'], 'user_id' => $request->user()->id]);
            app(NotificationRouter::class)->productActivity($product, $request->user(), $comment->body);

            return $comment;
        });

        return response()->json(['data' => $comment->load('author')], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['image' => ['nullable', 'file'], 'warehouse' => ['nullable', 'string', 'max:120']]);
        $request->validate(['location_code'=>['sometimes',Rule::in(array_keys(StockLocation::LABELS))],'location_note'=>'nullable|string|max:400']);
        $attributes = $this->validated($request);
        if ($request->filled('warehouse')) {
            $attributes['attributes']['warehouse'] = $request->input('warehouse');
        }
        try {
            $product = DB::transaction(function () use ($attributes, $request) {
                $product = $this->service->create($request->user(), $attributes);
                if ($request->filled('location_code')) {
                    StockLocation::move($product,$request->user(),$request->input('location_code'),$request->input('location_note'),'intake');
                }
                if ($request->hasFile('image')) {
                    $media = app(MediaPipeline::class)->store($request->file('image'), $request->user(), 'product', (string) $product->id);
                    $product->update(['cover_media_id' => $media->id]);
                }

                return $product;
            });
        } catch (InvalidMedia $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['data' => $this->payload($request->user(), $product)], 201);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $visible=Product::whereKey($product->id);
        $this->search->applyVisibility($visible,$request->user());
        abort_unless($visible->exists(),404);

        return response()->json(['data' => $this->payload($request->user(), $product->load(['lot', 'coverMedia']), includePriceHistory: true)]);
    }

    public function technicians(): JsonResponse
    {
        return response()->json(['data' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function location(Request $request, Product $product): JsonResponse
    {
        $actor=$request->user();
        abort_unless($actor->overseesInventory(),403);
        $data=$request->validate(['location_code'=>['required',Rule::in(array_keys(StockLocation::LABELS))],
            'location_note'=>'nullable|string|max:400','revision'=>'required|integer|min:0']);
        return DB::transaction(function()use($actor,$product,$data){
            $locked=Product::lockForUpdate()->findOrFail($product->id);
            abort_unless((int)$locked->location_revision===(int)$data['revision'],409,'Vị trí vừa thay đổi. Tải lại sản phẩm trước khi lưu.');
            StockLocation::move($locked,$actor,$data['location_code'],$data['location_note']??null,'manual');
            return response()->json(['data'=>$this->payload($actor,$locked)]);
        });
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $fields = $this->validated($request, true);
        $priceNote = $request->validate(['price_note' => 'sometimes|nullable|string|max:500'])['price_note'] ?? null;
        if ($priceNote !== null) {
            abort_unless($this->pricing->canEditPrices($request->user()), 403);
            abort_if(array_intersect(array_keys($fields), array_keys(ProductPricingPolicy::FIELDS)) === [], 422, 'Hãy đổi giá trước khi lưu ghi chú giá.');
        }
        $maintenance = $request->validate(['notify_id'=>'sometimes|nullable|integer|exists:users,id','maintenance_paid' => 'sometimes|boolean', 'expected_movement_id' => 'sometimes|nullable|uuid', 'case_done' => 'sometimes|boolean', 'technician_id' => 'sometimes|nullable|integer|exists:users,id']);
        $product = DB::transaction(function () use ($product, $request, $fields, $maintenance, $priceNote) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($fields || ! $maintenance) {
                $locked = $this->service->update($locked, $request->user(), $fields, $priceNote);
            }
            if ($maintenance) {
                abort_unless(\App\Services\MaintenanceService::canWork($request->user(), $locked), 403);
                if (array_key_exists('maintenance_paid', $maintenance)) {
                    abort_unless(\App\Services\CashJournal::manager($request->user()),403);
                    abort_unless(array_key_exists('expected_movement_id', $maintenance)
                        && $locked->movementEvent?->id === $maintenance['expected_movement_id'], 409, 'Bảo dưỡng đã thay đổi. Vui lòng tải lại.');
                }
                $oldEvent = $locked->movementEvent;
                $oldSpa = $locked->body_status;
                $oldMovement = $locked->movement_status;
                if (array_key_exists('case_done', $maintenance)) {
                    $this->recordWork($locked, $request->user(), 'BODY_SPA', 'body_status', $maintenance['case_done'] ? 'DA_SPA' : 'CHUA_SPA', null);
                }
                if (array_key_exists('technician_id', $maintenance)) {
                    if ($oldEvent?->paid && (int)$oldEvent->assignee_id !== (int)$maintenance['technician_id'])
                        abort(409, 'Bảo dưỡng đã thanh toán.');
                    $id = $maintenance['technician_id'] === null ? null : (int)$maintenance['technician_id'];
                    $this->recordWork($locked, $request->user(), 'MOVEMENT', 'movement_status', $id ? 'DA_BAO_DUONG' : 'CHUA_BAO_DUONG', $id);
                }
                if (array_key_exists('maintenance_paid', $maintenance)) {
                    $event = $locked->movementEvent()->first();
                    abort_unless($locked->movement_status === 'DA_BAO_DUONG' && $event?->assignee_id, 422);
                    $paid = (bool) $maintenance['maintenance_paid'];
                    if ((bool) $event->paid !== $paid) {
                        abort(422, 'Ghi nhận thanh toán tại Công thợ, kèm phiếu chi.');
                    }
                }
                $newEvent = $locked->movementEvent()->with('assignee')->first();
                $changes = [];
                if ($oldSpa !== $locked->body_status) $changes[] = $locked->body_status === 'DA_SPA' ? 'Đã Spa' : 'Chưa Spa';
                if ($oldEvent?->assignee_id !== $newEvent?->assignee_id || $oldMovement !== $locked->movement_status) {
                    $changes[] = 'Bảo dưỡng: '.($oldEvent?->assignee?->name ?? 'Chưa ghi người').' → '.($newEvent?->assignee?->name ?? 'Chưa bảo dưỡng');
                }
                if ((bool)$oldEvent?->paid !== (bool)$newEvent?->paid) $changes[] = $newEvent?->paid ? 'Đã thanh toán bảo dưỡng' : 'Chưa thanh toán bảo dưỡng';
                if ($changes) app(NotificationRouter::class)->maintenanceHistory($locked,$request->user(),implode('. ',$changes),[$oldEvent?->assignee_id,$newEvent?->assignee_id,$maintenance['notify_id'] ?? null]);
            }

            return $locked->fresh();
        });

        return response()->json(['data' => $this->payload($request->user(), $product, includePriceHistory: true)], 200);
    }

    private function recordWork(Product $product, User $actor, string $type, string $field, string $status, ?int $technician): void
    {
        $previous = $product->getAttribute($field);
        if ($previous === $status && ($type !== 'MOVEMENT' || $product->movementEvent?->assignee_id === $technician)) {
            return;
        }
        MaintenanceEvent::create([
            'id' => (string) Str::uuid7(), 'product_id' => $product->id, 'type' => $type,
            'from_status' => $previous, 'to_status' => $status, 'actor_id' => $actor->id,
            'assignee_id' => $technician, 'occurred_at' => now(),
        ]);
        $product->update([$field => $status]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes'] : ['required'];

        return $request->validate([
            'lot_id' => [$partial ? 'sometimes' : 'required', 'integer', 'exists:lots,id'],
            'source_seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'code' => ['prohibited'],
            'expected_code' => $partial ? ['prohibited'] : ['sometimes', 'integer', 'min:1'],
            'name' => [...$required, 'string', 'max:200'],
            'group' => [...$required, Rule::enum(ProductGroup::class)],
            'type' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'keywords' => ['nullable', 'array'],
            'aliases' => ['nullable', 'array'],
            'accessories' => ['nullable', 'array', 'list', 'max:30'],
            'accessories.*' => ['required', 'string', 'max:120', 'distinct'],
            'rod_count' => ['nullable', 'integer', 'between:1,20'],
            'hammer_count' => ['nullable', 'integer', 'between:1,20'],
            'dimensions' => ['nullable', 'array'],
            'attributes' => ['nullable', 'array'],
            'description' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'purchase_price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'collection_price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'listing_price' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'is_public' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'body_status' => ['sometimes', 'string', 'max:30'],
            'movement_status' => ['sometimes', 'string', 'max:30'],
            'cover_media_id' => ['nullable', 'uuid', 'exists:media,id'],
        ]);
    }

    /** @return array<string, mixed> */
    public function payload(User $user, Product $product, bool $includePriceHistory = false): array
    {
        $data = [
            'id' => $product->id,
            'lot_id' => $product->lot_id,
            'location_code'=>$product->location_code,'location_note'=>$product->location_note,'location_revision'=>(int)$product->location_revision,
            'can_move'=>$user->overseesInventory(),
            'lot_label' => $product->lot ? trim(($product->lot->arrived_on?->format('d/m/Y') ?? '').' · '.$product->lot->display_name) : null,
            'code' => $product->code,
            'name' => $product->name,
            'group' => $product->group,
            'type' => $product->type,
            'brand' => $product->brand,
            'keywords' => $product->keywords,
            'aliases' => $product->aliases,
            'accessories' => $product->accessories,
            'rod_count' => $product->rod_count,
            'hammer_count' => $product->hammer_count,
            'dimensions' => $product->dimensions,
            'attributes' => $product->attributes,
            'description' => $product->description,
            'notes' => $product->notes,
            'spa_media_id' => $product->spaPhotoEvent?->media_id,
            'maintenance_person' => $product->movement_status === 'DA_BAO_DUONG' ? $product->movementEvent?->assignee?->only(['id', 'name']) : null,
            ...($user->hasPermission('maintenance.manage') ? [
                'maintenance_paid' => (bool) $product->movementEvent?->paid,
                'movement_event_id' => $product->movementEvent?->id,
            ] : []),
            'maintenance_updated_at' => $product->movementEvent?->occurred_at?->toISOString(),
            'can_update_maintenance_payment' => \App\Services\CashJournal::manager($user),
            'can_update_spa' => \App\Services\MaintenanceService::canWork($user, $product),
            'comments' => $product->loadMissing('comments.author')->comments,
            'status' => $product->status?->value,
            'body_status' => $product->body_status,
            'movement_status' => $product->movement_status,
            'cover_media_id' => $product->cover_media_id,
            'seller_id' => $product->seller_id,
            'reservation_expires_at' => $product->status === ProductStatus::Reserved ? $product->activeReservation?->expires_at?->toISOString() : null,
            'reserved_by' => $product->status === ProductStatus::Reserved && $product->seller !== null
                ? ['id' => $product->seller->id, 'name' => $product->seller->name]
                : null,
            'status_by' => in_array($product->status, [ProductStatus::Reserved, ProductStatus::Confirmed], true) && $product->seller !== null
                ? ['id' => $product->seller->id, 'name' => $product->seller->name]
                : null,
            'editable_fields' => $this->fieldAccess->editableFields($user),
        ];
        if ($user->role?->key === 'SELLER') {
            unset($data['lot_id'],$data['lot_label']);
            $data['editable_fields']=array_values(array_diff($data['editable_fields'],['lot_id']));
        }
        $hideSoldPrice = $user->role?->key === 'SELLER'
            && !in_array($product->status->value,['AVAILABLE','RESERVED'],true)
            && $product->seller_id !== $user->id;
        if (!$hideSoldPrice && $this->pricing->canViewPurchase($user)) {
            $data['purchase_price'] = $product->purchase_price;
        }
        if (!$hideSoldPrice && $this->pricing->canViewCollection($user)) {
            $data['collection_price'] = $product->collection_price;
        }
        if (!$hideSoldPrice && ($user->isOwner() || $user->hasPermission(PermissionKey::InventoryView->value))) {
            $data['listing_price'] = $product->listing_price;
        }

        $data['can_edit_prices'] = $this->pricing->canEditPrices($user);
        if ($includePriceHistory) {
            $actions = [];
            foreach (ProductPricingPolicy::FIELDS as $field => $label) {
                $actions["product.{$field}.changed"] = $label;
            }
            $data['price_history'] = AuditLog::query()->with('actor:id,name')
                ->where('entity_type', 'product')->where('entity_id', (string) $product->id)
                ->whereIn('action', array_keys($actions))->latest('id')->get()
                ->filter(function(AuditLog $entry) use ($data,$hideSoldPrice) {
                    if ($data['can_edit_prices']) return true;
                    $before=$entry->metadata['before']??null;
                    $after=$entry->metadata['after']??null;
                    return !$hideSoldPrice && $entry->action !== 'product.purchase_price.changed'
                        && $before !== null && $after !== null && $after < $before;
                })->values()
                ->map(fn (AuditLog $entry): array => [
                    'id' => $entry->id, 'label' => $actions[$entry->action], 'actor' => $entry->actor?->name,
                    'before' => $entry->metadata['before'] ?? null, 'after' => $entry->metadata['after'] ?? null,
                    'note' => $data['can_edit_prices'] ? ($entry->metadata['note'] ?? null) : null, 'occurred_at' => $entry->occurred_at->toISOString(),
                ]);
        }

        return $data;
    }
}
