<?php

namespace Database\Factories;

use App\Enums\ProductGroup;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'lot_id' => null,
            'source_seller_id' => null,
            'seller_id' => null,
            'code' => fake()->unique()->bothify('PRD-####'),
            'name' => 'Đồng hồ thử nghiệm',
            'group' => ProductGroup::Other->value,
            'type' => null,
            'brand' => null,
            'keywords' => [],
            'aliases' => [],
            'rod_count' => null,
            'hammer_count' => null,
            'dimensions' => [],
            'attributes' => [],
            'description' => null,
            'notes' => null,
            'purchase_price' => null,
            'collection_price' => null,
            'listing_price' => null,
            'is_public' => false,
            'status' => ProductStatus::Available,
            'body_status' => 'CHUA_SPA',
            'movement_status' => 'CHUA_BAO_DUONG',
            'cover_media_id' => null,
            'search_document' => '',
        ];
    }
}
