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
    public function search(User $user, ?string $query = null, ?string $group = null, ?string $status = null): array
    {
        $builder = Product::query()->with(['coverMedia', 'lot', 'seller']);
        $this->applyVisibility($builder, $user);

        if ($group !== null && $group !== '') {
            $builder->where('group', $group);
        }
        if ($status !== null && $status !== '') {
            $builder->where('status', $status);
        }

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

        return $builder->orderByDesc('products.updated_at')->limit(50)->get()->all();
    }

    private function applyVisibility(Builder $builder, User $user): void
    {
        if ($user->isOwner() || $user->hasPermission('pricing.purchase.view')) {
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
