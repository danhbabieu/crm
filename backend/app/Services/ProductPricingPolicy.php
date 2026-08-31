<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\Product;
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
        return $user->hasPermission(PermissionKey::InventoryManage->value);
    }

    public function canWritePurchase(User $user, Product $product): bool
    {
        return $user->isOwner()
            || ($user->hasPermission(PermissionKey::PurchasePriceWrite->value) && $product->purchase_price === null);
    }

    public function canWriteCollection(User $user, Product $product): bool
    {
        return $user->isOwner()
            || ($user->hasPermission(PermissionKey::CollectionPriceWrite->value) && $product->collection_price === null);
    }
}
