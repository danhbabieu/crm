<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(
        private readonly ProductPricingPolicy $pricing,
        private readonly AuditLogger $audit,
        private readonly ProductFieldAccess $fieldAccess,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(User $actor, array $attributes): Product
    {
        abort_unless($actor->hasPermission(PermissionKey::InventoryManage->value) || $actor->role?->key === 'ACCOUNTANT', 403);

        foreach (['rod_count','hammer_count'] as $count) {
            abort_if(isset($attributes[$count]) && !in_array($count,$this->fieldAccess->editableFields($actor),true),403);
        }
        return DB::transaction(function () use ($actor, $attributes) {
            $series = DB::table('product_number_series')->where('id', 1);
            $next = 1 + $series->lockForUpdate()->value('last_number');
            abort_if(isset($attributes['expected_code']) && (int) $attributes['expected_code'] !== $next, 409, 'Mã vừa được sử dụng. Vui lòng kiểm tra mã mới.');
            if (! $actor->hasPermission(PermissionKey::InventoryManage->value)) {
                $attributes = Arr::only($attributes, ['name', 'group', 'dimensions', 'rod_count', 'hammer_count', 'type', 'description', 'attributes', 'accessories', 'lot_id', 'collection_price', 'listing_price']);
            }
            $attributes['code'] = (string) $next;
            $series->update(['last_number' => $next]);
            $product = Product::create($this->editableAttributes($attributes));
            $product->comments()->create(['user_id'=>$actor->id,'body'=>'Tạo sản phẩm mã '.$product->code.'.']);
            $this->audit->record($actor, 'product.created', 'product', $product->id);

            app(NotificationRouter::class)->availableUpdate($product,$actor);
            return $product->fresh(['lot', 'coverMedia']);
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(Product $product, User $actor, array $attributes, ?string $priceNote = null): Product
    {
        abort_unless($attributes !== [], 422, 'Không có trường nào được gửi để cập nhật.');

        $fieldLabels = $this->fieldAccess->definitions();
        $priceFields = array_keys(ProductPricingPolicy::FIELDS);
        foreach (array_keys($attributes) as $field) {
            if (array_key_exists($field, $fieldLabels)) {
                abort_unless(in_array($field, $this->fieldAccess->editableFields($actor), true), 403);

                continue;
            }
            if (in_array($field, $priceFields, true)) {
                abort_unless($this->pricing->canEditPrices($actor), 403);

                continue;
            }
            abort_unless($actor->isOwner(), 403);
        }

        $trackedFields = array_keys($fieldLabels);
        $beforeDetails = [];
        foreach ($trackedFields as $field) {
            $beforeDetails[$field] = $product->getAttribute($field);
        }
        $before = $product->getAttributes();

        $product->fill($this->editableAttributes($attributes));
        $changed = array_keys($product->getDirty());
        $changedPrices = array_intersect($changed, $priceFields);
        $otherChanges = array_diff($changed, $priceFields);
        abort_if($priceNote !== null && $changedPrices === [], 422, 'Hãy đổi giá trước khi lưu ghi chú giá.');

        $product->save();

        foreach ($changedPrices as $field) {
            $this->audit->record($actor, "product.{$field}.changed", 'product', $product->id, [
                'before' => isset($before[$field]) ? (int) $before[$field] : null,
                'after' => $product->getAttribute($field),
                'note' => $priceNote,
            ]);
        }

        if ($otherChanges !== []) {
            $labels = array_values(array_intersect_key($fieldLabels, array_flip($otherChanges)));
            $product->comments()->create(['user_id' => $actor->id, 'body' => 'Cập nhật '.($labels ? implode(', ', $labels) : 'thông tin sản phẩm').'.']);
        }

        $router = app(NotificationRouter::class);
        foreach (['collection_price','listing_price'] as $field) {
            if (in_array($field,$changedPrices,true) && isset($before[$field])
                && $product->getAttribute($field) !== null && $product->getAttribute($field) < (int)$before[$field]) {
                $router->listingPriceDecreased($product,$actor,$field);
            }
        }
        if ($changedPrices === [] && $otherChanges !== []) $router->availableUpdate($product,$actor);

        $changes = [];
        foreach ($trackedFields as $field) {
            $after = $product->getAttribute($field);
            if ($beforeDetails[$field] !== $after) {
                $changes[$field] = ['before' => $beforeDetails[$field], 'after' => $after];
            }
        }
        if ($changes !== []) {
            $this->audit->record($actor, 'product.details.updated', 'product', $product->id, $changes);
        }

        foreach (['status', 'seller_id'] as $field) {
            if ($product->getAttribute($field) !== ($before[$field] ?? null)) {
                $this->audit->record($actor, "product.{$field}.changed", 'product', $product->id);
            }
        }

        return $product->fresh(['lot', 'coverMedia']);
    }

    /** @param array<string, mixed> $attributes */
    private function editableAttributes(array $attributes): array
    {
        return Arr::only($attributes, [
            'lot_id', 'source_seller_id', 'seller_id', 'code', 'name', 'group', 'type', 'brand', 'keywords',
            'accessories', 'aliases', 'rod_count', 'hammer_count', 'dimensions', 'attributes', 'description', 'notes',
            'purchase_price', 'collection_price', 'listing_price', 'is_public', 'status', 'body_status',
            'movement_status', 'cover_media_id',
        ]);
    }
}
