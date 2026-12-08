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

        $this->actingAs($seller)->withDevice($sellerDevice)->getJson('/api/notifications')->assertOk()->assertJsonPath('data.0.target_type', 'delivery');
        $notification = Notification::query()->where('user_id', $seller->id)->firstOrFail();
        $this->actingAs($seller)->withDevice($sellerDevice)->postJson("/api/notifications/{$notification->id}/read")->assertOk();
        self::assertNotNull($notification->fresh()->read_at);
    }

    public function test_push_subscription_is_private_and_replaceable_per_endpoint(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $payload = ['endpoint' => 'https://push.example/subscription-1', 'public_key' => 'public', 'auth_token' => 'auth', 'content_encoding' => 'aes128gcm'];

        $this->actingAs($seller)->withDevice($device)->postJson('/api/push-subscriptions', $payload)->assertCreated();
        $this->actingAs($seller)->withDevice($device)->postJson('/api/push-subscriptions', [...$payload, 'auth_token' => 'rotated'])->assertOk();
        self::assertDatabaseCount('push_subscriptions', 1);
        self::assertDatabaseHas('push_subscriptions', ['user_id' => $seller->id, 'approved_device_id'=>$device->id,'auth_token' => 'rotated']);
        $endpoint = ['endpoint' => $payload['endpoint']];
        $this->postJson('/api/push-subscriptions/status', $endpoint)->assertJsonPath('enabled', true);
        $other = $this->user(RoleKey::Seller);
        $this->actingAs($other)->withDevice($this->activeDevice($other))->deleteJson('/api/push-subscriptions', $endpoint)->assertOk();
        $this->actingAs($seller)->withDevice($device)->postJson('/api/push-subscriptions/status', $endpoint)->assertJsonPath('enabled', true);
        $this->deleteJson('/api/push-subscriptions', $endpoint)->assertOk();
        $this->postJson('/api/push-subscriptions/status', $endpoint)->assertJsonPath('enabled', false);

    }

    public function test_long_push_endpoints_preserve_case_after_a_shared_prefix(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $this->actingAs($seller)->withDevice($device);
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

    public function test_new_reservation_notifies_the_team_except_the_updater(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $this->activeDevice($owner);
        $seller = $this->user(RoleKey::Seller);
        $sellerDevice = $this->activeDevice($seller);
        $otherSeller = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();

        $product->comments()->create(['user_id'=>$owner->id,'body'=>'Đã kiểm tra']);
        $this->actingAs($seller)->withDevice($sellerDevice)->postJson("/api/products/{$product->id}/reserve")->assertCreated();

        self::assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'reservation.created', 'target_id' => (string) $product->id]);
        self::assertDatabaseMissing('notifications', ['user_id' => $seller->id, 'type' => 'reservation.created', 'target_id' => (string) $product->id]);
        self::assertDatabaseHas('notifications', ['user_id' => $otherSeller->id, 'type' => 'reservation.created', 'target_id' => (string) $product->id]);
    }

    public function test_product_activity_only_notifies_other_eligible_members(): void
    {
        $actor = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($actor);
        $seller = $this->user(RoleKey::Seller);
        $accountant = $this->user(RoleKey::Accountant);
        $product = Product::factory()->create(['listing_price' => 200000]);

        $this->actingAs($actor)->withDevice($ownerDevice)
            ->postJson("/api/products/{$product->id}/comments", ['body' => 'Kiểm tra mặt số'])->assertCreated();
        $this->assertDatabaseHas('notifications', ['user_id' => $seller->id, 'type' => 'product.commented']);
        $beforePriceUpdate = Notification::count();
        $url = "/api/products/{$product->id}";
        $this->actingAs($accountant)->withDevice($this->activeDevice($accountant));
        $this->patchJson($url, ['listing_price' => 250000, 'price_note' => 'Ghi chú riêng'])->assertOk();
        $this->assertSame($beforePriceUpdate, Notification::count());
        $this->getJson($url)->assertOk()->assertJsonPath('data.price_history.0.note', 'Ghi chú riêng')
            ->assertJsonPath('data.price_history.0.before', 200000)
            ->assertJsonPath('data.price_history.0.after', 250000);
        $this->patchJson($url, ['listing_price' => 123456])->assertOk();
        $this->patchJson($url, ['listing_price' => '123456'])->assertOk();
        $this->assertSame(2, Notification::where('type', 'product.price_updated')->count());
        $this->actingAs($seller)->withDevice($this->activeDevice($seller));
        $this->getJson($url)->assertOk()->assertJsonCount(1,'data.price_history')->assertJsonPath('data.price_history.0.after',123456)->assertDontSee('Ghi chú riêng');
        $this->patchJson($url, ['listing_price' => 1])->assertForbidden();
        $this->actingAs($actor)->withDevice($ownerDevice);
        $this->assertDatabaseHas('notifications', ['user_id' => $seller->id, 'type' => 'product.price_updated']);
        $this->patchJson("/api/products/{$product->id}", ['name' => 'Đồng hồ mới'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $seller->id, 'type' => 'product.updated']);
    }

    public function test_accountant_can_hold_and_confirm_for_seller_but_seller_cannot_impersonate_another(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $seller = $this->user(RoleKey::Seller);
        $other = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();
        $url = "/api/products/{$product->id}/reserve";
        $this->actingAs($other)->withDevice($this->activeDevice($other))->postJson($url,['seller_id'=>$seller->id])->assertForbidden();
        $this->actingAs($accountant)->withDevice($this->activeDevice($accountant))->postJson($url,['seller_id'=>$seller->id,'days'=>3])
            ->assertCreated()->assertJsonPath('data.holder.id',$seller->id);
        $this->assertDatabaseHas('notifications',['user_id'=>$seller->id,'type'=>'reservation.created']);
        $this->postJson('/api/orders',['seller_id'=>$seller->id,'items'=>[['product_id'=>$product->id]]])->assertCreated();
        $this->assertDatabaseHas('orders',['seller_id'=>$seller->id]);
        $this->assertSame(2,$product->comments()->where('user_id',$accountant->id)->where('body','like','%('.$accountant->name.' cập nhật)%')->count());
        $this->assertDatabaseMissing('notifications',['user_id'=>$accountant->id]);
        $this->assertDatabaseHas('notifications',['user_id'=>$other->id,'type'=>'order.confirmed']);
    }

    public function test_available_comment_reaches_driver_without_exposing_note_and_reserved_comment_stays_scoped(): void
    {
        $actor = $this->user(RoleKey::Seller);
        $driver = $this->user(RoleKey::Delivery);
        $inactive = $this->user(RoleKey::Accountant);
        $inactive->update(['is_active'=>false]);
        $product = Product::factory()->create();
        $this->actingAs($actor)->withDevice($this->activeDevice($actor));
        $url = "/api/products/{$product->id}/comments";
        $this->postJson($url,['body'=>'Nội dung nội bộ'])->assertCreated();
        $notice = Notification::where('user_id',$driver->id)->where('type','product.commented')->sole();
        self::assertStringNotContainsString('Nội dung nội bộ',$notice->body);
        $this->postJson("/api/products/{$product->id}/reserve")->assertCreated();
        $this->postJson($url,['body'=>'Sau khi giữ'])->assertCreated();
        self::assertSame(1,Notification::where('user_id',$driver->id)->where('type','product.commented')->count());
        $this->assertDatabaseMissing('notifications',['user_id'=>$inactive->id]);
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
