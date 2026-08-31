<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Models\ApprovedDevice;
use App\Models\Delivery;
use App\Models\MaintenanceEvent;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Models\Reservation;
use App\Models\ReturnEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationRouter
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** @param array{recipients: array<int, User>, exclude?: array<int, User>, title: string, body: string, target_type: string, target_id: string, data?: array<string, mixed>} $message */
    public function send(string $type, array $message): void
    {
        $excluded = collect($message['exclude'] ?? [])->map(fn (User $user): int => $user->id)->all();
        foreach ($message['recipients'] as $recipient) {
            if (in_array($recipient->id, $excluded, true)) {
                continue;
            }
            $this->notifications->create($recipient, $type, $message['title'], $message['body'], $message['target_type'], $message['target_id'], $message['data'] ?? []);
        }
    }

    public function reservationCreated(Reservation $reservation): void
    {
        $this->send('reservation.created', [
            'recipients' => $this->usersWith(PermissionKey::PurchasePriceView),
            'exclude' => [$reservation->user],
            'title' => 'Sản phẩm vừa được tạm chốt',
            'body' => "Sản phẩm {$reservation->product->code} đã được tạm chốt.",
            'target_type' => 'product',
            'target_id' => (string) $reservation->product_id,
        ]);
    }

    public function orderConfirmed(Order $order): void
    {
        $this->send('order.confirmed', [
            'recipients' => $this->usersWith(PermissionKey::PurchasePriceView),
            'exclude' => [$order->seller],
            'title' => 'Đơn hàng đã chốt',
            'body' => "Đơn #{$order->id} đã được chốt với {$order->items->count()} sản phẩm.",
            'target_type' => 'order',
            'target_id' => (string) $order->id,
        ]);
    }

    public function deliveryUpdated(Delivery $delivery, User $actor): void
    {
        $recipients = collect($this->usersWith(PermissionKey::PurchasePriceView)->all())
            ->merge(collect([$delivery->order->seller, $delivery->assignedTo]))
            ->filter()
            ->unique('id')
            ->values()
            ->all();
        $this->send('delivery.updated', [
            'recipients' => $recipients,
            'exclude' => [$actor],
            'title' => 'Trạng thái giao hàng đã cập nhật',
            'body' => "Đơn #{$delivery->order_id}: {$delivery->status->value}.",
            'target_type' => 'delivery',
            'target_id' => (string) $delivery->id,
        ]);
    }

    public function orderFunded(Order $order, User $actor): void
    {
        $this->send('fund.received', [
            'recipients' => [$order->seller],
            'exclude' => [$actor],
            'title' => 'Đơn hàng đã nhập quỹ',
            'body' => "Đơn #{$order->id} đã được ghi nhận tiền thu.",
            'target_type' => 'order',
            'target_id' => (string) $order->id,
        ]);
    }

    public function handoverCreated(OwnerHandover $handover, User $actor): void
    {
        $this->send('handover.created', [
            'recipients' => $this->usersWith(PermissionKey::FinanceApprove),
            'exclude' => [$actor],
            'title' => 'Có phiếu bàn giao chờ nhận',
            'body' => "Phiếu bàn giao #{$handover->id} tổng {$handover->total_amount} đồng.",
            'target_type' => 'owner_handover',
            'target_id' => (string) $handover->id,
        ]);
    }

    public function handoverReceived(OwnerHandover $handover): void
    {
        $this->send('handover.received', [
            'recipients' => [$handover->createdBy],
            'title' => 'Chủ đã nhận bàn giao',
            'body' => "Phiếu bàn giao #{$handover->id} đã được nhận.",
            'target_type' => 'owner_handover',
            'target_id' => (string) $handover->id,
        ]);
    }

    public function returnCreated(ReturnEvent $returnEvent): void
    {
        $returnEvent->loadMissing('order.seller');
        $this->send('return.created', [
            'recipients' => collect($this->usersWith(PermissionKey::InventoryManage)->all())
                ->merge(collect([$returnEvent->order?->seller]))
                ->filter()
                ->unique('id')
                ->values()
                ->all(),
            'title' => 'Có hàng trả lại',
            'body' => "Sản phẩm #{$returnEvent->product_id} đã được ghi nhận trả hàng.",
            'target_type' => 'product',
            'target_id' => (string) $returnEvent->product_id,
        ]);
    }

    public function maintenanceCompleted(MaintenanceEvent $event, User $actor): void
    {
        $this->send('maintenance.completed', [
            'recipients' => collect($this->usersWith(PermissionKey::PurchasePriceView)->all())
                ->merge(collect([$event->assignee]))
                ->filter()
                ->unique('id')
                ->values()
                ->all(),
            'exclude' => [$actor],
            'title' => 'Đã cập nhật bảo dưỡng',
            'body' => "Sản phẩm #{$event->product_id} đã cập nhật {$event->type}.",
            'target_type' => 'product',
            'target_id' => (string) $event->product_id,
        ]);
    }

    public function deviceApproved(ApprovedDevice $device): void
    {
        $this->send('device.approved', [
            'recipients' => [$device->user],
            'title' => 'Thiết bị đã được duyệt',
            'body' => "Thiết bị {$device->name} đã được Chủ duyệt.",
            'target_type' => 'approved_device',
            'target_id' => (string) $device->id,
        ]);
    }

    public function deviceRevoked(ApprovedDevice $device): void
    {
        $this->send('device.revoked', [
            'recipients' => [$device->user],
            'title' => 'Thiết bị đã bị thu hồi',
            'body' => "Thiết bị {$device->name} không còn được phép truy cập.",
            'target_type' => 'approved_device',
            'target_id' => (string) $device->id,
        ]);
    }

    /** @return Collection<int, User> */
    private function usersWith(PermissionKey $permission): Collection
    {
        return User::query()->where('is_active', true)->whereHas('role.permissions', fn ($query) => $query->where('key', $permission->value))->get();
    }
}
