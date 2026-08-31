<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\Media;
use App\Models\User;

class MediaAuthorization
{
    public function canAccess(User $user, string $entityType, string $entityId): bool
    {
        return $user->hasPermission(PermissionKey::InventoryView->value);
    }

    public function canRead(User $user, Media $media): bool
    {
        return $this->canAccess($user, $media->entity_type, $media->entity_id);
    }
}
