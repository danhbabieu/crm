<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProductGroup;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductPricingPolicy;
use App\Services\ProductSearch;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductSearch $search,
        private readonly ProductService $service,
        private readonly ProductPricingPolicy $pricing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $products = $this->search->search(
            $request->user(),
            $request->string('q')->value(),
            $request->string('group')->value(),
            $request->string('status')->value(),
        );

        return response()->json(['data' => array_map(fn (Product $product): array => $this->payload($request->user(), $product), $products)]);
    }

    public function store(Request $request): JsonResponse
    {
        $product = $this->service->create($request->user(), $this->validated($request));

        return response()->json(['data' => $this->payload($request->user(), $product)], 201);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        abort_unless(collect($this->search->search($request->user(), $product->code))->contains('id', $product->id), 404);

        return response()->json(['data' => $this->payload($request->user(), $product->load(['lot', 'coverMedia']))]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $product = $this->service->update($product, $request->user(), $this->validated($request, true));

        return response()->json(['data' => $this->payload($request->user(), $product)], 200);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes'] : ['required'];

        return $request->validate([
            'lot_id' => ['nullable', 'integer', 'exists:lots,id'],
            'source_seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'seller_id' => ['nullable', 'integer', 'exists:users,id'],
            'code' => [...$required, 'string', 'max:120', Rule::unique('products', 'code')->ignore($request->route('product'))],
            'name' => [...$required, 'string', 'max:200'],
            'group' => [...$required, Rule::enum(ProductGroup::class)],
            'type' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'keywords' => ['nullable', 'array'],
            'aliases' => ['nullable', 'array'],
            'rod_count' => ['nullable', 'integer', 'min:0', 'max:100'],
            'hammer_count' => ['nullable', 'integer', 'min:0', 'max:100'],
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
    private function payload(User $user, Product $product): array
    {
        $data = [
            'id' => $product->id,
            'lot_id' => $product->lot_id,
            'code' => $product->code,
            'name' => $product->name,
            'group' => $product->group,
            'type' => $product->type,
            'brand' => $product->brand,
            'keywords' => $product->keywords,
            'aliases' => $product->aliases,
            'rod_count' => $product->rod_count,
            'hammer_count' => $product->hammer_count,
            'dimensions' => $product->dimensions,
            'attributes' => $product->attributes,
            'description' => $product->description,
            'notes' => $product->notes,
            'status' => $product->status?->value,
            'body_status' => $product->body_status,
            'movement_status' => $product->movement_status,
            'cover_media_id' => $product->cover_media_id,
            'seller_id' => $product->seller_id,
            'reserved_by' => $product->status === ProductStatus::Reserved && $product->seller !== null
                ? ['id' => $product->seller->id, 'name' => $product->seller->name]
                : null,
        ];
        if ($this->pricing->canViewPurchase($user)) {
            $data['purchase_price'] = $product->purchase_price;
        }
        if ($this->pricing->canViewCollection($user)) {
            $data['collection_price'] = $product->collection_price;
        }
        if ($this->pricing->canViewListing($user)) {
            $data['listing_price'] = $product->listing_price;
        }

        return $data;
    }
}
