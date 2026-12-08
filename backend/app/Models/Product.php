<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Services\SearchNormalizer;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'lot_id', 'source_seller_id', 'seller_id', 'code', 'name', 'group', 'type', 'brand', 'keywords',
    'accessories', 'aliases', 'rod_count', 'hammer_count', 'dimensions', 'attributes', 'description', 'notes',
    'purchase_price', 'collection_price', 'listing_price', 'is_public', 'status', 'body_status',
    'movement_status', 'cover_media_id', 'search_document', 'code_normalized',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $product): void {
            $normalizer = app(SearchNormalizer::class);
            $product->code_normalized = $normalizer->normalize((string) $product->code);
            $product->search_document = $normalizer->document([
                $product->code,
                $product->name,
                $product->group,
                $product->type,
                $product->brand,
                $product->keywords,
                $product->aliases,
                $product->rod_count,
                $product->hammer_count,
                $product->dimensions,
                $product->attributes,
                $product->description,
                $product->notes,
            ]);
        });
    }

    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sourceSeller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'source_seller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function activeReservation(): HasOne
    {
        return $this->hasOne(Reservation::class)->where('is_active', true);
    }

    public function spaPhotoEvent(): HasOne
    {
        return $this->hasOne(MaintenanceEvent::class)->where('type', 'BODY_SPA')
            ->whereNotNull('media_id')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function movementEvent(): HasOne
    {
        return $this->hasOne(MaintenanceEvent::class)->where('type', 'MOVEMENT')
            ->orderByDesc('occurred_at')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProductComment::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'aliases' => 'array',
            'accessories' => 'array',
            'dimensions' => 'array',
            'attributes' => 'array',
            'purchase_price' => 'integer',
            'collection_price' => 'integer',
            'listing_price' => 'integer',
            'is_public' => 'boolean',
            'status' => ProductStatus::class,
        ];
    }
}
