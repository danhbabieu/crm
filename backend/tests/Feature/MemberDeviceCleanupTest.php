<?php
namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberDeviceCleanupTest extends TestCase
{
    use RefreshDatabase;
    public function test_owner_can_clean_revoked_or_reset_one_member(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->for(Role::where('key','OWNER')->firstOrFail())->create();
        $own = ApprovedDevice::factory()->for($owner)->create(['status'=>DeviceStatus::Active]);
        $member = User::factory()->for(Role::where('key','ACCOUNTANT')->firstOrFail())->create();
        $active = ApprovedDevice::factory()->for($member)->create(['status'=>DeviceStatus::Active]);
        ApprovedDevice::factory()->for($member)->create(['status'=>DeviceStatus::Revoked]);
        $url = "/api/member-devices/{$member->id}/cleanup";
        $this->actingAs($member)->withDevice($active)->postJson($url,['mode'=>'all'])->assertForbidden();
        $this->actingAs($owner)->withDevice($own)->postJson($url,['mode'=>'revoked'])->assertOk()->assertJsonPath('devices',1);
        self::assertTrue($member->approvedDevices()->whereKey($active->id)->exists());
        $this->postJson($url,['mode'=>'all'])->assertOk()->assertJsonPath('devices',1);
        self::assertSame(0,$member->approvedDevices()->count());
        $this->postJson("/api/member-devices/{$owner->id}/cleanup",['mode'=>'all'])->assertForbidden();
        self::assertSame(1,$owner->approvedDevices()->count());
    }
}
