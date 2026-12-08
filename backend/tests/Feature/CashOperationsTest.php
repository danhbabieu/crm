<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\CashJournal;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function login(string $role): User
    {
        $user = User::factory()->create(['role_id' => Role::where('key', $role)->value('id')]);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
        $this->actingAs($user)->withDevice($device);
        return $user;
    }

    private function postEntry(string $kind, string $account, int $amount, string $date): void
    {
        $this->postJson('/api/cash-book', [
            'kind' => $kind, 'account' => $account, 'amount' => $amount, 'booked_on' => $date,
            'request_key' => (string) Str::uuid(), 'memo' => 'Test',
        ])->assertNoContent();
    }

    public function test_owner_confirms_known_internal_price_once_against_source_receipt(): void
    {
        $this->login('SELLER');
        $product = Product::factory()->create(['collection_price' => null]);
        $id = $this->postJson('/api/orders', ['items' => [['product_id' => $product->id]], 'cod_amount' => 1000])->assertCreated()->json('data.id');
        $this->login('ACCOUNTANT');
        $this->postEntry('OPENING', 'CASH', 0, today()->toDateString());
        Order::findOrFail($id)->update(['customer_name_snapshot'=>'Khách thử','customer_phone_snapshot'=>'0901234567','customer_address_snapshot'=>['address_line'=>'Địa chỉ thử']]);
        foreach (['deliver', 'receive'] as $action) {
            $this->postJson("/api/order-board/$id", ['action' => $action, 'amount' => 1000, 'account' => 'CASH', 'request_key' => (string) Str::uuid()])->assertNoContent();
        }
        $payload = ['order_ids' => [$id], 'account' => 'CASH'];
        $this->postJson('/api/cash-handovers', $payload)->assertUnprocessable();
        DB::table('order_items')->where('order_id', $id)->update(['collection_price_snapshot'=>750]);
        $batch = $this->postJson('/api/cash-handovers', $payload)->assertCreated()->json('id');
        $this->postJson('/api/cash-handovers', $payload)->assertConflict();
        $this->postJson("/api/handovers/$batch/receive")->assertForbidden();
        $this->login('OWNER');
        $this->postJson("/api/handovers/$batch/receive")->assertOk();
        $this->postJson("/api/handovers/$batch/receive")->assertConflict();
        self::assertSame(250, app(CashJournal::class)->balance('CASH'));
        self::assertSame(1000, app(CashJournal::class)->received(Order::findOrFail($id)));
        self::assertDatabaseCount('owner_handover_receipts', 1);
    }

    public function test_count_uses_book_date_and_both_transfer_legs_and_retains_actual(): void
    {
        $this->login('ACCOUNTANT');
        $day = today()->subDays(2)->toDateString();
        $this->postEntry('OPENING', 'CASH', 100, $day);
        $this->postEntry('OPENING', 'BANK', 0, $day);
        $this->postEntry('TRANSFER', 'CASH', 40, $day);
        $this->postEntry('INCOME', 'BANK', 15, today()->toDateString());
        $input = ['account'=>'BANK','booked_on'=>$day,'actual'=>38,'memo'=>'Sao kê thiếu 2','request_key'=>(string)Str::uuid()];
        $this->postJson('/api/cash-counts', $input)->assertCreated();
        $this->postJson('/api/cash-counts', $input)->assertConflict();
        $this->getJson('/api/cash-book?day='.$day)->assertOk()->assertJsonFragment(['account'=>'BANK','expected'=>40,'actual'=>38,'difference'=>-2]);
        self::assertSame(55, app(CashJournal::class)->balance('BANK'));
        $this->login('SELLER');
        $this->postJson('/api/cash-counts', $input)->assertForbidden();
    }

    public function test_custody_uses_actual_giver_and_scopes_personal_view(): void
    {
        $seller = $this->login('SELLER');
        $other = $this->login('SELLER');
        $id = $this->postJson('/api/orders', ['items'=>[['product_id'=>Product::factory()->create()->id]], 'cod_amount'=>1000])->assertCreated()->json('data.id');
        $manager = $this->login('ACCOUNTANT');
        foreach ([$seller, $other] as $giver) {
            DB::table('payment_reports')->insert(['order_id'=>$id,'actor_id'=>$manager->id,'giver_id'=>$giver->id,'receiver_id'=>$manager->id,
                'account'=>'CASH','amount'=>25,'status'=>'PENDING','request_key'=>(string) Str::uuid()]);
        }
        $this->getJson('/api/cash-custody')->assertOk()->assertJsonCount(2,'data');
        $this->actingAs($seller)->withDevice($seller->approvedDevices()->firstOrFail());
        $this->getJson('/api/cash-custody')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.user_id',$seller->id)->assertJsonPath('data.0.amount',25);
    }
}
