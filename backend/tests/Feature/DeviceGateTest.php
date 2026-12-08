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

        $this->actingAs($user)->withDevice($device)->getJson('/api/me')->assertForbidden();
    }

    public function test_inactive_user_is_denied_even_with_active_device(): void
    {
        $user = $this->user(RoleKey::Seller, false);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)->withDevice($device)->getJson('/api/me')->assertForbidden();
    }

    public function test_active_device_can_access_business_data(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)
            ->withDevice($device)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('role', RoleKey::Seller->value);
    }

    public function test_seller_cannot_access_owner_device_management_endpoint(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)->withDevice($device)->getJson('/api/devices')->assertForbidden();
    }

    public function test_owner_approval_revokes_previous_active_device(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $employee = $this->user(RoleKey::Seller);
        $oldDevice = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Active]);
        $newDevice = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Pending]);

        $this->actingAs($owner)
            ->withDevice($ownerDevice)
            ->postJson("/api/devices/{$newDevice->id}/approve", ['expected_device_id' => $oldDevice->id])
            ->assertOk()
            ->assertJsonPath('data.status', DeviceStatus::Active->value);

        self::assertSame(DeviceStatus::Revoked, $oldDevice->fresh()->status);
        self::assertSame(DeviceStatus::Active, $newDevice->fresh()->status);

        $this->actingAs($employee)->withDevice($oldDevice)->getJson('/api/me')->assertForbidden();
    }

    public function test_device_approval_rejects_a_stale_active_device_snapshot(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $employee = $this->user(RoleKey::Seller);
        $active = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Active]);
        $stale = ApprovedDevice::factory()->for($employee)->create(['status' => DeviceStatus::Pending]);

        $this->actingAs($owner)->withDevice($ownerDevice)
            ->postJson("/api/devices/{$stale->id}/approve", ['expected_device_id' => null])
            ->assertConflict();

        self::assertSame(DeviceStatus::Active, $active->fresh()->status);
        self::assertSame(DeviceStatus::Pending, $stale->fresh()->status);
    }

    public function test_account_cannot_open_a_second_manual_device_request_while_one_is_pending(): void
    {
        $user = $this->user(RoleKey::Seller);
        $user->forceFill(['phone' => '0901234567'])->save();
        $active = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)->withDevice($active)
            ->postJson('/api/devices', ['name' => 'Safari', 'platform' => 'ios', 'fingerprint' => 'fingerprint-one'])
            ->assertCreated();
        $this->postJson('/api/devices', ['name' => 'Chrome', 'platform' => 'ios', 'fingerprint' => 'fingerprint-two'])
            ->assertConflict();

        self::assertSame(1, $user->approvedDevices()->where('status', DeviceStatus::Pending)->count());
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
            ->assertOk()->assertCookie('crm_device', (string) $device->id)
            ->assertJsonPath('data.id', $device->id)->assertJsonPath('data.status', 'ACTIVE');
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
