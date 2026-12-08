<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['phone', 'name', 'device_name', 'user_id', 'approved_by', 'expected_device_id', 'token_hash', 'confirmation_code', 'status', 'expires_at'])]
#[Hidden(['token_hash'])]
class MemberEnrollment extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
