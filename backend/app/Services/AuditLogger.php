<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        ?User $actor,
        string $action,
        string $entityType,
        string|int $entityId,
        ?array $metadata = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
