<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['board_stage', 'cod_amount', 'customer_id', 'seller_id', 'status', 'customer_name_snapshot', 'customer_phone_snapshot', 'customer_address_snapshot', 'confirmed_at', 'sold_at'])]
class Order extends Model
{
    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(AuditLog::class,'entity_id')->where('entity_type','order')
            ->where(fn($q)=>$q->where('action','like','settlement.%')->orWhereIn('action',['order.created','order.seller.transferred']))
            ->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function fundEntry(): HasOne
    {
        return $this->hasOne(FundEntry::class);
    }

    public function moneyReceipts(): HasMany
    {
        return $this->hasMany(MoneyReceipt::class);
    }

    protected function casts(): array
    {
        return ['cod_amount' => 'integer', 'status' => OrderStatus::class, 'customer_address_snapshot' => 'array', 'confirmed_at' => 'datetime', 'sold_at' => 'datetime'];
    }
}
