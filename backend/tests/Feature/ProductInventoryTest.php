<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\ProductStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_lot_and_product_can_be_created_with_optional_source_seller(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($accountant);
        $sourceSeller = $this->user(RoleKey::Seller);

        $lot = $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/lots', [
                'display_name' => '31/08/2026',
                'internal_code' => 'LOT-310826',
                'arrived_on' => '2026-08-31',
                'source_seller_id' => $sourceSeller->id,
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/products', [
                'lot_id' => $lot['id'],
                'code' => 'DHW-001',
                'name' => 'Đồng hồ treo tường gỗ',
                'group' => 'WALL_CLOCK',
                'type' => 'đồng hồ quả lắc',
                'brand' => 'Odo',
                'keywords' => ['8 côn', 'gỗ gụ'],
                'hammer_count' => 8,
                'source_seller_id' => $sourceSeller->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'DHW-001')
            ->assertJsonPath('data.lot_id', $lot['id']);

        self::assertDatabaseHas('products', [
            'code' => 'DHW-001',
            'source_seller_id' => $sourceSeller->id,
            'status' => ProductStatus::Available->value,
        ]);
    }

    public function test_product_code_is_unique(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($accountant);
        Product::factory()->create(['code' => 'DUP-001']);

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/products', [
                'code' => 'DUP-001',
                'name' => 'Sản phẩm trùng mã',
                'group' => 'OTHER',
            ])
            ->assertUnprocessable();
    }

    public function test_accountant_can_set_each_cost_once_but_owner_can_edit_afterward(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);
        $product = Product::factory()->create();

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $accountantDevice->id)
            ->patchJson("/api/products/{$product->id}", [
                'purchase_price' => 1000000,
                'collection_price' => 1500000,
            ])
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 1000000)
            ->assertJsonPath('data.collection_price', 1500000);

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $accountantDevice->id)
            ->patchJson("/api/products/{$product->id}", ['purchase_price' => 1100000])
            ->assertForbidden();

        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $this->actingAs($owner)
            ->withHeader('X-Device-Id', (string) $ownerDevice->id)
            ->patchJson("/api/products/{$product->id}", ['purchase_price' => 1100000])
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 1100000);
    }

    public function test_seller_can_see_collection_price_but_not_purchase_price(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);
        $product = Product::factory()->create([
            'purchase_price' => 1000000,
            'collection_price' => 1500000,
        ]);

        $this->actingAs($seller)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.collection_price', 1500000)
            ->assertJsonMissingPath('data.purchase_price');
    }

    public function test_reserved_product_identifies_the_employee_holding_it(): void
    {
        $viewer = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($viewer);
        $holder = $this->user(RoleKey::Seller);
        $product = Product::factory()->create([
            'status' => ProductStatus::Reserved,
            'seller_id' => $holder->id,
        ]);

        $this->actingAs($viewer)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.reserved_by.id', $holder->id)
            ->assertJsonPath('data.reserved_by.name', $holder->name);
    }

    public function test_search_prioritizes_exact_code_and_hides_another_sellers_sold_product(): void
    {
        $sellerA = $this->user(RoleKey::Seller);
        $deviceA = $this->activeDevice($sellerA);
        $sellerB = $this->user(RoleKey::Seller);
        $accountant = $this->user(RoleKey::Accountant);
        $deviceAccountant = $this->activeDevice($accountant);

        Product::factory()->create([
            'code' => 'CLOCK-ALPHA',
            'name' => 'Đồng hồ Odo 8 côn',
            'brand' => 'Odo',
            'keywords' => ['gỗ gụ'],
            'collection_price' => 2000000,
        ]);
        Product::factory()->create([
            'code' => 'CLOCK-BETA',
            'name' => 'Đồng hồ Odo 8 côn',
            'brand' => 'Odo',
            'collection_price' => 2100000,
        ]);
        Product::factory()->create([
            'code' => 'SOLD-B',
            'name' => 'Đồng hồ đã bán của B',
            'status' => ProductStatus::Sold,
            'seller_id' => $sellerB->id,
        ]);

        $this->actingAs($sellerA)
            ->withHeader('X-Device-Id', (string) $deviceA->id)
            ->getJson('/api/products?q=clock-alpha')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'CLOCK-ALPHA')
            ->assertJsonMissing(['code' => 'SOLD-B']);

        $this->actingAs($sellerA)
            ->withHeader('X-Device-Id', (string) $deviceA->id)
            ->getJson('/api/products?q=8%20CON')
            ->assertOk()
            ->assertJsonFragment(['code' => 'CLOCK-ALPHA']);

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $deviceAccountant->id)
            ->getJson('/api/products?q=da%20ban%20cua%20B')
            ->assertOk()
            ->assertJsonFragment(['code' => 'SOLD-B']);
    }

    private function user(RoleKey $role): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('key', $role->value)->valueOrFail('id'),
        ]);
    }

    private function activeDevice(User $user): ApprovedDevice
    {
        return ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
    }
}
