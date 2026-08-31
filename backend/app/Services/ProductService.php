<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Arr;

class ProductService
{
    public function __construct(
        private readonly ProductPricingPolicy $pricing,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(User $actor, array $attributes): Product
    {
        abort_unless($actor->hasPermission(PermissionKey::InventoryManage->value), 403);
        $product = Product::create($this->editableAttributes($attributes));
        $this->audit->record($actor, 'product.created', 'product', $product->id);

        return $product->fresh(['lot', 'coverMedia']);
    }

    /** @param array<string, mixed> $attributes */
    public function update(Product $product, User $actor, array $attributes): Product
    {
        abort_unless($actor->hasPermission(PermissionKey::InventoryManage->value), 403);
        $priceFields = ['purchase_price', 'collection_price'];
        foreach ($priceFields as $field) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }
            $allowed = $field === 'purchase_price'
                ? $this->pricing->canWritePurchase($actor, $product)
                : $this->pricing->canWriteCollection($actor, $product);
            abort_unless($allowed, 403);
            if ($product->getAttribute($field) !== $attributes[$field]) {
                $this->audit->record($actor, "product.{$field}.changed", 'product', $product->id, [
                    'before' => $product->getAttribute($field),
                    'after' => $attributes[$field],
                ]);
            }
        }

        $before = $product->getAttributes();
        $product->fill($this->editableAttributes($attributes));
        $product->save();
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
            'aliases', 'rod_count', 'hammer_count', 'dimensions', 'attributes', 'description', 'notes',
            'purchase_price', 'collection_price', 'listing_price', 'is_public', 'status', 'body_status',
            'movement_status', 'cover_media_id',
        ]);
    }
}
