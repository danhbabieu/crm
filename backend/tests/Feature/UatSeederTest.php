<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\UatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UatSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_uat_seeder_creates_repeatable_representative_data(): void
    {
        $this->seed(UatSeeder::class);
        $this->seed(UatSeeder::class);

        self::assertDatabaseCount('users', 5);
        self::assertDatabaseCount('products', 15);
        self::assertDatabaseCount('customers', 3);
        self::assertDatabaseCount('customer_addresses', 4);
        self::assertDatabaseCount('orders', 4);

        foreach (['AVAILABLE', 'RESERVED', 'CONFIRMED', 'SOLD', 'RETURNED'] as $status) {
            self::assertDatabaseHas('products', ['status' => $status]);
        }

        self::assertDatabaseHas('products', ['code' => 'UAT-WC-008', 'rod_count' => 8, 'hammer_count' => 8]);
        self::assertDatabaseHas('products', ['brand' => 'Đồng Bạch']);
        self::assertDatabaseHas('deliveries', ['status' => 'DELIVERED']);
        self::assertDatabaseHas('fund_entries', ['status' => 'IN_FUND']);
        $sellerBId = (int) User::query()->where('email', 'seller-b.uat@example.test')->valueOrFail('id');
        self::assertDatabaseHas('products', ['code' => 'UAT-WC-002', 'status' => 'SOLD', 'seller_id' => $sellerBId]);
        self::assertDatabaseHas('products', ['code' => 'UAT-BC-003', 'status' => 'CONFIRMED', 'seller_id' => $sellerBId]);
        self::assertDatabaseHas('reservations', ['product_id' => Product::query()->where('code', 'UAT-WC-003')->valueOrFail('id'), 'is_active' => true]);
    }
}
