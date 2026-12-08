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

class OrderSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['role_id' => Role::where('key', $role)->value('id')]);
        ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        return $user;
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withDevice($user->approvedDevices()->firstOrFail());
    }

    private function cash(string $kind, string $account, int $amount, array $extra = [])
    {
        return $this->postJson('/api/cash-book', $extra + ['kind' => $kind, 'account' => $account, 'amount' => $amount, 'memo' => 'Kiểm thử',
            'booked_on' => now('Asia/Ho_Chi_Minh')->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    private function act(Order $order, string $action, array $extra = [])
    {
        return $this->postJson('/api/order-board/'.$order->id, $extra + ['action' => $action, 'request_key' => (string) Str::uuid()]);
    }

    private function order(User $seller, ?int $amount): Order
    {
        $this->login($seller);
        $items = Product::factory()->count(2)->create()->map(fn ($p) => ['product_id' => $p->id])->all();
        $id = $this->postJson('/api/orders', ['customer_name' => 'Tên riêng', 'customer_phone'=>'0901234567','customer_address'=>'15 Lê Lợi', 'items' => $items, 'cod_amount' => $amount])->assertCreated()->json('data.id');

        return Order::findOrFail($id);
    }

    public function test_expense_recipient_balance_and_notifications(): void
    {
        $accountant=$this->member('ACCOUNTANT');
        $other=$this->member('ACCOUNTANT');
        $owner=$this->member('OWNER');
        $seller=$this->member('SELLER');
        $this->login($accountant);
        $this->cash('OPENING','CASH',1000)->assertNoContent();
        $this->cash('EXPENSE','CASH',100,['recipient_id'=>$seller->id])->assertNoContent();
        $this->getJson('/api/cash-book')->assertOk()->assertJsonPath('entries.data.0.balance_after',900)
            ->assertJsonPath('entries.data.0.recipient',$seller->name);
        foreach([$seller,$other,$owner] as $user)$this->assertDatabaseHas('notifications',['user_id'=>$user->id,'type'=>'cash.expense']);
        $this->assertDatabaseMissing('notifications',['user_id'=>$accountant->id,'type'=>'cash.expense']);
    }

    public function test_settle_uses_collection_price_and_deducts_costs_once(): void
    {
        $seller=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $order=$this->order($seller,9999);
        $order->items()->update(['collection_price_snapshot'=>500]);
        $data=['costs'=>[['amount'=>100,'reason'=>'SHIPPING'],['amount'=>50,'reason'=>'OTHER','note'=>'Đóng gói']],'account'=>'CASH'];
        $this->act($order,'settle',$data)->assertForbidden();
        $this->login($accountant);
        $this->cash('OPENING','CASH',0)->assertNoContent();
        $this->act($order,'settle',array_replace($data,['costs'=>[['amount'=>2000,'reason'=>'SHIPPING']]]))->assertUnprocessable();
        $this->act($order,'settle',$data)->assertNoContent();
        self::assertSame('COMPLETE',$order->fresh()->board_stage);
        self::assertSame(850,app(CashJournal::class)->balance('CASH'));
        self::assertSame(1000,app(CashJournal::class)->received($order));
        $this->act($order,'settle',$data)->assertConflict();
        self::assertSame(850,app(CashJournal::class)->balance('CASH'));
    }

    public function test_non_order_income_enters_fund_without_creating_order(): void
    {
        $accountant=$this->member('ACCOUNTANT');
        $this->login($accountant);
        $this->cash('OPENING','CASH',0)->assertNoContent();
        foreach(['DEBT','SERVICE','PARTS','EXTERNAL_SALE','OTHER'] as $source) {
            $this->cash('INCOME','CASH',100,['income_source'=>$source,'payer'=>'Khách A'])->assertNoContent();
        }
        self::assertSame(500,app(CashJournal::class)->balance('CASH'));
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseHas('cash_journal',['kind'=>'INCOME','order_id'=>null,'memo'=>'Thu nợ · Khách A · Kiểm thử']);
    }

    public function test_seller_cannot_read_lots_or_product_lot_fields(): void
    {
        $seller=$this->member('SELLER');
        $product=Product::factory()->create();
        $this->login($seller);
        $this->getJson('/api/lots')->assertForbidden();
        $this->getJson('/api/products/'.$product->id)->assertOk()
            ->assertJsonMissingPath('data.lot_id')->assertJsonMissingPath('data.lot_label');
    }

    public function test_statistics_count_all_sellers_and_exclude_old_orders(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $empty=$this->member('SELLER');
        $order=$this->order($seller,100);
        $cancelled=$this->order($seller,100);
        $this->act($cancelled,'cancel',['memo'=>'Khách hủy'])->assertNoContent();
        $old=$this->order($other,100);
        $old->update(['confirmed_at'=>now()->subDays(29)]);
        $this->login($other);
        $this->getJson('/api/order-board?stage=WAITING')->assertOk()
            ->assertJsonCount(1,'statistics')
            ->assertJsonPath('statistics.0.id',$seller->id)
            ->assertJsonPath('statistics.0.confirmed',2)
            ->assertJsonPath('statistics.0.cancelled',1);
    }

    public function test_other_seller_can_read_order_cover_but_not_upload_or_expired_order_cover(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $order=$this->order($seller,500);
        $product=$order->items()->first()->product;
        $media=\App\Models\Media::create(['entity_type'=>'product','entity_id'=>(string)$product->id,
            'disk'=>'local','collection'=>'product','detail_path'=>'test.jpg','thumbnail_path'=>'thumb.jpg',
            'mime_type'=>'image/jpeg','width'=>10,'height'=>10,'thumbnail_width'=>10,'thumbnail_height'=>10,'original_filename'=>'test.jpg','detail_size_bytes'=>100,'thumbnail_size_bytes'=>50,'sha256'=>str_repeat('a',64)]);
        $product->update(['cover_media_id'=>$media->id]);
        $policy=app(\App\Services\MediaAuthorization::class);
        self::assertTrue($policy->canRead($other,$media));
        self::assertFalse($policy->canAccess($other,'product',(string)$product->id));
        $order->update(['confirmed_at'=>now()->subDays(29)]);
        self::assertFalse($policy->canRead($other,$media));
        self::assertTrue($policy->canRead($seller,$media));
    }

    public function test_overdue_orders_remain_visible_beyond_28_days_only_to_responsible_members(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $order=$this->order($seller,500);
        $order->update(['confirmed_at'=>now()->subDays(35)]);
        $this->login($seller);
        $this->getJson('/api/order-board?overdue=1')->assertOk()->assertJsonPath('overdue_count',1)->assertJsonPath('orders.data.0.id',$order->id);
        $this->login($other);
        $this->getJson('/api/order-board?overdue=1')->assertJsonPath('overdue_count',0)->assertJsonCount(0,'orders.data');
        $this->login($accountant);
        $this->getJson('/api/order-board?overdue=1')->assertJsonPath('overdue_count',1);
        $order->update(['board_stage'=>'COMPLETE']);
        $this->getJson('/api/order-board?overdue=1')->assertJsonPath('overdue_count',0);
    }

    public function test_other_sellers_see_recent_orders_without_prices(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $order=$this->order($seller,500);
        $this->login($other);
        $response=$this->getJson('/api/order-board?stage=WAITING')->assertOk()->assertJsonPath('orders.data.0.id',$order->id);
        self::assertArrayNotHasKey('cod',$response->json('orders.data.0'));
        self::assertArrayNotHasKey('agreed_total',$response->json('orders.data.0'));
        $product=$order->items()->first()->product;
        $this->getJson('/api/products/'.$product->id)->assertNotFound();
        $order->update(['confirmed_at'=>now()->subDays(29)]);
        $this->getJson('/api/order-board?stage=WAITING')->assertJsonCount(0,'orders.data');
    }

    public function test_four_shipping_methods_accept_active_members_as_handlers(): void
    {
        $seller=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $order=$this->order($seller,100);
        $this->login($accountant);
        foreach (['SHIP','PICKUP','BUS','POST'] as $method) {
            $this->act($order,'shipping',['method'=>$method,'driver_id'=>$seller->id,
                'name'=>null,'phone'=>null,'address'=>null,
                'collection'=>$method==='POST'?'POST_COD':'CASH'])->assertNoContent();
            self::assertEquals($seller->id,$order->fresh()->delivery->assigned_to_id);
        }
        $this->act($order,'assign',['driver_id'=>$seller->id])->assertNoContent();
        self::assertSame('TRANSIT',$order->fresh()->board_stage);
    }

    public function test_owner_receiving_a_delivery_directly_leaves_fund_balance_unchanged(): void
    {
        $seller = $this->member('SELLER');
        $owner = $this->member('OWNER');
        $order = $this->order($seller, 500);
        $this->login($owner);
        $this->cash('OPENING','CASH',100)->assertNoContent();
        $this->act($order,'report',['giver_id'=>$seller->id,'receiver_id'=>$owner->id,
            'account'=>'CASH','amount'=>500])->assertNoContent();
        self::assertSame('COMPLETE',$order->fresh()->board_stage);
        self::assertSame(500,app(CashJournal::class)->received($order));
        self::assertSame(100,app(CashJournal::class)->balance('CASH'));
        $this->getJson('/api/order-board?stage=ACTIVE')->assertJsonCount(0,'orders.data');
        $this->cash('OWNER_WITHDRAWAL','CASH',101)->assertUnprocessable();
        $accountant = $this->member('ACCOUNTANT');
        $this->login($accountant);
        $key = ['request_key'=>(string)Str::uuid()];
        $this->cash('OWNER_WITHDRAWAL','CASH',70,$key)->assertNoContent();
        $this->cash('OWNER_WITHDRAWAL','CASH',70,$key)->assertNoContent();
        $batch = DB::table('owner_handovers')->where('request_key',$key['request_key'])->sole();
        self::assertSame(1, DB::table('notifications')->where('user_id',$owner->id)->where('type','handover.created')->where('target_id',$batch->id)->count());
        self::assertSame(100,app(CashJournal::class)->balance('CASH'));
        $this->cash('OWNER_WITHDRAWAL','CASH',31)->assertUnprocessable();
        $url = "/api/handovers/{$batch->id}/receive";
        $this->postJson($url)->assertForbidden();
        $this->login($owner);
        $this->postJson($url)->assertSuccessful();
        $this->postJson($url)->assertConflict();
        self::assertSame(30,app(CashJournal::class)->balance('CASH'));
        $this->cash('OWNER_WITHDRAWAL','CASH',20)->assertNoContent();
        $cancelled = DB::table('owner_handovers')->where('status','PENDING')->sole();
        $this->postJson("/api/cash-handovers/{$cancelled->id}/cancel", ['memo'=>'Chưa giao'])->assertNoContent();
        $this->postJson("/api/handovers/{$cancelled->id}/receive")->assertConflict();
        self::assertSame(30,app(CashJournal::class)->balance('CASH'));
    }

    public function test_deposit_reduces_delivery_cod_and_reversing_reopens_settlement(): void
    {
        $seller=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $order=$this->order($seller,32000000);
        $deposit=['amount'=>5000000,'account'=>'BANK'];
        $this->act($order,'deposit',$deposit)->assertForbidden();
        $this->login($accountant);
        $this->cash('OPENING','BANK',0)->assertNoContent();
        $this->cash('OPENING','CASH',0)->assertNoContent();
        $this->act($order,'deposit',$deposit)->assertUnprocessable();
        $this->act($order,'due',['amount'=>37000000])->assertNoContent();
        $this->act($order,'deposit',$deposit)->assertNoContent();
        self::assertEquals(32000000,$order->fresh()->cod_amount);
        $this->act($order,'deliver')->assertNoContent();
        $this->act($order,'receive',['amount'=>32000000,'account'=>'CASH'])->assertNoContent();
        self::assertSame('COMPLETE',$order->fresh()->board_stage);
        $this->cash('REVERSAL','BANK',0,['reverses_id'=>DB::table('cash_journal')->where('kind','DEPOSIT')->value('id')])->assertNoContent();
        self::assertSame('DELIVERED',$order->fresh()->board_stage);
        self::assertEquals(37000000,$order->fresh()->cod_amount);
        self::assertSame(32000000,app(CashJournal::class)->received($order));
    }

    public function test_accountant_can_record_sale_for_seller_and_only_related_seller_can_cancel(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $product=Product::factory()->create();
        $input=['seller_id'=>$seller->id,'items'=>[['product_id'=>$product->id]]];
        $this->login($other);
        $this->postJson('/api/orders',$input)->assertForbidden();
        $this->login($accountant);
        $id=$this->postJson('/api/orders',$input)->assertCreated()->assertJsonPath('data.seller_id',$seller->id)->json('data.id');
        $order=Order::findOrFail($id);
        $this->login($other);
        $this->act($order,'cancel',['memo'=>'Khách đổi ý'])->assertForbidden();
        $this->login($seller);
        $this->act($order,'cancel',['memo'=>'Khách đổi ý'])->assertNoContent();
        self::assertSame('AVAILABLE',$product->fresh()->status->value);
        self::assertSame('CANCELLED',$order->fresh()->board_stage);
        $this->act($order,'cancel',['memo'=>'Bấm lại'])->assertConflict();
    }

    public function test_inventory_sorting_precedes_pagination_and_uses_lot_date(): void
    {
        $this->login($this->member('OWNER'));
        $old = \App\Models\Lot::factory()->create(['arrived_on'=>'2025-01-01']);
        $new = \App\Models\Lot::factory()->create(['arrived_on'=>'2026-01-01']);
        $first = Product::factory()->create(['lot_id'=>$old->id,'listing_price'=>950,'hammer_count'=>1,'rod_count'=>10]);
        $second = Product::factory()->create(['lot_id'=>$new->id,'listing_price'=>150,'hammer_count'=>4,'rod_count'=>2]);
        foreach (['listing_price'=>$second,'hammer_count'=>$first,'rod_count'=>$second,'arrived_on'=>$first] as $field=>$expected) {
            $this->getJson('/api/products?sort='.$field.'&direction=asc')->assertOk()->assertJsonPath('data.0.id',$expected->id);
            $this->getJson('/api/products?sort='.$field.'&direction=desc')->assertOk()->assertJsonPath('data.1.id',$expected->id);
        }
    }

    public function test_delivery_deposit_split_settlement_and_return(): void
    {
        $seller = $this->member('SELLER');
        $other = $this->member('SELLER');
        $driver = $this->member('DELIVERY');
        $accountant = $this->member('ACCOUNTANT');
        $order = $this->order($seller, 10000);
        $this->login($other);
        $this->getJson('/api/order-board')->assertOk()->assertJsonMissingPath('orders.data.0.name');
        $this->act($order, 'deliver')->assertForbidden();
        $this->getJson('/api/cash-book')->assertForbidden();
        $this->login($accountant);
        $this->cash('OPENING', 'CASH', 50)->assertNoContent();
        $this->cash('OPENING', 'BANK', 100)->assertNoContent();
        $this->act($order, 'receive', ['amount' => 3000, 'account' => 'BANK'])->assertNoContent();
        $this->act($order, 'assign', ['driver_id' => $driver->id])->assertNoContent();
        self::assertSame('TRANSIT',$order->items()->first()->product->location_code);
        $this->login($driver);
        $this->getJson('/api/order-board?stage=TRANSIT')->assertJsonPath('orders.data.0.name', 'Tên riêng');
        $this->act($order, 'deliver')->assertNoContent();
        self::assertSame('Đã bàn giao khách hàng',$order->items()->first()->product->location_note);
        $this->act($order, 'receive', ['amount' => 7000, 'account' => 'CASH'])->assertForbidden();
        $this->act($order, 'report', ['receiver_id'=>$accountant->id,'amount' => 7000, 'account' => 'CASH'])->assertNoContent();
        self::assertSame('DELIVERED', $order->fresh()->board_stage);
        self::assertSame(50, app(CashJournal::class)->balance('CASH'));
        $this->login($accountant);
        $id = DB::table('payment_reports')->value('id');
        $this->act($order, 'receive', ['amount' => 7000, 'account' => 'CASH', 'report_id' => $id])->assertNoContent();
        $this->act($order, 'receive', ['amount' => 7000, 'account' => 'CASH', 'report_id' => $id])->assertConflict();
        self::assertSame('COMPLETE', $order->fresh()->board_stage);
        self::assertSame(7050, app(CashJournal::class)->balance('CASH'));
        $this->act($order, 'return')->assertUnprocessable();
        [$first, $second] = $order->items;
        $return = ['item_id'=>$first->id,'memo'=>'Khách trả một chiếc','checklist'=>'Không có phụ kiện'];
        $this->act($order, 'return', $return)->assertNoContent();
        $this->act($order, 'return', $return)->assertConflict();
        self::assertSame('SOLD',$second->product->fresh()->status->value);
        self::assertSame('RETURNED',$first->product->fresh()->status->value);
        $credit=['item_id'=>$first->id,'amount'=>4000,'memo'=>'Đối chiếu giá đã thỏa thuận'];
        $this->act($order,'credit',$credit)->assertNoContent();
        $this->act($order,'credit',$credit)->assertConflict();
        $refund=['item_id'=>$first->id,'account'=>'CASH','memo'=>'Trả khách'];
        $this->act($order,'refund',$refund+['amount'=>4001])->assertUnprocessable();
        $this->act($order,'refund',$refund+['amount'=>4000])->assertNoContent();
        self::assertSame('COMPLETE',$order->fresh()->board_stage);
        self::assertSame(6000,app(CashJournal::class)->received($order));
        $this->cash('REVERSAL','CASH',0,['reverses_id'=>DB::table('cash_journal')->where('kind','REFUND')->value('id')])->assertNoContent();
        self::assertSame('DELIVERED',$order->fresh()->board_stage);
        self::assertDatabaseCount('return_events', 1);
    }

    public function test_shipping_allows_optional_contact_and_scopes_notes_and_pickup(): void
    {
        $seller=$this->member('SELLER');
        $other=$this->member('SELLER');
        $order=$this->order($seller,100);
        $order->update(['customer_phone_snapshot'=>null,'customer_address_snapshot'=>null]);
        $edit=['method'=>'PICKUP'];
        $this->login($other);
        $this->act($order,'shipping',$edit)->assertForbidden();
        $this->login($seller);
        $this->act($order,'shipping',$edit)->assertNoContent();
        $item=$order->items->first();
        $this->act($order,'note',['item_id'=>$item->id,'memo'=>'Giữ chìa riêng'])->assertNoContent();
        $this->assertDatabaseHas('product_comments',['product_id'=>$item->product_id,'body'=>'Đơn #'.$order->id.' · Giữ chìa riêng']);
        $this->act($order,'deliver')->assertNoContent();
        $this->act($order,'shipping',$edit)->assertConflict();
    }

    public function test_order_events_notify_only_the_people_involved_and_link_to_current_order(): void
    {
        $owner=$this->member('OWNER');
        $seller=$this->member('SELLER');
        $accountant=$this->member('ACCOUNTANT');
        $driver=$this->member('DELIVERY');
        $other=$this->member('SELLER');
        $order=$this->order($seller,100);
        $this->login($accountant);
        $this->cash('OPENING','CASH',0)->assertNoContent();
        $this->act($order,'assign',['driver_id'=>$driver->id])->assertNoContent();
        $this->login($driver);
        $this->act($order,'deliver')->assertNoContent();
        $this->act($order,'report',['receiver_id'=>$accountant->id,'amount'=>100,'account'=>'CASH'])->assertNoContent();
        $this->login($accountant);
        $report=DB::table('payment_reports')->value('id');
        $this->act($order,'receive',['account'=>'CASH','amount'=>100,'report_id'=>$report])->assertNoContent();
        $events=\App\Models\Notification::where('type','settlement.receive')->get();
        self::assertEqualsCanonicalizing([$seller->id,$driver->id],$events->pluck('user_id')->all());
        self::assertStringContainsString($accountant->name,$events->first()->title);
        self::assertStringContainsString($order->items->first()->product_code_snapshot,$events->first()->body);
        self::assertStringContainsString('hoàn tất',$events->first()->body);
        self::assertSame('order',$events->first()->target_type);
        foreach ($order->items as $item) self::assertSame(1,$item->product->comments()->where('user_id',$accountant->id)->where('body','like','%nhận tiền%')->count());
        $this->getJson('/api/order-board?order_id='.$order->id)->assertJsonPath('orders.data.0.stage','COMPLETE')
            ->assertJsonPath('orders.data.0.activity.0.name',$accountant->name)->assertJsonPath('orders.data.0.activity.0.amount',100);
        $this->login($other);
        $this->getJson('/api/order-board?order_id='.$order->id)->assertJsonMissingPath('orders.data.0.activity');
        self::assertSame(['order.confirmed'], \App\Models\Notification::where('user_id',$other->id)->where('target_type','order')->pluck('type')->all());
    }

    public function test_proxy_handoff_requires_named_receiver_and_keeps_shortfall_open(): void
    {
        $seller = $this->member('SELLER');
        $accountant = $this->member('ACCOUNTANT');
        $owner = $this->member('OWNER');
        $order = $this->order($seller,500);
        $this->login($owner);
        $this->cash('OPENING','CASH',0)->assertNoContent();
        $this->act($order,'report',['giver_id'=>$seller->id,'receiver_id'=>$accountant->id,'amount'=>500,'account'=>'CASH'])->assertNoContent();
        $report = DB::table('payment_reports')->first();
        self::assertEquals($owner->id,$report->actor_id);
        $receipt = ['report_id'=>$report->id,'amount'=>480,'account'=>'CASH'];
        $this->act($order,'receive',$receipt)->assertForbidden();
        $this->login($accountant);
        $this->act($order,'receive',$receipt)->assertUnprocessable();
        $this->act($order,'receive',$receipt+['memo'=>'Thiếu 20'])->assertNoContent();
        $this->act($order,'receive',$receipt)->assertConflict();
        self::assertSame(480,app(CashJournal::class)->received($order));
        $this->assertDatabaseHas('payment_reports',['parent_report_id'=>$report->id,'amount'=>20,'status'=>'PENDING','receiver_id'=>$accountant->id]);
        $this->getJson('/api/order-board?order_id='.$order->id)->assertOk()->assertJsonPath('orders.data.0.reports.0.actual',480);
    }

    public function test_cash_transfer_expense_duplicate_and_reversal(): void
    {
        $this->login($this->member('OWNER'));
        $this->cash('EXPENSE', 'CASH', 5)->assertUnprocessable();
        $this->cash('OPENING', 'CASH', 100)->assertNoContent();
        $this->cash('OPENING', 'BANK', 0)->assertNoContent();
        $key = (string) Str::uuid();
        $this->cash('TRANSFER', 'CASH', 40, ['request_key' => $key])->assertNoContent();
        $this->cash('TRANSFER', 'CASH', 40, ['request_key' => $key])->assertConflict();
        $this->cash('EXPENSE', 'BANK', 15)->assertNoContent();
        self::assertSame(25, app(CashJournal::class)->balance('BANK'));
        $id = DB::table('cash_journal')->where('kind', 'EXPENSE')->value('id');
        $this->cash('REVERSAL', 'BANK', 0, ['reverses_id' => $id])->assertNoContent();
        self::assertSame(40, app(CashJournal::class)->balance('BANK'));
        self::assertSame(60, app(CashJournal::class)->balance('CASH'));
        $this->cash('REVERSAL', 'BANK', 0, ['reverses_id' => $id])->assertConflict();
    }

    public function test_unknown_cod_and_individual_permissions(): void
    {
        $seller = $this->member('SELLER');
        $order = $this->order($seller, null);
        $this->act($order, 'deliver')->assertNoContent();
        $this->postJson('/api/orders/'.$order->id.'/sold')->assertUnprocessable();
        $accountant = $this->member('ACCOUNTANT');
        $owner = $this->member('OWNER');
        $this->login($owner);
        $this->patchJson('/api/users/'.$accountant->id.'/workflow-access', ['denied' => ['finance.manage']])->assertOk();
        $this->login($accountant);
        $this->act($order, 'due', ['amount' => 0])->assertForbidden();
        $this->getJson('/api/cash-book')->assertForbidden();
        $this->login($owner);
        $this->act($order,'due',['amount' => 0])->assertNoContent();
        self::assertSame('COMPLETE',$order->fresh()->board_stage);
        self::assertDatabaseCount('cash_journal',0);
    }
}
