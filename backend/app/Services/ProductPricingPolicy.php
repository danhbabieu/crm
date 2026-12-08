<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\User;

class ProductPricingPolicy
{
    public function canViewPurchase(User $user): bool
    {
        return $user->hasPermission(PermissionKey::PurchasePriceView->value);
    }

    public function canViewCollection(User $user): bool
    {
        return $user->hasPermission(PermissionKey::CollectionPriceView->value);
    }

    public function canViewListing(User $user): bool
    {
        return $user->isOwner() || $user->hasPermission(PermissionKey::InventoryView->value);
    }

    public const FIELDS = [
        'purchase_price' => 'Giá nhập',
        'collection_price' => 'Giá thu',
        'listing_price' => 'Giá đăng',
    ];

    public function canEditPrices(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->role?->key === 'ACCOUNTANT');
    }
}
