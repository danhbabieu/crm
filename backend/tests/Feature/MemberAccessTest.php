<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Role;
use App\Models\User;
use App\Services\DeviceApprovalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_restores_account_and_device_independently_while_admission_is_closed(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->for(Role::where('key', 'OWNER')->firstOrFail())->create();
        $member = User::factory()->create();
        $ownerDevice = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $memberDevice = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Active]);
        $this->actingAs($owner)->withDevice($ownerDevice);
        $this->patchJson('/api/admission', ['open' => false])->assertOk();
        $this->patchJson("/api/users/{$member->id}/phone", ['phone' => '+84 912 345 678'])->assertOk();
        $this->patchJson("/api/users/{$owner->id}/phone", ['phone' => '0912345678'])->assertUnprocessable();
        $this->patchJson("/api/users/{$member->id}/status", ['is_active' => false])->assertOk();
        $this->postJson("/api/devices/{$memberDevice->id}/restore", ['expected_device_id' => null])->assertForbidden();
        $this->patchJson("/api/users/{$member->id}/status", ['is_active' => true])->assertOk();
        self::assertSame(DeviceStatus::Revoked, $memberDevice->fresh()->status);
        $this->postJson("/api/devices/{$memberDevice->id}/restore", ['expected_device_id' => null])->assertOk();
        $this->actingAs($member)->withDevice($memberDevice)->getJson('/api/me')->assertOk()->assertJsonPath('id', $member->id);
    }

    public function test_owner_can_assign_a_phone_once_but_cannot_change_the_account_identity(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->create(['role_id' => Role::where('key', RoleKey::Owner->value)->firstOrFail()->id]);
        $member = User::factory()->create(['phone' => null]);
        $device = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $this->actingAs($owner)->withDevice($device);

        $this->patchJson("/api/users/{$member->id}/phone", ['phone' => '+84 912 345 678'])->assertOk();
        $this->patchJson("/api/users/{$member->id}/phone", ['phone' => '0912 345 678'])->assertOk();
        $this->patchJson("/api/users/{$member->id}/phone", ['phone' => '0988 001 500'])->assertConflict();

        self::assertSame('0912345678', $member->fresh()->phone);
        $this->assertDatabaseMissing('users', ['id' => $member->id, 'phone' => '0988001500']);
    }

    public function test_restoring_a_revoked_device_replaces_only_the_same_members_active_device(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->create(['role_id' => Role::where('key', RoleKey::Owner->value)->firstOrFail()->id]);
        $member = User::factory()->create();
        $old = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Revoked]);
        $new = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Active]);
        app(DeviceApprovalService::class)->restore($old, $owner);
        self::assertSame(DeviceStatus::Active, $old->fresh()->status);
        self::assertSame(DeviceStatus::Revoked, $new->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'device.restored', 'entity_id' => (string) $old->id]);
        $member->update(['is_active' => false]);
        $this->expectException(AuthorizationException::class);
        app(DeviceApprovalService::class)->restore($new, $owner);
    }

    public function test_account_can_replace_its_device_repeatedly_but_keeps_exactly_one_active_device(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->create(['role_id' => Role::where('key', RoleKey::Owner->value)->firstOrFail()->id]);
        $member = User::factory()->create();
        $first = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Active]);

        $second = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Pending]);
        app(DeviceApprovalService::class)->approve($second, $owner);
        $third = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Pending]);
        app(DeviceApprovalService::class)->approve($third, $owner);

        self::assertSame(DeviceStatus::Revoked, $first->fresh()->status);
        self::assertSame(DeviceStatus::Revoked, $second->fresh()->status);
        self::assertSame(DeviceStatus::Active, $third->fresh()->status);
        self::assertSame(1, $member->approvedDevices()->where('status', DeviceStatus::Active)->count());
        self::assertSame(2, $member->approvedDevices()->where('status', DeviceStatus::Revoked)->count());
    }
}
