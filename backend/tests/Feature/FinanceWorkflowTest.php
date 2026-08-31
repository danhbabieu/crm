<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\OrderStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\FundEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_seller_sees_only_own_delivered_not_funded_total_and_accountant_sees_grouped_totals(): void
    {
        $sellerA = $this->user(RoleKey::Seller);
        $deviceA = $this->activeDevice($sellerA);
        $sellerB = $this->user(RoleKey::Seller);
        $deviceB = $this->activeDevice($sellerB);
        $own = $this->deliveredOrder($sellerA, $deviceA, 1100000);
        $this->deliveredOrder($sellerB, $deviceB, 2200000);

        $this->actingAs($sellerA)->withHeader('X-Device-Id', (string) $deviceA->id)->getJson('/api/finance/pending')->assertOk()->assertJsonPath('data.total', 1100000)->assertJsonCount(1, 'data.orders')->assertJsonPath('data.orders.0.id', $own->id);

        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);
        $this->actingAs($accountant)->withHeader('X-Device-Id', (string) $accountantDevice->id)->getJson('/api/finance/pending')->assertOk()->assertJsonPath('data.total', 3300000)->assertJsonPath('data.by_seller.0.total', 1100000)->assertJsonPath('data.by_seller.1.total', 2200000);
    }

    public function test_fund_entry_uses_server_snapshot_and_removes_order_from_pending(): void
    {
        [$seller, $device, $order] = $this->deliveredContext(1350000);
        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);

        $this->actingAs($accountant)->withHeader('X-Device-Id', (string) $accountantDevice->id)->postJson("/api/orders/{$order->id}/fund", ['amount' => 1])->assertCreated()->assertJsonPath('data.amount', 1350000);

        self::assertSame(OrderStatus::InFund, $order->fresh()->status);
        self::assertSame(1350000, FundEntry::query()->where('order_id', $order->id)->value('amount'));
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->getJson('/api/finance/pending')->assertOk()->assertJsonPath('data.total', 0)->assertJsonCount(0, 'data.orders');
    }

    public function test_owner_handover_total_is_server_calculated_and_only_owner_can_receive(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);
        $first = $this->fundedOrder($accountant, $accountantDevice, 1000000);
        $second = $this->fundedOrder($accountant, $accountantDevice, 2500000);

        $handover = $this->actingAs($accountant)->withHeader('X-Device-Id', (string) $accountantDevice->id)->postJson('/api/handovers', ['order_ids' => [$first->id, $second->id], 'total_amount' => 1])->assertCreated()->assertJsonPath('data.total_amount', 3500000)->json('data');
        $this->actingAs($accountant)->withHeader('X-Device-Id', (string) $accountantDevice->id)->postJson("/api/handovers/{$handover['id']}/receive")->assertForbidden();

        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $this->actingAs($owner)->withHeader('X-Device-Id', (string) $ownerDevice->id)->postJson("/api/handovers/{$handover['id']}/receive")->assertOk()->assertJsonPath('data.status', 'OWNER_RECEIVED');
        self::assertSame(OrderStatus::OwnerReceived, $first->fresh()->status);
        self::assertSame(OrderStatus::OwnerReceived, $second->fresh()->status);
    }

    private function deliveredOrder(User $seller, ApprovedDevice $device, int $collectionPrice): Order
    {
        [$seller, $device, $order] = $this->deliveredContext($collectionPrice, $seller, $device);

        return $order;
    }

    private function deliveredContext(int $collectionPrice, ?User $seller = null, ?ApprovedDevice $device = null): array
    {
        $seller ??= $this->user(RoleKey::Seller);
        $device ??= $this->activeDevice($seller);
        $product = Product::factory()->create(['collection_price' => $collectionPrice]);
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/products/{$product->id}/reserve")->assertCreated();
        $customer = Customer::factory()->create();
        $orderId = $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson('/api/orders', ['customer_id' => $customer->id, 'items' => [['product_id' => $product->id, 'sale_price' => $collectionPrice + 500000]]])->assertCreated()->json('data.id');
        $order = Order::query()->findOrFail($orderId);
        $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/orders/{$order->id}/delivery", ['method' => 'INTERNAL'])->assertCreated();
        $delivery = Delivery::query()->where('order_id', $order->id)->firstOrFail();
        foreach (['PACKED', 'HANDED_TO_INTERNAL_DELIVERY', 'IN_TRANSIT', 'DELIVERED'] as $status) {
            $this->actingAs($seller)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/deliveries/{$delivery->id}/transition", ['status' => $status])->assertOk();
        }

        return [$seller, $device, $order->fresh(['items'])];
    }

    private function fundedOrder(User $accountant, ApprovedDevice $device, int $price): Order
    {
        [$seller, $sellerDevice, $order] = $this->deliveredContext($price);
        $this->actingAs($accountant)->withHeader('X-Device-Id', (string) $device->id)->postJson("/api/orders/{$order->id}/fund", [])->assertCreated();

        return $order->fresh(['items']);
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
