<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_delivery_state_machine_rejects_illegal_transition_and_stores_cod_on_delivery(): void
    {
        [$seller, $device, $order] = $this->orderContext();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/orders/{$order->id}/delivery", [
            'method' => 'INTERNAL',
            'cod_amount' => 1750000,
        ])->assertCreated()->assertJsonPath('data.cod_amount', 1750000);
        $delivery = Delivery::query()->firstOrFail();

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/deliveries/{$delivery->id}/transition", ['status' => 'IN_TRANSIT'])->assertUnprocessable();
        foreach (['PACKED', 'HANDED_TO_INTERNAL_DELIVERY', 'IN_TRANSIT', 'DELIVERED'] as $status) {
            $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/deliveries/{$delivery->id}/transition", ['status' => $status])->assertOk();
        }

        self::assertSame(OrderStatus::Sold, $order->fresh()->status);
        self::assertSame(ProductStatus::Sold, $order->items()->first()->product->fresh()->status);
        self::assertSame(1750000, $delivery->fresh()->cod_amount);
    }

    public function test_delivery_agent_can_only_view_assigned_delivery(): void
    {
        [$seller, $device, $order] = $this->orderContext();
        $agent = $this->user(RoleKey::Delivery);
        $agentDevice = $this->activeDevice($agent);
        $otherAgent = $this->user(RoleKey::Delivery);
        $otherDevice = $this->activeDevice($otherAgent);
        $delivery = Delivery::create(['order_id' => $order->id, 'method' => 'CARRIER', 'status' => 'WAITING_PACK', 'assigned_to_id' => $agent->id, 'cod_amount' => 0]);

        $this->actingAs($agent)->withHeader('X-Device-Id', (string) $agentDevice->id)->getJson("/api/deliveries/{$delivery->id}")->assertOk();
        $this->actingAs($otherAgent)->withHeader('X-Device-Id', (string) $otherDevice->id)->getJson("/api/deliveries/{$delivery->id}")->assertNotFound();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->getJson("/api/deliveries/{$delivery->id}")->assertOk();
    }

    public function test_return_preserves_order_and_only_owner_can_relist_returned_product(): void
    {
        [$seller, $device, $order] = $this->orderContext();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/orders/{$order->id}/delivery", ['method' => 'INTERNAL'])->assertCreated();
        $delivery = Delivery::query()->firstOrFail();
        foreach (['PACKED', 'HANDED_TO_INTERNAL_DELIVERY', 'IN_TRANSIT', 'DELIVERED', 'RETURNING', 'RETURNED'] as $status) {
            $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/deliveries/{$delivery->id}/transition", ['status' => $status])->assertOk();
        }
        $product = $order->items()->first()->product;
        self::assertSame(OrderStatus::Returned, $order->fresh()->status);
        self::assertSame(ProductStatus::Returned, $product->fresh()->status);
        self::assertDatabaseHas('return_events', ['order_id' => $order->id, 'product_id' => $product->id]);

        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/products/{$product->id}/relist")->assertForbidden();
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $this->actingAs($owner)->withHeader('X-Device-Id', (string) $ownerDevice->id)->postJson("/api/products/{$product->id}/relist")->assertOk();
        self::assertSame(ProductStatus::Available, $product->fresh()->status);
        self::assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Returned->value]);
    }

    /** @return array{0: User, 1: ApprovedDevice, 2: Order} */
    private function orderContext(): array
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $product = Product::factory()->create();
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/products/{$product->id}/reserve")->assertCreated();
        $customer = Customer::factory()->create();
        $orderId = $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson('/api/orders', ['customer_id' => $customer->id, 'items' => [['product_id' => $product->id, 'sale_price' => 2000000]]])->assertCreated()->json('data.id');

        return [$seller, $device, Order::query()->findOrFail($orderId)];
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
