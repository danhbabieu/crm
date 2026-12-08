<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ProductSearch
{
    public function __construct(private readonly SearchNormalizer $normalizer) {}

    /** @return array<int, Product> */
    public function search(User $user, ?string $query = null, ?string $group = null, ?string $status = null, string $sort = '', string $direction = 'asc', int $page = 1, string $work = '', array $filters = []): array
    {
        $builder = Product::query()->with(['coverMedia', 'lot', 'seller', 'comments.author', 'activeReservation', 'spaPhotoEvent:id,product_id,media_id', 'movementEvent.assignee:id,name']);
        $this->applyVisibility($builder, $user);

        if ($group !== null && $group !== '') {
            $builder->where('group', $group);
        }
        if ($status !== null && $status !== '') {
            $builder->where('status', $status);
        }

        if ($work === 'held') {
            $builder->where('seller_id', $user->id)->where('status', 'RESERVED');
        }
        if ($work === 'incomplete') {
            abort_unless($user->overseesInventory(), 403);
            $builder->whereIn('status', ['CONFIRMED', 'RESERVED', 'AVAILABLE'])
                ->where(function (Builder $q) use ($user) {
                    $q->whereNull('cover_media_id')->orWhereNull('listing_price')->orWhereNull('accessories')->orWhereNull('lot_id');
                    if ($user->hasPermission('pricing.purchase.view')) $q->orWhereNull('purchase_price');
                    if ($user->hasPermission('pricing.collection.view')) $q->orWhereNull('collection_price');
                })->orderByRaw("CASE status WHEN 'CONFIRMED' THEN 0 WHEN 'RESERVED' THEN 1 ELSE 2 END");
        }

        foreach (['rod_count','hammer_count','location_code'] as $field) {
            if (isset($filters[$field])) $builder->where($field,$filters[$field]);
        }
        if (isset($filters['min_price'])) $builder->where('collection_price','>=',$filters['min_price']);
        if (isset($filters['max_price'])) $builder->where('collection_price','<=',$filters['max_price']);

        $normalized = $this->normalizer->normalize((string) $query);
        if ($normalized !== '') {
            $tokens = array_values(array_filter(explode(' ', $normalized)));
            $builder->where(function (Builder $query) use ($tokens): void {
                foreach ($tokens as $token) {
                    $query->where('search_document', 'like', "%{$token}%");
                }
            });
            $builder->orderByRaw('CASE WHEN code_normalized = ? THEN 0 ELSE 1 END', [$normalized]);
        }

        if (in_array($sort,['listing_price','collection_price','rod_count','hammer_count','arrived_on'],true)) {
            if ($sort === 'arrived_on') {
                $builder->leftJoin('lots','lots.id','=','products.lot_id')->select('products.*');
                $column = 'lots.arrived_on';
            } else {
                $column = 'products.'.$sort;
            }
            $builder->orderByRaw("$column IS NULL")->orderBy($column,$direction === 'desc' ? 'desc':'asc');
        }
        return $builder->orderByDesc('products.updated_at')->orderByDesc('products.id')->offset(($page-1)*50)->limit(50)->get()->all();
    }

    public function applyVisibility(Builder $builder, User $user): void
    {
        if ($user->overseesInventory()) {
            return;
        }

        $builder->where(function (Builder $query) use ($user): void {
            $query->whereIn('status', [ProductStatus::Available->value, ProductStatus::Reserved->value])
                ->orWhere(function (Builder $confirmed) use ($user): void {
                    $confirmed->whereIn('status', [ProductStatus::Confirmed->value, ProductStatus::Sold->value])
                        ->where('seller_id', $user->id);
                });
        });
    }
}
