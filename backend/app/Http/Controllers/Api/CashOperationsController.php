<?php
namespace App\Http\Controllers\Api;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Services\CashJournal;
use App\Services\AuditLogger;
use App\Services\NotificationRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class CashOperationsController
{
    public function custody(Request $request) {
        $actor=$request->user();
        abort_unless($actor->hasPermission('delivery.view') || CashJournal::manager($actor),403);
        $rows=DB::table('payment_reports as r')->join('users as u','u.id','=',DB::raw('COALESCE(r.giver_id,r.actor_id)'))
            ->where('r.status','PENDING')->when(!CashJournal::manager($actor),fn($q)=>$q->where('u.id',$actor->id))
            ->groupBy('u.id','u.name')->selectRaw('u.id as user_id,u.name,sum(r.amount) as amount')->get()
            ->map(fn($r)=>['user_id'=>$r->user_id,'name'=>$r->name,'amount'=>(int)$r->amount]);
        return response()->json(['data'=>$rows]);
    }
    public function handover(Request $request,CashJournal $journal) {
        $actor=$request->user();
        abort_unless(CashJournal::manager($actor),403);
        $data=$request->validate(['order_ids'=>'required|array|min:1|max:100','order_ids.*'=>'integer|distinct','account'=>'required|in:CASH,BANK']);
        return DB::transaction(function()use($data,$actor,$journal){
            $orders=Order::whereKey($data['order_ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($orders->count()===count($data['order_ids']),422);
            $amount=0;$receipts=[];
            foreach($orders as $order){
                abort_unless($order->board_stage==='COMPLETE',422,'Đơn chưa hoàn tất.');
                $ids=DB::table('cash_journal')->where('order_id',$order->id)->whereIn('kind',['RECEIPT','DEPOSIT'])->pluck('id');
                abort_if(DB::table('owner_handover_receipts')->whereIn('active_journal_id',$ids)->exists(),409,'Đơn đã lập bàn giao.');
                $items=$order->items()->whereNotIn('product_id',DB::table('return_events')->where('order_id',$order->id)->select('product_id'))->get();
                abort_if($items->isEmpty() || $items->contains(fn($i)=>$i->collection_price_snapshot===null),422,'Thiếu giá thu lúc chốt.');
                $subtotal=$items->sum('collection_price_snapshot');
                abort_if($ids->isEmpty()||$subtotal>$journal->received($order),422,'Kiểm tra tiền thực nhận và giá thu.');
                $amount+=$subtotal;
                array_push($receipts,...$ids->all());
            }
            abort_unless($amount>0,422);
            $batch=new OwnerHandover(['created_by_id'=>$actor->id,'status'=>'PENDING','total_amount'=>$amount]);
            $batch->account=$data['account'];$batch->save();
            foreach($receipts as $id) DB::table('owner_handover_receipts')->insert(['owner_handover_id'=>$batch->id,'journal_id'=>$id,'active_journal_id'=>$id]);
            app(AuditLogger::class)->record($actor,'handover.created','owner_handover',$batch->id,$data);
            app(NotificationRouter::class)->handoverCreated($batch->load('createdBy'),$actor);
            return response()->json(['id'=>$batch->id],201);
        },3);
    }
    public function cancelHandover(Request $request,OwnerHandover $handover){
        $actor=$request->user();
        abort_unless(CashJournal::manager($actor),403);
        $data=$request->validate(['memo'=>'required|string|max:240']);
        DB::transaction(function()use($actor,$handover,$data){
            $batch=OwnerHandover::lockForUpdate()->findOrFail($handover->id);
            abort_unless($batch->account && $batch->status==='PENDING',409);
            $batch->update(['status'=>'CANCELLED']);
            DB::table('owner_handover_receipts')->where('owner_handover_id',$batch->id)->update(['active_journal_id'=>null]);
            app(AuditLogger::class)->record($actor,'handover.cancelled','owner_handover',$batch->id,$data);
        });
        return response()->noContent();
    }
    public function count(Request $request,CashJournal $journal){
        $actor=$request->user();abort_unless(CashJournal::manager($actor),403);
        $d=$request->validate(['account'=>'required|in:CASH,BANK','actual'=>'required|integer|min:0|max:9999999999999','booked_on'=>'required|date_format:Y-m-d|before_or_equal:today','memo'=>'nullable|string|max:240','request_key'=>'required|uuid']);
        return DB::transaction(function()use($d,$actor){
            $account=DB::table('cash_accounts')->where('code',$d['account'])->lockForUpdate()->first();
            abort_unless($account?->opened_at,422,'Cần mở quỹ.');
            abort_if(DB::table('cash_counts')->where('request_key',$d['request_key'])->exists(),409);
            $entries=DB::table('cash_journal')->where('booked_on','<=',$d['booked_on']);
            $expected=(clone $entries)->where('account',$d['account'])->sum('amount')-(clone $entries)->where('other_account',$d['account'])->sum('amount');
            $delta=$d['actual']-$expected;
            abort_if($delta && empty(trim($d['memo']??'')),422,'Ghi lý do chênh lệch.');
            $id=DB::table('cash_counts')->insertGetId($d+['actor_id'=>$actor->id,'expected'=>$expected,'difference'=>$delta,'created_at'=>now(),'updated_at'=>now()]);
            return response()->json(['id'=>$id],201);
        });
    }
}
