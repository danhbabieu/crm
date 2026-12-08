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

    /** @param array<string,mixed> $attributes */
    public function create(User $actor, array $attributes): Order
    {
        abort_unless($actor->hasPermission(PermissionKey::OrdersManage->value), 403);

        return DB::transaction(function () use ($actor, $attributes): Order {
            $seller = $actor;
            if (isset($attributes['seller_id']) && (int)$attributes['seller_id'] !== $actor->id) {
                abort_unless($actor->overseesOrders(),403);
                $seller = User::where('is_active',true)->lockForUpdate()->findOrFail($attributes['seller_id']);
                abort_unless($seller->role?->key === 'SELLER' && $seller->hasPermission('orders.manage'),422);
            }
            $customer = isset($attributes['customer_id']) ? Customer::with('addresses')->findOrFail($attributes['customer_id']) : null;
            if (! $customer && $actor->hasPermission('customers.manage') && ! empty($attributes['customer_name']) && ! empty($attributes['customer_phone'])) {
                try {
                    $customer = app(CustomerService::class)->findOrCreate($actor, $attributes['customer_name'], $attributes['customer_phone'])['customer'];
                } catch (\InvalidArgumentException $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['customer_phone' => $e->getMessage()]);
                }
            }
            $address = isset($attributes['address_id']) ? $customer?->addresses->firstWhere('id', $attributes['address_id']) : null;
            abort_if(isset($attributes['address_id']) && ! $address, 422, 'Địa chỉ không thuộc khách hàng.');
            abort_if(count($attributes['items']) === 0, 422, 'Đơn hàng phải có sản phẩm.');
            if ($customer && $actor->hasPermission('customers.manage') && ! empty($attributes['customer_address']) && ! $customer->addresses->contains('address_line', $attributes['customer_address'])) {
                $customer->addresses()->create([
                    'recipient_name' => $attributes['customer_name'] ?? $customer->name,
                    'phone' => $customer->normalized_phone,
                    'address_line' => $attributes['customer_address'],
                ]);
            }
            $order = Order::create([
                'board_stage' => 'WAITING',
                'customer_id' => $customer?->id,
                'seller_id' => $seller->id,
                'status' => OrderStatus::Confirmed,
                'customer_name_snapshot' => array_key_exists('customer_name', $attributes) ? $attributes['customer_name'] : $customer?->name,
                'customer_phone_snapshot' => array_key_exists('customer_phone', $attributes) ? $attributes['customer_phone'] : $customer?->phone,
                'cod_amount' => $attributes['cod_amount'] ?? null,
                'customer_address_snapshot' => isset($attributes['customer_address']) ? ['address_line' => $attributes['customer_address']] : $address?->only(['id', 'label', 'recipient_name', 'phone', 'address_line', 'ward', 'district', 'province']),
                'confirmed_at' => now(),
            ]);
            foreach ($attributes['items'] as $item) {
                $product = Product::query()->lockForUpdate()->findOrFail($item['product_id']);
                $reservation = Reservation::query()->where('product_id', $product->id)->where('is_active', true)->lockForUpdate()->first();
                abort_if($product->status === ProductStatus::Available && $reservation, 422, 'Trạng thái sản phẩm cần được đồng bộ trước khi chốt.');
                abort_if($product->status === ProductStatus::Reserved && (! $reservation || $reservation->user_id !== $seller->id), 422, 'Sản phẩm đang được nhân viên khác tạm chốt.');
                abort_unless(in_array($product->status, [ProductStatus::Available, ProductStatus::Reserved], true), 422, 'Sản phẩm không thể chốt ở trạng thái hiện tại.');
                abort_if($reservation?->expires_at?->isPast(), 422, 'Lượt tạm chốt đã hết hạn. Vui lòng tải lại.');
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_code_snapshot' => $product->code,
                    'product_name_snapshot' => $product->name,
                    'collection_price_snapshot' => $product->collection_price,
                    'sale_price' => $item['sale_price'] ?? null,
                ]);
                $product->comments()->create(['user_id' => $actor->id, 'body' => "{$seller->name} chốt mã {$product->code} · đơn #{$order->id}.".($actor->id !== $seller->id ? "\n({$actor->name} cập nhật)" : "")]);
                $reservation?->update(['status' => ReservationStatus::Confirmed, 'is_active' => false, 'order_id' => $order->id, 'released_at' => now()]);
                $product->update(['status' => ProductStatus::Confirmed, 'seller_id' => $seller->id]);
            }
            $this->audit->record($actor, 'order.created', 'order', $order->id, ['item_count' => count($attributes['items']),'seller_id'=>$seller->id,'delegated'=>$seller->id !== $actor->id,'summary'=>$seller->name.' chốt đơn #'.$order->id.'.']);
            $this->notifications->orderConfirmed($order->fresh(['items', 'seller']),$actor);

            return $order->fresh(['items', 'customer', 'seller']);
        });
    }

    public function markSold(Order $order, User $actor): Order
    {
        abort_unless($this->canManage($order, $actor), 403);
        return DB::transaction(function () use ($order, $actor): Order {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($this->canManage($order,$actor),403);
            abort_if($order->board_stage !== null, 422, 'Hãy xác nhận giao khách trong tab Đơn.');
            abort_if($order->status !== OrderStatus::Confirmed, 422, 'Đơn không ở trạng thái đã chốt.');
            $order->update(['status' => OrderStatus::Sold, 'sold_at' => now()]);
            foreach ($order->items as $item) {
                $item->product()->update(['status' => ProductStatus::Sold]);
            }
            foreach ($order->items as $item) $item->product->comments()->create(['user_id'=>$actor->id,'body'=>"Đã bán · đơn #{$order->id}."]);
            $this->audit->record($actor, 'order.sold', 'order', $order->id);

            return $order->fresh(['items', 'customer', 'seller']);
        });
    }

    public function transferSeller(Order $order, User $actor, int $sellerId): Order
    {
        abort_unless($actor->isOwner(), 403);
        return DB::transaction(function () use ($order,$actor,$sellerId) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $before = $order->seller_id;
            if ($before === $sellerId) return $order->load(['items','seller']);
            $order->update(['seller_id'=>$sellerId]);
            $summary = 'Đã chuyển người phụ trách sang '.$order->seller->name.'.';
            foreach ($order->items as $item) {
                $item->product()->update(['seller_id'=>$sellerId]);
                $item->product->comments()->create(['user_id'=>$actor->id,'body'=>"Đơn #{$order->id} · ".$summary]);
            }
            $this->audit->record($actor,'order.seller.transferred','order',$order->id,['before'=>$before,'after'=>$sellerId,'summary'=>$summary]);
            $this->notifications->orderActivity($order,$actor,'transfer',$summary,[$before]);
            return $order->load(['items','seller']);
        });
    }

    public function canView(Order $order, User $actor): bool
    {
        return $actor->overseesOrders() || $order->seller_id === $actor->id;
    }

    private function canManage(Order $order, User $actor): bool
    {
        return $actor->hasPermission(PermissionKey::OrdersManage->value) && $order->seller_id === $actor->id || $actor->overseesOrders();
    }
}
