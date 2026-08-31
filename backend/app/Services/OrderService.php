<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationRouter $notifications,
    ) {}

    /** @param array{customer_id: int, address_id?: int|null, items: array<int, array{product_id: int, sale_price: int}>} $attributes */
    public function create(User $actor, array $attributes): Order
    {
        abort_unless($actor->hasPermission(PermissionKey::OrdersManage->value), 403);

        return DB::transaction(function () use ($actor, $attributes): Order {
            $customer = Customer::query()->with('addresses')->findOrFail($attributes['customer_id']);
            $address = isset($attributes['address_id']) ? $customer->addresses->firstWhere('id', $attributes['address_id']) : null;
            abort_if(isset($attributes['address_id']) && ! $address, 422, 'Địa chỉ không thuộc khách hàng.');
            abort_if(count($attributes['items']) === 0, 422, 'Đơn hàng phải có sản phẩm.');
            $order = Order::create([
                'customer_id' => $customer->id,
                'seller_id' => $actor->id,
                'status' => OrderStatus::Confirmed,
                'customer_name_snapshot' => $customer->name,
                'customer_phone_snapshot' => $customer->phone,
                'customer_address_snapshot' => $address?->only(['id', 'label', 'recipient_name', 'phone', 'address_line', 'ward', 'district', 'province']),
                'confirmed_at' => now(),
            ]);
            foreach ($attributes['items'] as $item) {
                $product = Product::query()->lockForUpdate()->findOrFail($item['product_id']);
                $reservation = Reservation::query()->where('product_id', $product->id)->where('user_id', $actor->id)->where('is_active', true)->lockForUpdate()->first();
                abort_if(! $reservation || $product->status !== ProductStatus::Reserved, 422, 'Sản phẩm chưa được tạm chốt bởi nhân viên này.');
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_code_snapshot' => $product->code,
                    'product_name_snapshot' => $product->name,
                    'collection_price_snapshot' => $product->collection_price,
                    'sale_price' => $item['sale_price'],
                ]);
                $reservation->update(['status' => ReservationStatus::Confirmed, 'is_active' => false, 'order_id' => $order->id, 'released_at' => now()]);
                $product->update(['status' => ProductStatus::Confirmed]);
            }
            $this->audit->record($actor, 'order.created', 'order', $order->id, ['item_count' => count($attributes['items'])]);
            $this->notifications->orderConfirmed($order->fresh(['items', 'seller']));

            return $order->fresh(['items', 'customer', 'seller']);
        });
    }

    public function markSold(Order $order, User $actor): Order
    {
        abort_unless($this->canManage($order, $actor), 403);
        abort_if($order->status !== OrderStatus::Confirmed, 422, 'Đơn không ở trạng thái đã chốt.');

        return DB::transaction(function () use ($order, $actor): Order {
            $order->update(['status' => OrderStatus::Sold, 'sold_at' => now()]);
            foreach ($order->items as $item) {
                $item->product()->update(['status' => ProductStatus::Sold]);
            }
            $this->audit->record($actor, 'order.sold', 'order', $order->id);

            return $order->fresh(['items', 'customer', 'seller']);
        });
    }

    public function transferSeller(Order $order, User $actor, int $sellerId): Order
    {
        abort_unless($actor->isOwner(), 403);
        $before = $order->seller_id;
        $order->update(['seller_id' => $sellerId]);
        $order->items()->each(fn (OrderItem $item): bool => (bool) $item->product()->update(['seller_id' => $sellerId]));
        $this->audit->record($actor, 'order.seller.transferred', 'order', $order->id, ['before' => $before, 'after' => $sellerId]);

        return $order->fresh(['items', 'seller']);
    }

    public function canView(Order $order, User $actor): bool
    {
        return $actor->isOwner() || $actor->hasPermission(PermissionKey::PurchasePriceView->value) || $order->seller_id === $actor->id;
    }

    private function canManage(Order $order, User $actor): bool
    {
        return $actor->hasPermission(PermissionKey::OrdersManage->value) && $order->seller_id === $actor->id || $actor->isOwner() || $actor->hasPermission(PermissionKey::PurchasePriceView->value);
    }
}
