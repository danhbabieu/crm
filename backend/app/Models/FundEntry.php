<?php

namespace App\Models;

use App\Enums\FundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['order_id', 'received_by_id', 'amount', 'status', 'entered_at'])]
class FundEntry extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    public function handoverItem(): HasOne
    {
        return $this->hasOne(OwnerHandoverItem::class);
    }

    protected function casts(): array
    {
        return ['status' => FundStatus::class, 'amount' => 'integer', 'entered_at' => 'datetime'];
    }
}
