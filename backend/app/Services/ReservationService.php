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

    public function reserve(Product $product, User $actor, int $days = 1, ?int $sellerId = null): Reservation
    {
        abort_unless($actor->hasPermission(PermissionKey::OrdersManage->value), 403);

        return DB::transaction(function () use ($product, $actor, $days, $sellerId): Reservation {
            $holder = $actor;
            if ($sellerId !== null && $sellerId !== $actor->id) {
                abort_unless($actor->overseesOrders(),403);
                $holder = User::where('is_active',true)->lockForUpdate()->findOrFail($sellerId);
                abort_unless($holder->role?->key === 'SELLER' && $holder->hasPermission('orders.manage'),422);
            }
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            if ($product->status !== ProductStatus::Available || Reservation::query()->where('product_id', $product->id)->where('is_active', true)->exists()) {
                abort(422, 'Sản phẩm không còn sẵn sàng để tạm chốt.');
            }
            $reservation = Reservation::create([
                'id' => (string) Str::uuid(),
                'product_id' => $product->id,
                'user_id' => $holder->id,
                'status' => ReservationStatus::Active,
                'is_active' => true,
                'reserved_at' => now(),
                'expires_at' => now()->addDays($days),
            ]);
            $product->update(['status' => ProductStatus::Reserved, 'seller_id' => $holder->id]);
            $this->audit->record($actor, 'product.reserved', 'product', $product->id, ['reservation_id' => $reservation->id]);
            $until = $reservation->expires_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y');
            $product->comments()->create(['user_id' => $actor->id, 'body' => "{$holder->name} tạm chốt mã {$product->code} trong {$days} ngày, đến {$until}.".($holder->id !== $actor->id ? "\n({$actor->name} cập nhật)" : "")]);
            $this->notifications->reservationCreated($reservation->fresh(['product', 'user']), $days, $actor);

            return $reservation->fresh(['product', 'user']);
        });
    }

    public function expireDue(): void
    {
        foreach (Reservation::where('is_active', true)->where('expires_at', '<=', now())->get(['id', 'product_id']) as $due) {
            DB::transaction(function () use ($due) {
                $product = Product::whereKey($due->product_id)->lockForUpdate()->first();
                $hold = Reservation::whereKey($due->id)->where('is_active', true)->where('expires_at', '<=', now())->lockForUpdate()->first();
                if (! $hold || $product?->status !== ProductStatus::Reserved) {
                    return;
                }
                $hold->update(['is_active' => false, 'status' => ReservationStatus::Cancelled, 'released_at' => now()]);
                $product->update(['status' => ProductStatus::Available, 'seller_id' => null]);
                $until = $hold->expires_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y');
                $product->comments()->create(['user_id' => $hold->user_id, 'body' => "Hệ thống tự nhả lượt tạm chốt của {$hold->user->name}, hết hạn lúc {$until}."]);
                $this->notifications->reservationExpired($hold);
                $this->audit->record(null, 'product.reservation.expired', 'product', $product->id, ['reservation_id' => $hold->id]);
            }, 3);
        }
    }

    public function release(Product $product, User $actor): void
    {
        abort_unless($actor->hasPermission(PermissionKey::OrdersManage->value) || $actor->isOwner(), 403);

        DB::transaction(function () use ($product, $actor): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $reservation = Reservation::query()->where('product_id', $product->id)
                ->where('is_active', true)->lockForUpdate()->first();
            abort_unless($reservation && $product->status === ProductStatus::Reserved, 422, 'Sản phẩm không được tạm chốt.');
            abort_unless($actor->isOwner() || $actor->role?->key === 'ACCOUNTANT' || $reservation->user_id === $actor->id, 403);

            $reservation->update(['status' => ReservationStatus::Cancelled, 'is_active' => false, 'released_at' => now()]);
            $product->update(['status' => ProductStatus::Available, 'seller_id' => null]);
            $this->audit->record($actor, 'product.reservation.released', 'product', $product->id, [
                'reservation_id' => $reservation->id,
                'holder_id' => $reservation->user_id,
            ]);
            $product->comments()->create(['user_id' => $actor->id, 'body' => "Đã bỏ tạm chốt của {$reservation->user->name}."]);
            $this->notifications->reservationReleased($reservation->fresh(['product', 'user']), $actor);
        });
    }
}
