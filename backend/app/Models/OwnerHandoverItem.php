<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['owner_handover_id', 'fund_entry_id'])]
class OwnerHandoverItem extends Model
{
    public function handover(): BelongsTo
    {
        return $this->belongsTo(OwnerHandover::class, 'owner_handover_id');
    }

    public function fundEntry(): BelongsTo
    {
        return $this->belongsTo(FundEntry::class);
    }
}
