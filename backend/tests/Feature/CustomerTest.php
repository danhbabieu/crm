<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_phone_is_normalized_and_duplicate_customer_is_reused(): void
    {
        $seller = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($seller);

        $first = $this->actingAs($seller)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/customers', [
                'name' => 'Nguyễn Văn A',
                'phone' => '090 123 4567',
            ])
            ->assertCreated()
            ->assertJsonPath('data.normalized_phone', '0901234567')
            ->json('data.id');

        $second = $this->actingAs($seller)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/customers', [
                'name' => 'Nguyễn Văn A đổi tên',
                'phone' => '+84 90 123 4567',
            ])
            ->assertOk()
            ->json('data.id');

        self::assertSame($first, $second);
        self::assertDatabaseCount('customers', 1);
    }

    public function test_customer_can_have_multiple_addresses_and_can_be_found_by_phone(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($accountant);
        $customer = $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson('/api/customers', [
                'name' => 'Trần Thị B',
                'phone' => '0912345678',
            ])
            ->assertCreated()
            ->json('data');

        foreach (['Hà Nội', 'Hải Phòng'] as $province) {
            $this->actingAs($accountant)
                ->withHeader('X-Device-Id', (string) $device->id)
                ->postJson("/api/customers/{$customer['id']}/addresses", [
                    'label' => $province,
                    'recipient_name' => $customer['name'],
                    'phone' => '0912345678',
                    'address_line' => 'Số 1 đường mẫu',
                    'province' => $province,
                ])
                ->assertCreated();
        }

        $this->actingAs($accountant)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->getJson('/api/customers?phone=+84%2091%20234%205678')
            ->assertOk()
            ->assertJsonPath('data.0.normalized_phone', '0912345678')
            ->assertJsonPath('data.0.addresses.0.province', 'Hà Nội')
            ->assertJsonCount(2, 'data.0.addresses');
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
