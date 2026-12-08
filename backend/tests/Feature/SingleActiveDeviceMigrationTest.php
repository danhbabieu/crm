<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\MemberEnrollment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Tests\Concerns\RebuildsTestSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SingleActiveDeviceMigrationTest extends TestCase
{
    use RebuildsTestSchema;

    public function test_upgrade_preserves_the_most_recent_device_and_audits_other_active_devices(): void
    {
        Schema::table('approved_devices', fn (Blueprint $table) => $table->dropUnique('approved_devices_one_active_per_user'));
        Schema::table('approved_devices', function (Blueprint $table): void {
            $table->boolean('owner_parallel')->default(true);
        });

        $member = User::factory()->create();
        $older = ApprovedDevice::factory()->for($member)->create([
            'status' => DeviceStatus::Active,
            'last_seen_at' => now()->subDay(),
        ]);
        $newer = ApprovedDevice::factory()->for($member)->create([
            'status' => DeviceStatus::Active,
            'last_seen_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_01_190000_enforce_single_active_device_and_identity_snapshot.php');
        $migration->up();

        self::assertSame(DeviceStatus::Revoked, $older->fresh()->status);
        self::assertSame(DeviceStatus::Active, $newer->fresh()->status);
        self::assertFalse(Schema::hasColumn('approved_devices', 'owner_parallel'));
        self::assertTrue(Schema::hasIndex('approved_devices', 'approved_devices_one_active_per_user'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'device.revoked',
            'entity_type' => 'approved_device',
            'entity_id' => (string) $older->id,
        ]);

        $third = ApprovedDevice::factory()->for($member)->create(['status' => DeviceStatus::Pending]);
        self::assertSame(DeviceStatus::Pending, $third->fresh()->status);
    }

    public function test_upgrade_keeps_only_the_newest_request_across_enrollment_and_device_flows(): void
    {
        Schema::table('approved_devices', fn (Blueprint $table) => $table->dropUnique('approved_devices_one_active_per_user'));
        $member = User::factory()->create(['phone' => '0901234567']);
        $device = ApprovedDevice::factory()->for($member)->create([
            'status' => DeviceStatus::Pending,
            'created_at' => now()->subMinute(),
        ]);
        $enrollment = MemberEnrollment::create([
            'phone' => $member->phone,
            'name' => $member->name,
            'device_name' => 'Safari mới',
            'user_id' => $member->id,
            'token_hash' => hash('sha256', 'pending-enrollment'),
            'confirmation_code' => 'ABCD1234',
            'status' => 'pending',
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_01_190000_enforce_single_active_device_and_identity_snapshot.php');
        $migration->up();

        self::assertSame(DeviceStatus::Revoked, $device->fresh()->status);
        self::assertSame('pending', $enrollment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'device.revoked',
            'entity_id' => (string) $device->id,
        ]);
    }
}
