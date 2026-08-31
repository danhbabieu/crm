<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Notification;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\NotificationRouter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_related_role_and_assignee_receive_deep_linked_notifications_but_unrelated_user_does_not(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $accountant = $this->user(RoleKey::Accountant);
        $seller = $this->user(RoleKey::Seller);
        $otherSeller = $this->user(RoleKey::Seller);
        $delivery = $this->user(RoleKey::Delivery);
        $sellerDevice = $this->activeDevice($seller);

        app(NotificationRouter::class)->send('delivery.updated', [
            'recipients' => [$owner, $accountant, $seller, $delivery],
            'exclude' => [$otherSeller],
            'title' => 'Đơn đã giao',
            'body' => 'Khách đã nhận hàng',
            'target_type' => 'delivery',
            'target_id' => 'delivery-1',
        ]);

        self::assertDatabaseHas('notifications', ['user_id' => $owner->id, 'target_type' => 'delivery', 'target_id' => 'delivery-1']);
        self::assertDatabaseHas('notifications', ['user_id' => $delivery->id, 'type' => 'delivery.updated']);
        self::assertDatabaseMissing('notifications', ['user_id' => $otherSeller->id]);

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $sellerDevice->id)->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.target_type', 'delivery');
        $notification = Notification::query()->where('user_id', $seller->id)->firstOrFail();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $sellerDevice->id)->postJson("/api/notifications/{$notification->id}/read")->assertOk();
        self::assertNotNull($notification->fresh()->read_at);
    }

    public function test_push_subscription_is_private_and_replaceable_per_endpoint(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $payload = ['endpoint' => 'https://push.example/subscription-1', 'public_key' => 'public', 'auth_token' => 'auth', 'content_encoding' => 'aes128gcm'];

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson('/api/push-subscriptions', $payload)->assertCreated();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson('/api/push-subscriptions', [...$payload, 'auth_token' => 'rotated'])->assertOk();
        self::assertDatabaseCount('push_subscriptions', 1);
        self::assertDatabaseHas('push_subscriptions', ['user_id' => $seller->id, 'auth_token' => 'rotated']);
    }

    public function test_reservation_workflow_routes_notification_to_inventory_roles(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $this->activeDevice($owner);
        $seller = $this->user(RoleKey::Seller);
        $sellerDevice = $this->activeDevice($seller);
        $otherSeller = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $sellerDevice->id)->postJson("/api/products/{$product->id}/reserve")->assertCreated();

        self::assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'reservation.created', 'target_id' => (string) $product->id]);
        self::assertDatabaseMissing('notifications', ['user_id' => $seller->id, 'type' => 'reservation.created']);
        self::assertDatabaseMissing('notifications', ['user_id' => $otherSeller->id, 'type' => 'reservation.created']);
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
