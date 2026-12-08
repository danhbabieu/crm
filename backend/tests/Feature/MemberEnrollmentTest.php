<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\MemberEnrollment;
use App\Models\Role;
use App\Models\User;
use App\Services\DeviceApprovalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookup_only_shows_a_limited_identity_for_an_exact_normalized_number(): void
    {
        $person = User::factory()->create(['name' => 'Nguyễn Văn An', 'phone' => '0901234567']);
        $this->postJson('/enrollment/lookup', ['phone' => '+84 901 234 567'])->assertOk()
            ->assertExactJson(['match' => 'An']);
        $this->postJson('/enrollment/lookup', ['phone' => '123'])->assertUnprocessable();
        $this->postJson('/enrollment/lookup', ['phone' => '0901111111'])->assertExactJson(['match' => null]);
        $this->postJson('/enrollment', ['phone' => $person->phone, 'name' => 'Thay danh tính'])->assertUnprocessable();
    }

    public function test_one_phone_cannot_have_two_unresolved_enrollments_from_different_browsers(): void
    {
        $this->submitRequest('0901234567', 'Biểu');
        $this->withCookie('crm_member_request', 'different-browser-token');

        $this->postJson('/enrollment/lookup', ['phone' => '+84 901 234 567'])->assertOk();
        $this->postJson('/enrollment', ['phone' => '0901234567', 'name' => 'Biểu'])
            ->assertConflict();

        self::assertSame(1, MemberEnrollment::where('phone', '0901234567')->whereIn('status', ['pending', 'approved'])->count());
    }

    private function submitRequest(string $phone, ?string $name = null): MemberEnrollment
    {
        $this->postJson('/enrollment/lookup', ['phone' => $phone])->assertOk();
        $response = $this->postJson('/enrollment', ['phone' => $phone] + ($name ? ['name' => $name] : ['confirmed' => true]))
            ->assertCreated()->assertJsonPath('status', 'pending');
        $this->withCredentials()->withCookie('crm_member_request', $response->getCookie('crm_member_request')->getValue());

        return MemberEnrollment::where('phone', $phone)->latest('id')->firstOrFail();
    }

    private function signInAs(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['role_id' => Role::where('key', $role)->valueOrFail('id')]);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
        $this->actingAs($user)->withDevice($device);

        return $user;
    }

    public function test_replacement_requires_owner_identity_decision_and_valid_registration_before_retiring_old_device(): void
    {
        $person = User::factory()->create(['phone' => '0901234567']);
        $old = ApprovedDevice::factory()->for($person)->create(['status' => DeviceStatus::Active]);
        $entry = $this->submitRequest($person->phone);
        $this->getJson('/enrollment/options')->assertForbidden();
        $this->getJson('/api/enrollment')->assertUnauthorized();
        $seller = $this->signInAs('SELLER');
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'existing', 'user_id' => $person->id])->assertForbidden();
        $this->signInAs('OWNER');
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'existing', 'user_id' => $seller->id, 'expected_device_id' => null])->assertConflict();
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'existing', 'user_id' => $person->id, 'expected_device_id' => $old->id])->assertOk();
        $this->getJson('/enrollment/status')->assertJsonPath('status', 'approved');
        $this->getJson('/enrollment/options')->assertOk()->assertJsonPath('options.user.displayName', $person->name);
        $this->postJson('/enrollment/passkey', ['name' => 'iPhone'])->assertUnprocessable();
        self::assertSame(DeviceStatus::Active, $old->fresh()->status);
        self::assertSame('approved', $entry->fresh()->status);
        $this->withCookie('crm_member_request', 'unrelated-browser');
        $this->getJson('/enrollment/options')->assertForbidden();
        $this->getJson('/enrollment/status')->assertJsonPath('status', 'none');
        $this->postJson("/api/enrollment/{$entry->id}/reject")->assertOk();
        self::assertSame('rejected', $entry->fresh()->status);
    }

    public function test_enrollment_cannot_finish_if_active_device_changed_after_owner_approval(): void
    {
        $person = User::factory()->create(['phone' => '0901234567']);
        $old = ApprovedDevice::factory()->for($person)->create(['status' => DeviceStatus::Active]);
        $entry = $this->submitRequest($person->phone);
        $owner = $this->signInAs('OWNER');
        $this->postJson("/api/enrollment/{$entry->id}/approve", [
            'identity' => 'existing',
            'user_id' => $person->id,
            'expected_device_id' => $old->id,
        ])->assertOk();

        $replacement = ApprovedDevice::factory()->for($person)->create(['status' => DeviceStatus::Pending]);
        app(DeviceApprovalService::class)->approve($replacement, $owner);

        $this->getJson('/enrollment/options')->assertConflict();
        self::assertSame(DeviceStatus::Revoked, $old->fresh()->status);
        self::assertSame(DeviceStatus::Active, $replacement->fresh()->status);
        self::assertSame('rejected', $entry->fresh()->status);
    }

    public function test_owner_can_link_legacy_identity_and_cannot_link_owner_or_silently_grant_roles(): void
    {
        $legacy = User::factory()->create();
        $entry = $this->submitRequest('0901234567', 'Yêu cầu liên kết');
        $owner = $this->signInAs('OWNER');
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'existing', 'user_id' => $owner->id, 'expected_device_id' => null])->assertConflict();
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'existing', 'user_id' => $legacy->id, 'expected_device_id' => null])->assertOk();
        self::assertSame($entry->phone, $legacy->fresh()->phone);
        self::assertSame($legacy->id, $entry->fresh()->user_id);
        $this->withCookie('crm_member_request', 'other-browser');
        $new = $this->submitRequest('0909999999', 'Tân');
        $this->postJson("/api/enrollment/{$new->id}/approve", ['identity' => 'new', 'role_id' => $owner->role_id, 'expected_device_id' => null])->assertOk();
        $account = User::findOrFail($new->fresh()->user_id);
        self::assertNull($account->role_id);
        self::assertFalse($account->hasPermission('inventory.view'));
    }

    public function test_expired_rejected_or_closed_requests_cannot_start_registration(): void
    {
        $entry = $this->submitRequest('0901234567', 'Thành viên');
        $this->signInAs('OWNER');
        $this->postJson("/api/enrollment/{$entry->id}/approve", ['identity' => 'new', 'expected_device_id' => null])->assertOk();
        DB::table('device_admission_settings')->where('id', 1)->update(['open' => false]);
        $this->getJson('/enrollment/options')->assertNotFound();
        $this->getJson('/enrollment/status')->assertNotFound();
        DB::table('device_admission_settings')->where('id', 1)->update(['open' => true]);
        $entry->update(['expires_at' => now()->subSecond()]);
        $this->getJson('/enrollment/options')->assertForbidden();
        $this->getJson('/enrollment/status')->assertJsonPath('status', 'expired');
    }
}
