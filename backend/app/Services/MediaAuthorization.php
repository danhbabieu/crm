<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Models\MaintenanceEvent;
use App\Models\Media;
use App\Models\Order;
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
        if ($user->overseesInventory()) {
            return true;
        }

        return in_array($product->status, [ProductStatus::Available, ProductStatus::Reserved], true)
            || (in_array($product->status, [ProductStatus::Confirmed, ProductStatus::Sold], true)
                && $product->seller_id === $user->id);
    }

    public function canRead(User $user, Media $media): bool
    {
        if ($this->canAccess($user, $media->entity_type, $media->entity_id)) return true;
        if (!$user->hasPermission('delivery.view')) return false;

        return Order::whereHas('items.product',fn($q)=>$q->where('cover_media_id',$media->id))
            ->where(function($query) use ($user) {
                $query->where('confirmed_at','>=',now()->subDays(28))
                    ->orWhere(function($overdue) use ($user) {
                        $overdue->where('confirmed_at','<',now()->subDays(20))
                            ->whereIn('board_stage',['WAITING','TRANSIT','DELIVERED','FAILED']);
                        if (!CashJournal::manager($user)) $overdue->where(fn($q)=>$q->where('seller_id',$user->id)
                            ->orWhereHas('delivery',fn($d)=>$d->where('assigned_to_id',$user->id)));
                    });
            })->exists();
    }
}
