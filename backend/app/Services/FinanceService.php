<?php

namespace App\Services;

use App\Enums\FundStatus;
use App\Enums\OrderStatus;
use App\Enums\PermissionKey;
use App\Models\FundEntry;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Models\OwnerHandoverItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class FinanceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationRouter $notifications,
    ) {}

    /** @return array{orders: array<int, array<string, mixed>>, total: int, by_seller: array<int, array<string, mixed>>} */
    public function pending(User $actor): array
    {
        $query = Order::query()->with(['items', 'seller'])->whereNull('board_stage')->where('status', OrderStatus::Sold)->whereDoesntHave('fundEntry');
        if (! CashJournal::manager($actor)) {
            $query->where('seller_id', $actor->id);
        }
        $orders = $query->latest()->get();
        $rows = $orders->map(fn (Order $order): array => ['id' => $order->id, 'seller_id' => $order->seller_id, 'total' => $this->orderTotal($order), 'item_count' => $order->items->count()])->values()->all();
        $groups = $orders->groupBy('seller_id')->map(fn ($group): array => ['seller_id' => $group->first()->seller_id, 'seller_name' => $group->first()->seller->name, 'total' => $group->sum(fn (Order $order): int => $this->orderTotal($order)), 'order_count' => $group->count()])->values()->all();

        return ['orders' => $rows, 'total' => array_sum(array_column($rows, 'total')), 'by_seller' => $groups];
    }

    public function fund(Order $order, User $actor): FundEntry
    {
        abort_unless($actor->hasPermission(PermissionKey::FinanceManage->value), 403);
        return DB::transaction(function () use ($order, $actor): FundEntry {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_if($order->board_stage !== null, 422, 'Hãy xử lý đơn trong tab Đơn.');
            abort_if($order->status !== OrderStatus::Sold || $order->fundEntry()->exists(), 422, 'Đơn không đủ điều kiện nhập quỹ.');
            $order->load('items');
            abort_if($order->items->contains(fn($item)=>$item->collection_price_snapshot === null),422,'Thiếu giá thu lúc chốt. Đưa đơn sang đối soát trước khi ghi quỹ.');
            $amount = $this->orderTotal($order);
            $receipt = $order->moneyReceipts()->create(['source_user_id' => $order->seller_id, 'received_by_id' => $actor->id, 'amount' => $amount, 'received_at' => now()]);
            $entry = $order->fundEntry()->create(['received_by_id' => $actor->id, 'amount' => $amount, 'status' => FundStatus::InFund, 'entered_at' => now()]);
            $order->update(['status' => OrderStatus::InFund]);
            $this->audit->record($actor, 'order.funded', 'order', $order->id, ['amount' => $amount, 'receipt_id' => $receipt->id]);
            $this->notifications->orderFunded($order->fresh(['seller']), $actor);

            return $entry->fresh(['order']);
        });
    }

    /** @param array<int, int> $orderIds */
    public function createHandover(User $actor, array $orderIds): OwnerHandover
    {
        abort_unless($actor->hasPermission(PermissionKey::FinanceManage->value), 403);

        return DB::transaction(function () use ($actor, $orderIds): OwnerHandover {
            $entries = FundEntry::query()->with('order.items')->whereIn('order_id', $orderIds)->where('status', FundStatus::InFund)->whereDoesntHave('handoverItem')->lockForUpdate()->get();
            abort_if($entries->count() !== count(array_unique($orderIds)), 422, 'Có đơn chưa đủ điều kiện bàn giao.');
            abort_if($entries->contains(fn($entry)=>$entry->order->items->contains(fn($item)=>$item->collection_price_snapshot === null)),422,'Có đơn thiếu giá thu lúc chốt.');
            $total = $entries->sum(fn (FundEntry $entry): int => $entry->order->items->sum(fn ($item): int => (int) $item->collection_price_snapshot));
            $handover = OwnerHandover::create(['created_by_id' => $actor->id, 'status' => 'PENDING', 'total_amount' => $total]);
            $entries->each(fn (FundEntry $entry) => OwnerHandoverItem::create(['owner_handover_id' => $handover->id, 'fund_entry_id' => $entry->id]));
            $this->audit->record($actor, 'owner_handover.created', 'owner_handover', $handover->id, ['total_amount' => $total]);
            $this->notifications->handoverCreated($handover->fresh(['createdBy']), $actor);

            return $handover->fresh(['items.fundEntry.order']);
        });
    }

    public function receiveHandover(OwnerHandover $handover, User $actor): OwnerHandover
    {
        abort_unless($actor->isOwner() && $actor->hasPermission(PermissionKey::FinanceApprove->value), 403);
        abort_if($handover->status !== 'PENDING', $handover->account ? 409 : 422, 'Phiếu bàn giao đã được xử lý.');

        return DB::transaction(function () use ($handover, $actor): OwnerHandover {
            $handover=OwnerHandover::lockForUpdate()->findOrFail($handover->id);
            abort_unless($handover->status==='PENDING',409);
            if ($handover->account) {
                if ($handover->request_key === null) {
                    $ids=DB::table('owner_handover_receipts as h')->join('cash_journal as j','j.id','=','h.journal_id')
                        ->where('h.owner_handover_id',$handover->id)->distinct()->pluck('j.order_id');
                    $orders=Order::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                    $net=0;
                    foreach ($orders as $order) {
                        abort_unless($order->board_stage==='COMPLETE',409,'Đơn đang đối soát lại.');
                        $net+=$order->items()->whereNotIn('product_id',DB::table('return_events')->where('order_id',$order->id)->select('product_id'))->sum('collection_price_snapshot');
                    }
                    abort_unless((int)$net===(int)$handover->total_amount,409,'Giá trị đơn đã thay đổi. Cần lập lại đợt bàn giao.');
                }
                $journal=app(CashJournal::class);
                DB::table('cash_accounts')->orderBy('code')->lockForUpdate()->get();
                abort_if($journal->balance($handover->account)<$handover->total_amount,422,'Quỹ chưa đủ số dư.');
                $journal->post($actor,['kind'=>'OWNER_PAYMENT','account'=>$handover->account,'amount'=>(int)$handover->total_amount,'memo'=>'Bàn giao Người làm thuê #'.$handover->id,'request_key'=>(string)\Illuminate\Support\Str::uuid()]);
            }
            $handover->update(['status' => 'OWNER_RECEIVED', 'received_by_id' => $actor->id, 'received_at' => now()]);
            $handover->items->each(fn (OwnerHandoverItem $item) => $item->fundEntry->order()->update(['status' => OrderStatus::OwnerReceived]));
            $this->audit->record($actor, 'owner_handover.received', 'owner_handover', $handover->id);
            $this->notifications->handoverReceived($handover->fresh(['createdBy']));

            return $handover->fresh(['items.fundEntry.order']);
        });
    }

    private function orderTotal(Order $order): int
    {
        return (int) $order->items->sum(fn ($item): int => (int) $item->collection_price_snapshot);
    }
}
