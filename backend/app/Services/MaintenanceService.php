<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\MaintenanceEvent;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaintenanceService
{
    public function __construct(
        private readonly MediaPipeline $mediaPipeline,
        private readonly AuditLogger $audit,
        private readonly NotificationRouter $notifications,
    ) {}

    public static function canWork(User $actor, Product $product): bool
    {
        return $actor->hasPermission('maintenance.manage') && ($actor->overseesInventory()
            || (int) $product->seller_id === $actor->id || (int) $product->movementEvent?->assignee_id === $actor->id);
    }

    /** @return array{product: Product, event: MaintenanceEvent} */
    public function completeBodySpa(Product $product, User $actor, UploadedFile $image, ?int $assigneeId = null): array
    {

        return DB::transaction(function () use ($product, $actor, $image, $assigneeId): array {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            abort_unless(self::canWork($actor, $product), 403);
            abort_if($product->body_status !== 'CHUA_SPA', 422, 'Sản phẩm đã hoàn tất spa vỏ.');
            $event = MaintenanceEvent::create([
                'id' => (string) Str::uuid(),
                'product_id' => $product->id,
                'type' => 'BODY_SPA',
                'from_status' => 'CHUA_SPA',
                'to_status' => 'DA_SPA',
                'actor_id' => $actor->id,
                'assignee_id' => $assigneeId,
                'occurred_at' => now(),
            ]);
            $media = $this->mediaPipeline->store($image, $actor, 'maintenance_event', (string) $event->id);
            $event->update(['media_id' => $media->id]);
            $product->update(['body_status' => 'DA_SPA']);
            $this->audit->record($actor, 'product.body_spa.completed', 'product', $product->id, [
                'maintenance_event_id' => $event->id,
                'media_id' => $media->id,
                'assignee_id' => $assigneeId,
            ]);
            $this->notifications->maintenanceCompleted($event->fresh(['assignee']), $actor);

            return [
                'product' => $product->fresh(),
                'event' => $event->fresh(['media', 'actor', 'assignee']),
            ];
        });
    }

    /** @return array{product: Product, event: MaintenanceEvent} */
    public function completeMovement(Product $product, User $actor, ?string $notes = null, ?int $assigneeId = null): array
    {

        return DB::transaction(function () use ($product, $actor, $notes, $assigneeId): array {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            abort_unless(self::canWork($actor, $product), 403);
            abort_if($product->movement_status !== 'CHUA_BAO_DUONG', 422, 'Sản phẩm đã hoàn tất bảo dưỡng máy.');
            $event = MaintenanceEvent::create([
                'id' => (string) Str::uuid(),
                'product_id' => $product->id,
                'type' => 'MOVEMENT',
                'from_status' => 'CHUA_BAO_DUONG',
                'to_status' => 'DA_BAO_DUONG',
                'actor_id' => $actor->id,
                'assignee_id' => $assigneeId,
                'notes' => $notes,
                'occurred_at' => now(),
            ]);
            $product->update(['movement_status' => 'DA_BAO_DUONG']);
            $this->audit->record($actor, 'product.movement_maintenance.completed', 'product', $product->id, [
                'maintenance_event_id' => $event->id,
                'assignee_id' => $assigneeId,
            ]);
            $this->notifications->maintenanceCompleted($event->fresh(['assignee']), $actor);

            return ['product' => $product->fresh(), 'event' => $event->fresh()];
        });
    }
}
