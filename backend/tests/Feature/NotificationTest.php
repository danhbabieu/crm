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
use App\Services\WebPushNotifier;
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

    public function test_long_push_endpoints_preserve_case_after_a_shared_prefix(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id);
        $prefix = 'https://push.example/'.str_repeat('a', 1500);

        foreach (['Token', 'token'] as $suffix) {
            $this->postJson('/api/push-subscriptions', [
                'endpoint' => $prefix.$suffix,
                'public_key' => 'public',
                'auth_token' => 'token',
            ])->assertCreated();
        }

        self::assertDatabaseCount('push_subscriptions', 2);
    }

    public function test_web_push_payload_is_minimal_and_excludes_sensitive_notification_text(): void
    {
        $notification = new Notification([
            'id' => 'notification-1',
            'type' => 'order.confirmed',
            'title' => 'Đơn của Nguyễn Văn A',
            'body' => '0901234567 · 12 Nguyễn Trãi · giá thu 15000000',
            'target_type' => 'order',
            'target_id' => 'order-1',
            'data' => [
                'customer_name' => 'Nguyễn Văn A',
                'phone' => '0901234567',
                'address' => '12 Nguyễn Trãi',
                'collection_price' => 15000000,
            ],
        ]);

        $payload = app(WebPushNotifier::class)->payload($notification);

        self::assertSame([
            'title' => 'CRM có cập nhật mới',
            'body' => 'Mở CRM để xem chi tiết.',
            'type' => 'order.confirmed',
            'target_type' => 'order',
            'target_id' => 'order-1',
            'notification_id' => 'notification-1',
        ], json_decode($payload, true, 512, JSON_THROW_ON_ERROR));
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
