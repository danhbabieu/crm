<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceAdmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['app.spa_entry' => base_path('../frontend/index.html')]);
    }

    public function test_owner_can_close_and_reopen_on_recognized_device(): void
    {
        $device = $this->activeDevice(RoleKey::Owner);
        $this->actingAs($device->user)->withDevice($device);
        $this->getJson('/api/admission')->assertOk()->assertJsonPath('open', true);
        $this->patchJson('/api/admission', ['open' => false])->assertOk()->assertJsonPath('open', false);
        $this->get('/')->assertOk()->assertSee('<meta name="crm-admission" content="closed">', false);
        $this->patchJson('/api/admission', ['open' => true])->assertOk()->assertJsonPath('open', true);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admission.changed', 'actor_id' => $device->user_id]);
    }

    public function test_numeric_id_and_plaintext_cookie_cannot_impersonate_device(): void
    {
        $device = $this->activeDevice(RoleKey::Owner);
        $this->actingAs($device->user)->withCredentials()->withUnencryptedCookie('crm_device', (string) $device->id)
            ->withHeader('X-Device-Id', (string) $device->id);
        $this->getJson('/api/me')->assertForbidden();
        $this->patchJson('/api/admission', ['open' => false])->assertForbidden();
    }

    public function test_closed_unknown_browser_is_redirected_before_html_and_denied_all_auth_routes(): void
    {
        $this->closeAdmission();
        foreach (['/', '/index.html'] as $path) {
            $this->get($path)->assertRedirect('https://nhakhoa.vn')->assertDontSee('Game Săn');
        }
        foreach (['/api/me', '/passkeys/login/options', '/passkeys/first-owner/options', '/user/passkeys/options'] as $path) {
            $this->getJson($path)->assertNotFound()->assertContent('');
        }
        $this->postJson('/api/devices')->assertNotFound();
    }

    public function test_cookie_is_bound_to_active_device_and_its_user(): void
    {
        $device = $this->activeDevice(RoleKey::Seller);
        $other = $this->activeDevice(RoleKey::Owner);
        $this->withDevice($device)->actingAs($other->user)->getJson('/api/me')->assertForbidden();
        $this->actingAs($device->user)->patchJson('/api/admission', ['open' => false])->assertForbidden();
        $this->closeAdmission();
        $this->get('/')->assertOk();
        $device->user->update(['is_active' => false]);
        $this->get('/')->assertRedirect('https://nhakhoa.vn');
        $device->user->update(['is_active' => true]);
        $device->update(['status' => DeviceStatus::Revoked]);
        $this->get('/')->assertRedirect('https://nhakhoa.vn');
    }

    private function closeAdmission(): void
    {
        DB::table('device_admission_settings')->where('id', 1)->update(['open' => false]);
    }

    private function activeDevice(RoleKey $role): ApprovedDevice
    {
        $user = User::factory()->for(Role::where('key', $role->value)->firstOrFail())->create();

        return ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
    }
}
