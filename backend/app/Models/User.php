<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

#[Fillable(['name', 'email', 'password', 'role_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return HasMany<ApprovedDevice, $this> */
    public function approvedDevices(): HasMany
    {
        return $this->hasMany(ApprovedDevice::class);
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && ($this->isOwner() || !in_array($permission,$this->workflow_denied ?? [],true)) && $this->role?->grants($permission) === true;
    }

    public function overseesInventory(): bool
    {
        return $this->isOwner() || ($this->role?->key === 'ACCOUNTANT' && $this->hasPermission('inventory.view'));
    }

    public function overseesOrders(): bool
    {
        return $this->isOwner() || ($this->role?->key === 'ACCOUNTANT' && $this->hasPermission('orders.view'));
    }

    public function isOwner(): bool
    {
        return $this->role?->key === 'OWNER';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'workflow_denied' => 'array', 'is_active' => 'boolean',
        ];
    }
}
