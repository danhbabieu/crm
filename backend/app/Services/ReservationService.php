<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Enums\ReservationStatus;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReservationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationRouter $notifications,
    ) {}

    public function reserve(Product $product, User $actor): Reservation
    {
        abort_unless($actor->hasPermission(PermissionKey::OrdersManage->value), 403);

        return DB::transaction(function () use ($product, $actor): Reservation {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            if ($product->status !== ProductStatus::Available || Reservation::query()->where('product_id', $product->id)->where('is_active', true)->exists()) {
                abort(422, 'Sản phẩm không còn sẵn sàng để tạm chốt.');
            }
            $reservation = Reservation::create([
                'id' => (string) Str::uuid(),
                'product_id' => $product->id,
                'user_id' => $actor->id,
                'status' => ReservationStatus::Active,
                'is_active' => true,
                'reserved_at' => now(),
            ]);
            $product->update(['status' => ProductStatus::Reserved, 'seller_id' => $actor->id]);
            $this->audit->record($actor, 'product.reserved', 'product', $product->id, ['reservation_id' => $reservation->id]);
            $this->notifications->reservationCreated($reservation->fresh(['product', 'user']));

            return $reservation->fresh(['product', 'user']);
        });
    }
}
