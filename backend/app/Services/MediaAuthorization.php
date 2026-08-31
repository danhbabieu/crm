<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Models\MaintenanceEvent;
use App\Models\Media;
use App\Models\Product;
use App\Models\User;

class MediaAuthorization
{
    public function canAccess(User $user, string $entityType, string $entityId): bool
    {
        if (! $user->hasPermission(PermissionKey::InventoryView->value)) {
            return false;
        }

        $product = $entityType === 'product'
            ? Product::query()->find($entityId)
            : ($entityType === 'maintenance_event' ? MaintenanceEvent::query()->find($entityId)?->product : null);
        if (! $product) {
            return false;
        }
        if ($user->isOwner() || $user->hasPermission(PermissionKey::PurchasePriceView->value)) {
            return true;
        }

        return in_array($product->status, [ProductStatus::Available, ProductStatus::Reserved], true)
            || (in_array($product->status, [ProductStatus::Confirmed, ProductStatus::Sold], true)
                && $product->seller_id === $user->id);
    }

    public function canRead(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media->entity_type, $media->entity_id);
    }
}
