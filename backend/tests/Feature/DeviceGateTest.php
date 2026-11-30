<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_unauthenticated_api_request_returns_json_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_pending_device_cannot_access_business_data(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create();

        $this->actingAs($user)->withHeader('X-Device-Id', (string) $device->id)->getJson('/api/me')->assertForbidden();
    }

    public function test_inactive_user_is_denied_even_with_active_device(): void
    {
        $user = $this->user(RoleKey::Seller, false);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)->withHeader('X-Device-Id', (string) $device->id)->getJson('/api/me')->assertForbidden();
    }

    public function test_active_device_can_access_business_data(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('role', RoleKey::Seller->value);
    }

    public function test_seller_cannot_access_owner_device_management_endpoint(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)->withHeader('X-Device-Id', (string) $device->id)->getJson('/api/devices')->assertForbidden();
    }

    public function test_owner_approval_revokes_previous_active_device(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $employee = $this->user(RoleKey::Seller);
        $oldDevice = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Active]);
        $newDevice = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Pending]);

        $this->actingAs($owner)
            ->withHeader('X-Device-Id', (string) $ownerDevice->id)
            ->postJson("/api/devices/{$newDevice->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', DeviceStatus::Active->value);

        self::assertSame(DeviceStatus::Revoked, $oldDevice->fresh()->status);
        self::assertSame(DeviceStatus::Active, $newDevice->fresh()->status);

        $this->actingAs($employee)->withHeader('X-Device-Id', (string) $oldDevice->id)->getJson('/api/me')->assertForbidden();
    }

    public function test_current_device_matches_this_browser_instead_of_latest_device(): void
    {
        $user = $this->user(RoleKey::Owner);
        $device = ApprovedDevice::factory()->for($user)->create([
            'fingerprint_hash' => hash_hmac('sha256', 'safari-secret', (string) config('app.key')),
            'status' => DeviceStatus::Active,
        ]);
        ApprovedDevice::factory()->for($user)->create(['created_at' => now()->addMinute()]);
        $this->actingAs($user)->getJson('/api/devices/current')->assertNotFound();
        $this->withHeader('X-Device-Fingerprint', 'safari-secret')->getJson('/api/devices/current')
            ->assertOk()->assertJsonPath('data.id', $device->id)->assertJsonPath('data.status', 'ACTIVE');
        $this->actingAs($this->user(RoleKey::Seller))->getJson('/api/devices/current')->assertNotFound();
    }

    private function user(RoleKey $role, bool $isActive = true): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('key', $role->value)->valueOrFail('id'),
            'is_active' => $isActive,
        ]);
    }
}
