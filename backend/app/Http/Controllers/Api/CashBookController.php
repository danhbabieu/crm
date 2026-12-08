<?php

namespace App\Http\Controllers\Api;

use App\Models\Order;
use App\Models\OwnerHandover;
use App\Services\CashJournal;
use App\Services\NotificationRouter;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashBookController
{
    public function index(Request $request, CashJournal $journal)
    {
        abort_unless(CashJournal::manager($request->user()), 403);
        $accounts = DB::table('cash_accounts')->get()->map(function ($account) use ($journal) {
            $account->balance = $journal->balance($account->code);

            return $account;
        });
        $entries = DB::table('cash_journal as j')->join('users as u', 'u.id', '=', 'j.actor_id')
            ->leftJoin('cash_journal as reversal', 'reversal.reverses_id', '=', 'j.id')
            ->select('j.*', 'u.name as author', 'reversal.id as reversed_by')
            ->when(in_array($request->query('account'), ['CASH', 'BANK'], true), fn ($q) => $q->where(fn ($q) => $q->where('j.account', $request->query('account'))->orWhere('j.other_account', $request->query('account'))))
            ->orderByDesc('j.booked_on')->orderByDesc('j.id')->simplePaginate(40);

        $entries->through(function($entry) {
            $entry->balance_after=(int)DB::table('cash_journal')->where('id','<=',$entry->id)->where('account',$entry->account)->sum('amount')
                -(int)DB::table('cash_journal')->where('id','<=',$entry->id)->where('other_account',$entry->account)->sum('amount');
            $audit=\App\Models\AuditLog::where('entity_type','cash_journal')->where('entity_id',(string)$entry->id)->where('action','cash.entry.created')->first();
            $entry->recipient=$audit?->metadata['recipient_name']??null;
            return $entry;
        });
        $people=\App\Models\User::where('is_active',true)->whereNotNull('role_id')->orderBy('name')->get(['id','name']);
        $counts=DB::table('cash_counts')->when($request->filled('day'),fn($q)=>$q->where('booked_on',$request->query('day')))->orderByDesc('id')->limit(40)->get();
        $batches=DB::table('owner_handovers')->whereNotNull('account')->where('status','PENDING')->orderByDesc('id')->get();
        return response()->json(compact('accounts', 'entries','counts','batches','people'));
    }

    public function store(Request $request, CashJournal $journal)
    {
        $actor = $request->user();
        abort_unless(CashJournal::manager($actor), 403);
        $data = $request->validate(['kind' => 'required|in:OPENING,INCOME,EXPENSE,TRANSFER,REVERSAL,OWNER_WITHDRAWAL',
            'account' => 'required|in:CASH,BANK', 'amount' => 'required|integer|min:0|max:9999999999999',
            'memo' => 'required|string|max:240', 'request_key' => 'required|uuid', 'booked_on' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Ho_Chi_Minh')->toDateString(),
            'income_source'=>'sometimes|required_if:kind,INCOME|in:DEBT,SERVICE,PARTS,EXTERNAL_SALE,OTHER',
            'payer'=>'nullable|string|max:100',
            'recipient_id'=>'required_if:kind,EXPENSE|nullable|integer|exists:users,id',
            'reverses_id' => 'required_if:kind,REVERSAL|integer|exists:cash_journal,id']);
        abort_if(! in_array($data['kind'], ['OPENING', 'REVERSAL'], true) && ! $data['amount'], 422);
        if ($data['kind'] === 'INCOME' && isset($data['income_source'])) {
            $labels=['DEBT'=>'Thu nợ','SERVICE'=>'Thu bảo dưỡng','PARTS'=>'Bán linh kiện','EXTERNAL_SALE'=>'Bán hàng ngoài kho','OTHER'=>'Thu khác'];
            $data['memo']=$labels[$data['income_source']].(!empty($data['payer'])?' · '.$data['payer']:'').' · '.$data['memo'];
            abort_if(mb_strlen($data['memo'])>240,422,'Nội dung tổng cộng tối đa 240 ký tự.');
        }
        if ($data['kind']==='EXPENSE') {
            $recipient=\App\Models\User::where('is_active',true)->findOrFail($data['recipient_id']);
            $data['recipient_name']=$recipient->name;
        }
        DB::transaction(function () use ($data, $actor, $journal) {
            $order = null;
            if ($data['kind'] === 'REVERSAL') {
                $id = DB::table('cash_journal')->where('id', $data['reverses_id'])->value('order_id');
                if ($id) {
                    $order = Order::lockForUpdate()->findOrFail($id);
                }
            }
            
            if ($data['kind'] === 'OWNER_WITHDRAWAL') {
                DB::table('cash_accounts')->orderBy('code')->lockForUpdate()->get();
                abort_if(DB::table('cash_journal')->where('request_key', $data['request_key'])->exists(), 409, 'Khoản bàn giao này đã ghi sổ.');
                $prior = OwnerHandover::where('request_key', $data['request_key'])->first();
                if ($prior) {
                    abort_unless($prior->created_by_id == $actor->id && $prior->account === $data['account']
                        && $prior->total_amount === (int)$data['amount'], 409, 'Mã yêu cầu đã được sử dụng.');
                    return;
                }
                $pending = OwnerHandover::where('account', $data['account'])->where('status', 'PENDING')->sum('total_amount');
                abort_if($journal->balance($data['account']) - $pending < $data['amount'], 422, 'Số dư khả dụng không đủ sau các phiếu chờ nhận.');
                $handover = new OwnerHandover(['created_by_id'=>$actor->id, 'total_amount'=>$data['amount'], 'status'=>'PENDING']);
                $handover->account = $data['account'];
                $handover->request_key = $data['request_key'];
                $handover->save();
                app(AuditLogger::class)->record($actor, 'owner_handover.created', 'owner_handover', $handover->id,
                    ['amount'=>$handover->total_amount, 'account'=>$handover->account]);
                app(NotificationRouter::class)->handoverCreated($handover, $actor);
                return;
            }
            $journal->post($actor, $data, $order);
            if ($order) {
                $journal->updateCod($order);
                $due = $order->agreed_total ?? $order->cod_amount;
                $total = $journal->received($order);
                abort_if($total < 0 || ($due !== null && $total > $due), 422, 'Điều chỉnh các phiếu liên quan trước.');
                $reportId = DB::table('cash_journal')->where('id', $data['reverses_id'])->value('report_id');
                if ($reportId) {
                    DB::table('payment_reports')->where('id', $reportId)->update(['status' => 'REVERSED', 'updated_at' => now()]);
                }
                $previous = $order->board_stage;
                $journal->reconcile($order);
                $summary = 'Đã điều chỉnh phiếu tiền #'.$data['reverses_id'].'.';
                if ($previous === 'COMPLETE' && $order->board_stage === 'DELIVERED') $summary .= ' Đơn trở lại chờ kế toán.';
                foreach ($order->items as $item) {
                    $item->product->comments()->create(['user_id'=>$actor->id,'body'=>"Đơn #{$order->id} · ".$summary]);
                }
                app(AuditLogger::class)->record($actor,'settlement.reversal','order',$order->id,['summary'=>$summary]);
                $reporter = $reportId ? DB::table('payment_reports')->where('id',$reportId)->value('actor_id') : null;
                app(NotificationRouter::class)->orderActivity($order,$actor,'reversal',$summary,[$reporter]);
            } else {
                app(AuditLogger::class)->record($actor,'cash.entry.created','cash_journal',
                    DB::table('cash_journal')->where('request_key',$data['request_key'])->value('id'),
                    array_intersect_key($data,array_flip(['kind','income_source','payer','amount','account','memo','booked_on','recipient_id','recipient_name'])));
                if($data['kind']==='EXPENSE'){
                    $recipients=\App\Models\User::with('role')->where('is_active',true)->get()
                        ->filter(fn($user)=>CashJournal::manager($user)||$user->id==(int)$data['recipient_id']);
                    $entryId=DB::table('cash_journal')->where('request_key',$data['request_key'])->value('id');
                    $title=$actor->name.' vừa ghi phiếu chi';
                    $body=number_format($data['amount'],0,',','.').' ₫ · '.$data['recipient_name'].' · '.$data['memo'];
                    app(NotificationRouter::class)->send('cash.expense',[
                        'recipients'=>$recipients,'exclude'=>[$actor],'title'=>$title,'body'=>$body,
                        'target_type'=>'cash','target_id'=>(string)$entryId,
                        'data'=>['push'=>['title'=>$title,'body'=>'Có phiếu chi cho '.$data['recipient_name'].'. Mở để xem chi tiết.']]]);
                }else app(NotificationRouter::class)->cashActivity($actor,$data['kind']);
            }
        }, 3);

        return response()->noContent();
    }
}
