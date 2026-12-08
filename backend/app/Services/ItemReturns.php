<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ReturnEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ItemReturns
{
    public static function events(Order $order)
    {
        return ReturnEvent::where('order_id', $order->id);
    }

    public static function netDue(Order $order): ?int
    {
        $gross = $order->agreed_total ?? $order->cod_amount;
        return $gross === null ? null : (int)$gross - (int)self::events($order)->sum('credit_amount');
    }

    public static function outstanding(ReturnEvent $event): int
    {
        $posted = DB::table('cash_journal as j')->where('j.return_event_id', $event->id)
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('cash_journal as r')->whereColumn('r.reverses_id','j.id'))
            ->sum('j.amount');
        return (int)$event->refund_due + (int)$posted;
    }

    public static function hasPendingRefund(Order $order): bool
    {
        return self::events($order)->whereNotNull('handler_id')->get()->contains(
            fn(ReturnEvent $event) => $event->credit_amount === null || self::outstanding($event) > 0);
    }

    public static function credit(Order $order, array $data, CashJournal $journal): string
    {
        $item = $order->items()->findOrFail($data['item_id']);
        $event = self::events($order)->where('product_id',$item->product_id)->whereNotNull('handler_id')->firstOrFail();
        abort_if($event->credit_amount !== null,409,'Đã đối soát chiếc này.');
        $due = self::netDue($order);
        $credit = (int)$data['amount'];
        abort_unless($due !== null && $credit <= $due && ($item->sale_price === null || $credit <= $item->sale_price),422,'Cần xác định giá trị đơn và phần giảm của chiếc này.');
        abort_if(DB::table('payment_reports')->where('order_id',$order->id)->where('status','PENDING')->exists(),409,'Xử lý báo nộp trước khi chốt khoản hoàn.');
        $reserved = self::events($order)->get()->sum(fn($e)=>self::outstanding($e));
        $event->credit_amount = $credit;
        $event->refund_due = min($credit,max(0,$journal->received($order)-($due-$credit)-$reserved));
        $event->save();
        if ($order->agreed_total === null) {
            $order->agreed_total = $order->cod_amount;
            $order->save();
        }
        $journal->updateCod($order);
        return "Đã giảm {$credit} đồng cho {$item->product_code_snapshot}, cần hoàn {$event->refund_due} đồng. ".$data['memo'];
    }

    public static function refund(Order $order, User $actor, array $data, CashJournal $journal): string
    {
        $amount = (int)$data['amount'];
        abort_unless($amount > 0 && $amount <= $journal->received($order),422,'Kiểm tra tiền đã nhận.');
        if (isset($data['item_id'])) {
            $item = $order->items()->findOrFail($data['item_id']);
            $event = self::events($order)->where('product_id',$item->product_id)->whereNotNull('handler_id')->firstOrFail();
            abort_unless($event->credit_amount !== null && $amount <= self::outstanding($event),422,'Số hoàn vượt phần còn lại của chiếc này.');
        } else {
            abort_unless(in_array($order->board_stage,['RETURNED','CANCELLED'],true) && !self::events($order)->whereNotNull('handler_id')->exists(),422,'Chọn mã hàng cần hoàn tiền.');
        }
        $journal->post($actor,$data+['kind'=>'REFUND'],$order);
        if (isset($event)) {
            DB::table('cash_journal')->where('request_key',$data['request_key'])->update(['return_event_id'=>$event->id]);
        }
        return 'Đã ghi phiếu hoàn tiền.'.(isset($item) ? ' Mã '.$item->product_code_snapshot.'.' : '');
    }
}
