<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\ProductStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_optional_contact_cod_and_order_history(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $this->actingAs($seller)->withDevice($this->activeDevice($seller));
        foreach ([[], ['cod_amount' => 0], ['customer_address' => 'Kho A'], ['customer_name' => 'An', 'customer_phone' => '0981234567', 'cod_amount' => 250000]] as $contact) {
            $product = Product::factory()->create();
            $this->postJson('/api/orders', $contact + ['items' => [['product_id' => $product->id]]])
                ->assertCreated()->assertJsonPath('data.cod_amount', $contact['cod_amount'] ?? null)
                ->assertJsonPath('data.customer_snapshot.name', $contact['customer_name'] ?? null)
                ->assertJsonPath('data.customer_snapshot.address.address_line', $contact['customer_address'] ?? null)
                ->assertJsonPath('data.items.0.sale_price', null);
            self::assertSame(1, $product->comments()->where('user_id', $seller->id)->count());
        }
        $this->getJson('/api/customers?prefix=09812')->assertOk()->assertJsonPath('data.0.name', 'An');
    }

    public function test_one_product_cannot_have_two_active_reservations(): void
    {
        $sellerA = $this->user(RoleKey::Seller);
        $deviceA = $this->activeDevice($sellerA);
        $sellerB = $this->user(RoleKey::Seller);
        $deviceB = $this->activeDevice($sellerB);
        $product = Product::factory()->create();

        $this->actingAs($sellerA)
            ->withDevice($deviceA)
            ->postJson("/api/products/{$product->id}/reserve")
            ->assertCreated()
            ->assertJsonPath('data.product.status', ProductStatus::Reserved->value);

        $this->actingAs($sellerB)
            ->withDevice($deviceB)
            ->postJson("/api/products/{$product->id}/reserve")
            ->assertUnprocessable();
    }

    public function test_order_uses_authenticated_seller_and_supports_multiple_products_with_customer_snapshot(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $products = Product::factory()->count(2)->create(['collection_price' => 1200000]);
        foreach ($products as $product) {
            $this->reserve($seller, $device, $product);
        }
        $customer = Customer::factory()->create(['name' => 'Khách snapshot', 'phone' => '0901111222', 'normalized_phone' => '0901111222']);
        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'recipient_name' => 'Người nhận snapshot',
            'phone' => '0901111222',
            'address_line' => 'Số 1 đường mẫu',
            'province' => 'Hà Nội',
        ]);

        $response = $this->actingAs($seller)
            ->withDevice($device)
            ->postJson('/api/orders', [
                'customer_id' => $customer->id,
                'address_id' => $address->id,
                'items' => [
                    ['product_id' => $products[0]->id, 'sale_price' => 1500000],
                    ['product_id' => $products[1]->id, 'sale_price' => 1600000],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.seller_id', $seller->id)
            ->json('data');

        self::assertCount(2, $response['items']);
        self::assertDatabaseHas('orders', ['id' => $response['id'], 'seller_id' => $seller->id]);
        self::assertSame(1200000, OrderItem::query()->where('order_id', $response['id'])->value('collection_price_snapshot'));
    }

    public function test_collection_price_snapshot_does_not_change_when_product_price_changes(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $product = Product::factory()->create(['collection_price' => 1000000]);
        $this->reserve($seller, $device, $product);

        $order = $this->createOrder($seller, $device, $product);
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $this->actingAs($owner)
            ->withDevice($ownerDevice)
            ->patchJson("/api/products/{$product->id}", ['collection_price' => 1400000])
            ->assertOk();

        self::assertSame(1000000, $order->items()->value('collection_price_snapshot'));
    }

    public function test_sold_order_is_hidden_from_other_seller_but_visible_to_accountant(): void
    {
        $sellerA = $this->user(RoleKey::Seller);
        $deviceA = $this->activeDevice($sellerA);
        $product = Product::factory()->create();
        $this->reserve($sellerA, $deviceA, $product);
        $order = $this->createOrder($sellerA, $deviceA, $product);
        $order->update(['board_stage' => null]); // Exercise the historical workflow.
        $this->actingAs($sellerA)
            ->withDevice($deviceA)
            ->postJson("/api/orders/{$order->id}/sold")
            ->assertOk();

        $sellerB = $this->user(RoleKey::Seller);
        $deviceB = $this->activeDevice($sellerB);
        $this->actingAs($sellerB)->withDevice($deviceB)->getJson("/api/orders/{$order->id}")->assertNotFound();

        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);
        $this->actingAs($accountant)->withDevice($accountantDevice)->getJson("/api/orders/{$order->id}")->assertOk();
    }

    public function test_seller_transfer_is_a_separate_audited_action(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $sellerA = $this->user(RoleKey::Seller);
        $sellerB = $this->user(RoleKey::Seller);
        $deviceA = $this->activeDevice($sellerA);
        $product = Product::factory()->create();
        $this->reserve($sellerA, $deviceA, $product);
        $order = $this->createOrder($sellerA, $deviceA, $product);

        $this->actingAs($owner)
            ->withDevice($ownerDevice)
            ->postJson("/api/orders/{$order->id}/seller", ['seller_id' => $sellerB->id])
            ->assertOk()
            ->assertJsonPath('data.seller_id', $sellerB->id);

        self::assertDatabaseHas('audit_logs', ['action' => 'order.seller.transferred', 'entity_id' => (string) $order->id]);
    }

    private function reserve(User $user, ApprovedDevice $device, Product $product): void
    {
        $this->actingAs($user)->withDevice($device)->postJson("/api/products/{$product->id}/reserve")->assertCreated();
    }

    private function createOrder(User $seller, ApprovedDevice $device, Product $product): Order
    {
        $customer = Customer::factory()->create();

        return Order::query()->findOrFail($this->actingAs($seller)->withDevice($device)->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'sale_price' => 1500000]],
        ])->assertCreated()->json('data.id'));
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
