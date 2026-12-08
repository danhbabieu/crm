<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CashJournal
{
    public static function manager(User $user): bool
    {
        return $user->hasPermission('finance.manage') && in_array($user->role?->key, ['ACCOUNTANT', 'OWNER'], true);
    }

    public function received(Order $order): int
    {
        return (int) DB::table('cash_journal')->where('order_id', $order->id)->sum('amount');
    }

    public function deposits(Order $order): int
    {
        return (int) DB::table('cash_journal as j')->where('j.order_id', $order->id)->where('j.kind', 'DEPOSIT')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cash_journal as r')->whereColumn('r.reverses_id', 'j.id'))
            ->sum('j.amount');
    }

    public function updateCod(Order $order): void
    {
        if ($order->agreed_total === null) return;
        $order->cod_amount = max(0,ItemReturns::netDue($order) - $this->deposits($order));
        $order->save();
        $order->delivery()->update(['cod_amount'=>$order->cod_amount]);
    }

    public function balance(string $account): int
    {
        return (int) DB::table('cash_journal')->where('account', $account)->sum('amount')
            - (int) DB::table('cash_journal')->where('other_account', $account)->sum('amount');
    }

    // Caller owns the database transaction and, for order entries, the order lock.
    public function post(User $actor, array $input, ?Order $order = null, ?int $reportId = null): void
    {
        abort_unless(self::manager($actor), 403);
        $accounts = DB::table('cash_accounts')->orderBy('code')->lockForUpdate()->get()->keyBy('code');
        abort_if(DB::table('cash_journal')->where('request_key', $input['request_key'])->lockForUpdate()->first(), 409, 'Phiếu đã ghi. Tải lại sổ.');
        $account = $input['account'];
        $kind = $input['kind'];
        $amount = (int) $input['amount'];
        $other = null;
        $reverse = null;
        if ($kind === 'REVERSAL') {
            $entry = DB::table('cash_journal')->where('id', $input['reverses_id'])->first();
            abort_unless($entry && $entry->order_id == $order?->id && $entry->kind !== 'OPENING' && $entry->kind !== 'REVERSAL', 422);
            abort_if(DB::table('cash_journal')->where('reverses_id', $entry->id)->exists(), 409, 'Phiếu đã được điều chỉnh.');
            abort_if(in_array($entry->kind,['OWNER_PAYMENT','MAINT_PAYOUT'],true) || DB::table('owner_handover_receipts')->where('active_journal_id',$entry->id)->exists(),409,'Phiếu đã gắn với bàn giao hoặc chi phí.');
            $account = $entry->account;
            $other = $entry->other_account;
            $amount = -(int) $entry->amount;
            $reverse = $entry->id;
        }
        if ($kind === 'OPENING') {
            abort_if($accounts[$account]->opened_at !== null, 409, 'Quỹ đã có số dư đầu kỳ.');
            DB::table('cash_accounts')->where('code', $account)->update(['opened_at' => now()]);
        } else {
            abort_unless($accounts[$account]->opened_at !== null, 422, 'Cần nhập số dư đầu kỳ của quỹ.');
        }
        if ($kind === 'TRANSFER') {
            $other = $account === 'CASH' ? 'BANK' : 'CASH';
            abort_unless($accounts[$other]->opened_at !== null, 422, 'Quỹ đích chưa mở.');
        }
        if (in_array($kind, ['EXPENSE', 'TRANSFER', 'REFUND','OWNER_PAYMENT','MAINT_PAYOUT'], true)) {
            $amount = -$amount;
        }
        $memo = $input['memo'];
        DB::table('cash_journal')->insert([
            'actor_id' => $actor->id, 'order_id' => $order?->id, 'report_id' => $reportId, 'kind' => $kind,
            'account' => $account, 'other_account' => $other, 'amount' => $amount, 'memo' => $memo, 'reverses_id' => $reverse,
            'request_key' => $input['request_key'], 'booked_on' => $input['booked_on'] ?? now('Asia/Ho_Chi_Minh')->toDateString(), 'created_at' => now(),
        ]);
    }

    public function reconcile(Order $order): void
    {
        if (! in_array($order->board_stage, ['DELIVERED', 'COMPLETE'], true)) {
            return;
        }
        $received = $this->received($order);
        $total = ItemReturns::netDue($order);
        $complete = $total !== null && $received === (int)$total
            && !ItemReturns::hasPendingRefund($order) && ($received > 0 || $order->zero_due_verified_at !== null)
            && ! DB::table('payment_reports')->where('order_id', $order->id)->where('status', 'PENDING')->exists();
        $order->update(['board_stage' => $complete ? 'COMPLETE' : 'DELIVERED',
            'status' => $complete ? 'IN_FUND' : 'SOLD']);
    }
}
