<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'assigned_to_id', 'method', 'carrier_name', 'status', 'cod_amount', 'cod_collected_at', 'delivered_at', 'failure_reason'])]
class Delivery extends Model
{
    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    protected function casts(): array
    {
        return ['status' => DeliveryStatus::class, 'cod_amount' => 'integer', 'cod_collected_at' => 'datetime', 'delivered_at' => 'datetime'];
    }
}
