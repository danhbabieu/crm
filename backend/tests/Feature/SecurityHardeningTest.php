<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_notification_center_requires_an_approved_device(): void
    {
        $seller = $this->user(RoleKey::Seller);

        $this->actingAs($seller)->getJson('/api/notifications')->assertForbidden();
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $seller = $this->user(RoleKey::Seller);
        $sellerDevice = $this->activeDevice($seller);
        $notification = Notification::create([
            'user_id' => $owner->id,
            'type' => 'test',
            'title' => 'Private',
            'body' => 'Private',
            'target_type' => 'order',
            'target_id' => '1',
            'data' => [],
            'created_at' => now(),
        ]);

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $sellerDevice->id)->postJson("/api/notifications/{$notification->id}/read")->assertNotFound();
        self::assertNull($notification->fresh()->read_at);
    }

    public function test_private_media_has_no_public_storage_route(): void
    {
        $this->get('/storage/media/1/detail.jpg')->assertNotFound();
        self::assertFalse(is_dir(public_path('storage')));
    }

    private function user(RoleKey $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('key', $role->value)->valueOrFail('id')]);
    }

    private function activeDevice(User $user): ApprovedDevice
    {
        return ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
    }
}
