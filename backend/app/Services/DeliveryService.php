<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\ReturnEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeliveryService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationRouter $notifications,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(Order $order, User $actor, array $attributes): Delivery
    {
        return DB::transaction(function () use ($order, $actor, $attributes) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($this->canManageOrder($order, $actor), 403);
            abort_if($order->board_stage !== null, 422, 'Hãy xử lý đơn trong tab Đơn.');
            abort_if($order->status !== OrderStatus::Confirmed, 422, 'Chỉ đơn đã chốt mới được tạo giao hàng.');
            $delivery = Delivery::create([
                'order_id' => $order->id,
                'assigned_to_id' => $attributes['assigned_to_id'] ?? null,
                'method' => $attributes['method'],
                'carrier_name' => $attributes['carrier_name'] ?? null,
                'status' => DeliveryStatus::WaitingPack,
                'cod_amount' => $attributes['cod_amount'] ?? $order->cod_amount ?? 0,
            ]);
            $this->audit->record($actor, 'delivery.created', 'delivery', $delivery->id, ['order_id' => $order->id]);
            $delivery = $delivery->fresh(['order.seller', 'assignedTo']);
            $this->notifications->deliveryUpdated($delivery, $actor);

            return $delivery;
        });
    }

    public function transition(Delivery $delivery, User $actor, DeliveryStatus $next): Delivery
    {
        return DB::transaction(function () use ($delivery, $actor, $next): Delivery {
            Order::lockForUpdate()->findOrFail($delivery->order_id);
            $delivery = Delivery::lockForUpdate()->findOrFail($delivery->id);
            abort_unless($this->canManage($delivery, $actor), 403);
            abort_if($delivery->order->board_stage !== null, 422, 'Hãy xử lý đơn trong tab Đơn.');
            $current = $delivery->status;
            $allowed = match ($current) {
                DeliveryStatus::WaitingPack => [DeliveryStatus::Packed],
                DeliveryStatus::Packed => $delivery->method === 'INTERNAL' ? [DeliveryStatus::HandedToInternalDelivery] : [DeliveryStatus::HandedToCarrier],
                DeliveryStatus::HandedToInternalDelivery, DeliveryStatus::HandedToCarrier => [DeliveryStatus::InTransit],
                DeliveryStatus::InTransit => [DeliveryStatus::Delivered, DeliveryStatus::Failed, DeliveryStatus::Returning],
                DeliveryStatus::Delivered => [DeliveryStatus::Returning],
                DeliveryStatus::Failed => [DeliveryStatus::Returning],
                DeliveryStatus::Returning => [DeliveryStatus::Returned],
                default => [],
            };
            abort_unless(in_array($next, $allowed, true), 422, 'Transition giao hàng không hợp lệ.');
            $from = $current->value;

            $delivery->update([
                'status' => $next,
                'delivered_at' => $next === DeliveryStatus::Delivered ? now() : $delivery->delivered_at,
            ]);
            $location = match ($next) {
                DeliveryStatus::HandedToInternalDelivery, DeliveryStatus::HandedToCarrier, DeliveryStatus::InTransit, DeliveryStatus::Returning => ['TRANSIT','Đơn #'.$delivery->order_id],
                DeliveryStatus::Delivered => ['OTHER','Đã bàn giao khách hàng'],
                DeliveryStatus::Returned => ['OTHER','Đã nhận lại hàng, chờ xác nhận nơi cất'],
                default => null,
            };
            if ($location) foreach ($delivery->order->items as $item) {
                StockLocation::move($item->product()->lockForUpdate()->firstOrFail(),$actor,$location[0],$location[1],'delivery');
            }
            if ($next === DeliveryStatus::Delivered) {
                $delivery->order->update(['status' => OrderStatus::Sold, 'sold_at' => now()]);
                $delivery->order->items->each(fn ($item) => $item->product()->update(['status' => ProductStatus::Sold]));
            }
            if ($next === DeliveryStatus::Returned) {
                $delivery->order->update(['status' => OrderStatus::Returned]);
                foreach ($delivery->order->items as $item) {
                    $item->product()->update(['status' => ProductStatus::Returned]);
                    $returnEvent = ReturnEvent::create(['order_id' => $delivery->order_id, 'product_id' => $item->product_id, 'actor_id' => $actor->id, 'occurred_at' => now()]);
                    $this->notifications->returnCreated($returnEvent);
                }
            }
            $this->audit->record($actor, "delivery.{$next->value}", 'delivery', $delivery->id, ['from' => $from, 'to' => $next->value]);
            $delivery = $delivery->fresh(['order.seller', 'assignedTo', 'order.items.product']);
            $this->notifications->deliveryUpdated($delivery, $actor);

            return $delivery;
        });
    }

    public function canView(Delivery $delivery, User $actor): bool
    {
        return $actor->overseesOrders()
            || $delivery->order->seller_id === $actor->id || $delivery->assigned_to_id === $actor->id;
    }

    private function canManage(Delivery $delivery, User $actor): bool
    {
        return $actor->hasPermission(PermissionKey::DeliveryManage->value) && $this->canView($delivery, $actor);
    }

    private function canManageOrder(Order $order, User $actor): bool
    {
        return $actor->hasPermission(PermissionKey::OrdersManage->value) && ($actor->overseesOrders() || $order->seller_id === $actor->id);
    }
}
