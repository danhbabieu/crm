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
            ->withDevice($device)
            ->postJson('/api/lots', [
                'display_name' => '31/08/2026',
                'internal_code' => 'LOT-310826',
                'arrived_on' => '2026-08-31',
                'source_seller_id' => $sourceSeller->id,
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($accountant)
            ->withDevice($device)
            ->postJson('/api/products', [
                'lot_id' => $lot['id'],
                'name' => 'Đồng hồ treo tường gỗ',
                'group' => 'WALL_CLOCK',
                'type' => 'đồng hồ quả lắc',
                'brand' => 'Odo',
                'keywords' => ['8 côn', 'gỗ gụ'],
                'hammer_count' => 8,
                'source_seller_id' => $sourceSeller->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', '1')
            ->assertJsonPath('data.lot_id', $lot['id']);

        self::assertDatabaseHas('products', [
            'code' => '1',
            'source_seller_id' => $sourceSeller->id,
            'status' => ProductStatus::Available->value,
        ]);
    }

    public function test_location_requires_inventory_supervision_and_checks_revision(): void
    {
        $accountant=$this->user(RoleKey::Accountant);
        $product=Product::factory()->create();
        $this->actingAs($accountant)->withDevice($this->activeDevice($accountant));
        $url="/api/products/{$product->id}/location";
        $move=['location_code'=>'CASE_WORK','location_note'=>'Kệ số 3','revision'=>0];
        $this->patchJson($url,$move)->assertOk()->assertJsonPath('data.location_revision',1);
        $this->patchJson($url,$move)->assertConflict();
        $seller=$this->user(RoleKey::Seller);
        $this->actingAs($seller)->withDevice($this->activeDevice($seller));
        $this->getJson("/api/products/{$product->id}")->assertOk()->assertJsonPath('data.location_note','Kệ số 3');
        $this->patchJson($url,$move)->assertForbidden();
        $this->postJson('/api/lots',['arrived_on'=>'2026-12-03','owner_name'=>'Chủ hàng'])->assertForbidden();
    }

    public function test_member_comments_and_two_day_hold(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();
        $this->actingAs($seller)->withDevice($this->activeDevice($seller))
            ->postJson("/api/products/{$product->id}/comments", ['body'=>'Kiểm tra mặt số'])
            ->assertCreated()->assertJsonPath('data.author.name', $seller->name);
        $this->getJson('/api/products')->assertJsonPath('data.0.comments.0.body', 'Kiểm tra mặt số');
        $this->postJson("/api/products/{$product->id}/reserve", ['days'=>8])->assertUnprocessable();
        $this->postJson("/api/products/{$product->id}/reserve", ['days'=>2])->assertCreated();
        $expiry = $this->getJson("/api/products/{$product->id}")->json('data.reservation_expires_at');
        self::assertNotNull($expiry);
        $this->getJson('/api/products')->assertJsonPath('data.0.reservation_expires_at', $expiry);
        $this->postJson("/api/products/{$product->id}/comments", ['body'=>'Ghi chú thứ hai'])->assertCreated();
        $other = $this->user(RoleKey::Seller);
        $this->actingAs($other)->withDevice($this->activeDevice($other))->postJson("/api/products/{$product->id}/comments", ['body'=>'Đã kiểm tra'])->assertCreated();
        $this->getJson("/api/products/{$product->id}")->assertJsonCount(4,'data.comments')
            ->assertJsonPath('data.comments.0.body','Kiểm tra mặt số')->assertJsonPath('data.comments.1.author.name',$seller->name)
            ->assertJsonPath('data.comments.3.author.name',$other->name);
        $this->travel(47)->hours();
        $this->artisan('crm:expire-holds')->assertSuccessful();
        self::assertSame(ProductStatus::Reserved, $product->fresh()->status);
        $this->travel(1)->hours();
        $this->artisan('crm:expire-holds')->assertSuccessful();
        $this->artisan('crm:expire-holds')->assertSuccessful();
        self::assertSame(5, $product->comments()->count());
        self::assertStringContainsString('Hệ thống tự nhả', $product->comments()->reorder('id', 'desc')->first()->body);
        self::assertSame(ProductStatus::Available, $product->fresh()->status);
    }

    public function test_two_arrivals_from_the_same_owner_can_have_distinct_contents(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $this->actingAs($actor)->withDevice($this->activeDevice($actor));
        $arrival = ['arrived_on' => '2026-12-01', 'owner_name' => 'Chủ hàng A'];
        $first = $this->postJson('/api/lots', $arrival)->assertCreated()->json('data.id');
        $second = $this->postJson('/api/lots', $arrival)->assertCreated()->json('data.id');
        $item = ['name' => 'Đồng hồ', 'group' => 'WALL_CLOCK', 'warehouse' => 'Kho A', 'listing_price' => 250000];
        $this->postJson('/api/products', $item)->assertUnprocessable();
        foreach ([$first, $first, $second] as $id) {
            $this->postJson('/api/products', $item + ['lot_id' => $id])->assertCreated()
                ->assertJsonPath('data.attributes.warehouse', 'Kho A')->assertJsonPath('data.lot_id', $id);
        }
        $counts = collect($this->getJson('/api/lots')->assertOk()->json('data'))->pluck('products_count', 'id');
        self::assertSame(2, $counts[$first]);
        self::assertSame(1, $counts[$second]);
    }

    public function test_product_code_is_unique(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($accountant);
        Product::factory()->create(['code' => 'DUP-001']);

        $this->actingAs($accountant)
            ->withDevice($device)
            ->postJson('/api/products', [
                'code' => 'DUP-001',
                'name' => 'Sản phẩm trùng mã',
                'group' => 'OTHER',
            ])
            ->assertUnprocessable();
    }

    public function test_accountant_and_owner_can_edit_costs(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $accountantDevice = $this->activeDevice($accountant);
        $product = Product::factory()->create();

        $this->actingAs($accountant)
            ->withDevice($accountantDevice)
            ->patchJson("/api/products/{$product->id}", [
                'purchase_price' => 1000000,
                'collection_price' => 1500000,
            ])
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 1000000)
            ->assertJsonPath('data.collection_price', 1500000);

        $this->actingAs($accountant)
            ->withDevice($accountantDevice)
            ->patchJson("/api/products/{$product->id}", ['purchase_price' => 1100000])
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 1100000);

        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = $this->activeDevice($owner);
        $this->actingAs($owner)
            ->withDevice($ownerDevice)
            ->patchJson("/api/products/{$product->id}", ['purchase_price' => 1200000])
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 1200000);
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
            ->withDevice($device)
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
            ->withDevice($device)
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
            ->withDevice($deviceA)
            ->getJson('/api/products?q=clock-alpha')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'CLOCK-ALPHA')
            ->assertJsonMissing(['code' => 'SOLD-B']);

        $this->actingAs($sellerA)
            ->withDevice($deviceA)
            ->getJson('/api/products?q=8%20CON')
            ->assertOk()
            ->assertJsonFragment(['code' => 'CLOCK-ALPHA']);

        $this->actingAs($accountant)
            ->withDevice($deviceAccountant)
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
