<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OwnerHandover;
use App\Models\ReturnEvent;
use App\Models\User;
use App\Services\ItemReturns;
use App\Services\AuditLogger;
use App\Services\CashJournal;
use App\Services\NotificationRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderBoardController
{
    public function index(Request $request, CashJournal $journal)
    {
        $actor = $request->user();
        $manager = CashJournal::manager($actor);
        $dispatch = in_array($actor->role?->key, ['OWNER', 'ACCOUNTANT'], true) && $actor->hasPermission('delivery.manage');
        $data = $request->validate(['stage' => 'nullable|in:ACTIVE,WAITING,TRANSIT,DELIVERED,COMPLETE,RETURNED,FAILED,CANCELLED,REVIEW,PENDING_MONEY',
            'overdue'=>'sometimes|boolean','group'=>'nullable|in:waiting,shipping,money,closed','mine'=>'sometimes|boolean','order_id'=>'nullable|integer|min:1','delivery_id'=>'nullable|integer|min:1','sort' => 'nullable|in:confirmed_at,sold_at', 'direction' => 'nullable|in:asc,desc']);
        $stage = $data['stage'] ?? 'WAITING';
        $sort = $data['sort'] ?? 'confirmed_at';
        $orders = Order::with(['items.product', 'seller:id,name', 'delivery.assignedTo:id,name','activity.actor:id,name']);
        $overdue = Order::where('confirmed_at','<',now()->subDays(20))
            ->where(fn($q)=>$q->whereIn('board_stage',['WAITING','TRANSIT','DELIVERED','FAILED'])
                ->orWhere(fn($q)=>$q->whereNull('board_stage')->whereIn('status',['CONFIRMED','SOLD'])));
        if (!$manager) $overdue->where(fn($q)=>$q->where('seller_id',$actor->id)
            ->orWhereHas('delivery',fn($d)=>$d->where('assigned_to_id',$actor->id)));
        $overdueCount = (clone $overdue)->count();
        if ($request->boolean('overdue')) $orders->whereIn('id',$overdue->select('id'));
        elseif (!isset($data['order_id']) && !isset($data['delivery_id'])) $orders->where('confirmed_at','>=',now()->subDays(28));
        else $orders->where(fn($q)=>$q->where('confirmed_at','>=',now()->subDays(28))->orWhereIn('id',$overdue->select('id')));

        if (isset($data['order_id'])) $orders->whereKey($data['order_id']);
        elseif (isset($data['delivery_id'])) $orders->whereHas('delivery',fn($q)=>$q->whereKey($data['delivery_id']));
        elseif ($request->boolean('overdue')) {}
        elseif (isset($data['group'])) {
            $groups = ['waiting'=>['WAITING'], 'shipping'=>['TRANSIT','FAILED'],
                'money'=>['DELIVERED'], 'closed'=>['COMPLETE','CANCELLED','RETURNED']];
            $orders->whereIn('board_stage',$groups[$data['group']]);
        } elseif ($stage === 'REVIEW') {
            abort_unless($manager,403);
            $orders->whereNull('board_stage')->whereIn('status',['CONFIRMED','SOLD'])->whereDoesntHave('fundEntry');
        } elseif ($stage === 'PENDING_MONEY') {
            $orders->whereIn('id',DB::table('payment_reports')->select('order_id')->where('status','PENDING'));
        } elseif ($stage === 'ACTIVE') $orders->whereIn('board_stage',['WAITING','TRANSIT','DELIVERED','FAILED']);
        else $orders->where('board_stage',$stage);
        if ($request->boolean('mine')) {
            if ($actor->role?->key === 'DELIVERY') $orders->whereHas('delivery',fn($q)=>$q->where('assigned_to_id',$actor->id));
            else $orders->where('seller_id',$actor->id);
        }
        $page = $orders->orderByRaw("$sort IS NULL")->orderBy($sort, $data['direction'] ?? 'desc')->orderByDesc('id')->simplePaginate(30);
        $page->through(function (Order $order) use ($actor, $manager, $dispatch, $journal) {
            $assigned = $order->delivery?->assigned_to_id;
            $mine = $order->seller_id === $actor->id || $assigned === $actor->id;
            $row = ['id' => $order->id, 'stage' => $order->board_stage ?? (in_array($order->status,[OrderStatus::Confirmed,OrderStatus::Sold],true) && !$order->fundEntry()->exists() ? 'REVIEW':'ARCHIVE'), 'seller' => $order->seller->name, 'driver' => $order->delivery?->assignedTo?->name,
                'confirmed_at' => $order->confirmed_at, 'sold_at' => $order->sold_at, 'can_act' => $manager || $dispatch || $mine, 'can_cancel'=>$manager || ($order->seller_id===$actor->id && $actor->hasPermission('orders.manage')), 'can_ship' => $actor->hasPermission('delivery.manage') && ($dispatch || $mine),
                'items' => $order->items->map(fn ($item) => $item->product_code_snapshot.' · '.$item->product_name_snapshot)];
            if ($manager || $dispatch || $mine) {
                $labels = ['order.created'=>'Đã chốt đơn.','order.seller.transferred'=>'Đã đổi người phụ trách.',
                    'settlement.adopt'=>'Đưa vào đối soát.','settlement.assign'=>'Phân công giao.','settlement.deliver'=>'Đã giao khách.',
                    'settlement.fail'=>'Giao không thành công.','settlement.return'=>'Đã nhận lại hàng.','settlement.report'=>'Đã báo nộp tiền.',
                    'settlement.receive'=>'Đã nhận tiền vào quỹ.','settlement.reject'=>'Trả lại báo nộp.','settlement.due'=>'Xác định số phải thu.','settlement.refund'=>'Đã hoàn tiền.'];
                $events = ItemReturns::events($order)->get()->keyBy('product_id');
                $row['lines'] = $order->items->map(function($item) use ($events) {
                    $event=$events->get($item->product_id);
                    return ['id'=>$item->id,'label'=>$item->product_code_snapshot.' · '.$item->product_name_snapshot,
                        'accessories'=>$item->expected_accessories ?? $item->product->accessories ?? [],
                        'returned'=>(bool)$event,'modern'=>(bool)$event?->handler_id,'credit'=>$event?->credit_amount,
                        'refund'=>$event ? ItemReturns::outstanding($event) : 0];
                });
                $row['method']=$order->shipping_method;
                $row['collection']=$order->customer_address_snapshot['collection'] ?? 'CASH';
                $row['driver_id']=$order->delivery?->assigned_to_id;
                $row['net_due']=ItemReturns::netDue($order);
                $row['collection_total']=$order->items->contains(fn($item)=>$item->collection_price_snapshot===null)?null:(int)$order->items->sum('collection_price_snapshot');
                $row['activity'] = $order->activity->map(fn($e)=>['id'=>$e->id,'name'=>$e->actor?->name,
                    'delegated'=>(bool)($e->metadata['delegated'] ?? false),'at'=>$e->occurred_at,'amount'=>in_array($e->action,['settlement.receive','settlement.deposit','settlement.report','settlement.refund','settlement.due']) ? ($e->metadata['amount'] ?? null):null,'body'=>$e->metadata['summary'] ?? $labels[$e->action] ?? 'Cập nhật đơn.']);
                $row += ['name' => $order->customer_name_snapshot, 'phone' => $order->customer_phone_snapshot,
                    'address' => $order->customer_address_snapshot['address_line'] ?? null, 'cod' => $order->cod_amount,
                    'agreed_total'=>$order->agreed_total, 'deposits'=>$journal->deposits($order), 'received' => $journal->received($order), 'zero_verified' => (bool) $order->zero_due_verified_at,
                    'reports' => DB::table('payment_reports as r')->join('users as u', 'u.id', '=', 'r.actor_id')
                        ->leftJoin('users as g','g.id','=','r.giver_id')->leftJoin('users as t','t.id','=','r.receiver_id')
                        ->leftJoin('cash_journal as j','j.report_id','=','r.id')->where('r.order_id', $order->id)->get(['j.amount as actual','g.name as giver','t.name as receiver','r.receiver_id','r.parent_report_id','r.id', 'r.amount', 'r.account', 'r.status', 'u.name as author'])];
            }

            $row['products']=$order->items->map(fn($item)=>['id'=>$item->product_id,
                'name'=>$item->product_name_snapshot,'code'=>$item->product_code_snapshot,
                'cover_media_id'=>$item->product?->cover_media_id,
                'dimensions'=>$item->product?->dimensions,'rod_count'=>$item->product?->rod_count,
                'hammer_count'=>$item->product?->hammer_count]);
            if (!$manager && $order->seller_id !== $actor->id) {
                unset($row['collection_total'],$row['net_due'],$row['cod'],$row['agreed_total'],$row['deposits'],$row['received'],$row['reports'],$row['activity'],$row['lines']);
            }
            return $row;
        });
        $drivers = ($dispatch || $actor->hasPermission('orders.manage')) ? User::where('is_active', true)->whereNotNull('role_id')->orderBy('name')->get(['id', 'name']) : [];

        $statistics = DB::table('orders as o')->join('users as u','u.id','=','o.seller_id')
            ->where('o.confirmed_at','>=',now()->subDays(28))->where('o.confirmed_at','<=',now())
            ->groupBy('u.id','u.name')->selectRaw("u.id, u.name, COUNT(*) as confirmed, SUM(CASE WHEN o.board_stage = 'CANCELLED' OR o.status = 'CANCELLED' THEN 1 ELSE 0 END) as cancelled")
            ->orderByDesc('confirmed')->orderBy('u.name')->get()->map(fn($row)=>[
                'id'=>$row->id,'name'=>$row->name,'confirmed'=>(int)$row->confirmed,'cancelled'=>(int)$row->cancelled]);
        return response()->json(['statistics'=>$statistics, 'overdue_count'=>$overdueCount, 'orders' => $page, 'drivers' => $drivers, 'bus_driver_id'=>User::where('phone','0332479759')->where('is_active',true)->value('id'), 'viewer_id' => $actor->id,
            'receivers' => User::with('role')->where('is_active',true)->orderBy('name')->get()->filter(fn(User $u)=>CashJournal::manager($u))->values()->map->only(['id','name']),
            'givers' => $manager ? User::where('is_active',true)->orderBy('name')->get(['id','name']) : []]);
    }

    public function action(Request $request, Order $order, CashJournal $journal)
    {
        $actor = $request->user();
        $manager = CashJournal::manager($actor);
        $dispatch = in_array($actor->role?->key, ['OWNER', 'ACCOUNTANT'], true) && $actor->hasPermission('delivery.manage');
        $data = $request->validate([
            'action' => 'required|in:settle,adopt,assign,deliver,fail,return,report,receive,reject,due,deposit,refund,cancel,shipping,note,credit',
            'costs'=>'sometimes|array|max:30',
            'costs.*.amount'=>'required|integer|min:1|max:9999999999999',
            'costs.*.reason'=>'required|in:SHIPPING,OTHER',
            'costs.*.note'=>'nullable|string|max:200',
            'item_id'=>'required_if:action,return,credit,note|integer',
            'method'=>'required_if:action,shipping|in:SHIP,PICKUP,BUS,POST','name'=>'nullable|string|max:120',
            'collection'=>'sometimes|in:CASH,BANK,POST_COD',
            'phone'=>'nullable|string|max:32','address'=>'nullable|string|max:240',
            'checklist'=>'required_if:action,return|string|max:240',
            'giver_id'=>'sometimes|integer','receiver_id'=>'required_if:action,report|integer','performed_by_id'=>'sometimes|integer',
            'driver_id' => 'required_if:action,assign|integer', 'amount' => 'required_if:action,report,receive,due,deposit,refund,credit|integer|min:0|max:9999999999999',
            'account' => 'required_if:action,settle,report,receive,deposit,refund|in:CASH,BANK', 'request_key' => 'required|uuid',
            'report_id' => 'required_if:action,reject|nullable|integer', 'memo' => 'required_if:action,cancel,return,credit,refund,note|nullable|string|max:240',
        ]);
        DB::transaction(function () use ($order, $actor, $manager, $dispatch, $data, $journal) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $action = $data['action'];
            $delivery = $order->delivery;
            $driver = $delivery?->assigned_to_id;
            $participant = $order->seller_id === $actor->id || $driver === $actor->id;
            abort_unless($manager || (in_array($action,['shipping','cancel'],true) && $order->seller_id===$actor->id && $actor->hasPermission('orders.manage')) || ($dispatch && in_array($action, ['assign', 'deliver', 'fail', 'return', 'report'], true)) || ($participant && in_array($action, ['note','deliver', 'fail', 'return', 'report'], true)), 403);
            if (in_array($action, ['assign', 'deliver', 'fail', 'return', 'report'], true) && !($manager && $action === 'report')) {
                abort_unless($actor->hasPermission('delivery.manage'), 403);
            }
            if (isset($data['giver_id']) || isset($data['receiver_id'])) abort_unless($action === 'report',422);
            if (isset($data['performed_by_id'])) {
                abort_unless(in_array($action,['deliver','return','fail'],true),422);
                abort_unless($manager || $actor->id === (int)$data['performed_by_id'],403);
                $performer = User::where('is_active',true)->findOrFail($data['performed_by_id']);
            }
            $stage = $order->board_stage;
            if ($action === 'adopt') {
                abort_unless(! $stage && in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Sold], true) && ! $order->fundEntry()->exists(), 409);
                $stage = match ($delivery?->status?->value) {
                    'FAILED','RETURNING' => 'FAILED','IN_TRANSIT','PACKED','HANDED_TO_INTERNAL_DELIVERY','HANDED_TO_CARRIER' => 'TRANSIT',
                    'DELIVERED' => 'DELIVERED',default => $order->status === OrderStatus::Sold ? 'DELIVERED' : 'WAITING',
                };
                $order->update(['board_stage' => $stage]);
                $message = 'Đã đưa đơn cũ vào đối soát.';
            } else {
                abort_unless($stage, 409, 'Đơn cũ cần kế toán đối soát trước.');
                $message = $this->apply($order, $actor, $data, $journal);
            }
            if (isset($performer)) $message = $performer->name.' · '.$message;
            $before = $order->board_stage;
            $journal->reconcile($order);
            if ($before !== 'COMPLETE' && $order->board_stage === 'COMPLETE') {
                $message .= ' Đơn đã hoàn tất.';
            }
            $delegated = (isset($performer) && $performer->id !== $actor->id)
                || (isset($data['giver_id']) && (int)$data['giver_id'] !== $actor->id);
            foreach ($order->items as $item) {
                if (isset($data['item_id']) && $item->id != $data['item_id']) continue;
                $item->product->comments()->create(['user_id' => $actor->id, 'body' => "Đơn #{$order->id} · ".$message.($delegated ? "\n({$actor->name} cập nhật)" : "")]);
            }
            $extra = $action === 'assign' ? [$driver] : [];
            $extra = array_merge($extra, array_intersect_key($data,array_flip(['giver_id','receiver_id','performed_by_id'])));
            if (!empty($data['report_id'])) {
                $record = DB::table('payment_reports')->where('order_id',$order->id)->where('id',$data['report_id'])->first();
                $extra = array_merge(array_values($extra),[$record->actor_id,$record->giver_id,$record->receiver_id]);
            }
            app(NotificationRouter::class)->orderActivity($order,$actor,$action,$message,$extra);
            app(AuditLogger::class)->record($actor, 'settlement.'.$action, 'order', $order->id, $data+['summary'=>$message,'delegated'=>$delegated]);
        }, 3);

        return response()->noContent();
    }

    private function apply(Order $order, User $actor, array $data, CashJournal $journal): string
    {
        $stage = $order->board_stage;
        $action = $data['action'];
        if (in_array($action, ['assign', 'deliver', 'fail', 'return'], true)) {
            return $this->ship($order, $actor, $data);
        }
        if ($action === 'settle') {
            abort_unless(CashJournal::manager($actor),403);
            abort_unless(in_array($stage,['WAITING','TRANSIT','DELIVERED'],true),409,'Đơn đã đóng hoặc cần xử lý giao hàng.');
            $items=$order->items()->get();
            abort_if($items->isEmpty() || $items->contains(fn($item)=>$item->collection_price_snapshot===null),422,'Đơn thiếu Giá thu. Cần bổ sung trước khi nhận tiền.');
            abort_if(ItemReturns::events($order)->exists(),409,'Đơn có hoàn hàng cần đối soát riêng.');
            $gross=(int)$items->sum('collection_price_snapshot');
            $received=$journal->received($order);
            $cost=(int)collect($data['costs']??[])->sum('amount');
            abort_if($received<0 || $cost>$gross-$received,422,'Chi phí vượt số Giá thu còn phải nhận.');
            $pending=DB::table('payment_reports')->where('order_id',$order->id)->where('status','PENDING')->lockForUpdate()->get();
            abort_if($pending->contains(fn($report)=>$report->receiver_id && $report->receiver_id!=$actor->id),409,'Có báo nộp cho người nhận khác. Cần xử lý trước.');
            abort_if($pending->sum('amount')>$gross-$received,422,'Báo nộp vượt Giá thu. Cần kiểm tra lại.');
            if($stage!=='DELIVERED')$this->ship($order,$actor,['action'=>'deliver']);
            $order->agreed_total=$gross;
            $order->zero_due_verified_at=$gross===0?now():null;
            $order->save();
            $remaining=$gross-$received;
            if($remaining>0)$journal->post($actor,[
                'kind'=>'RECEIPT','account'=>$data['account'],'amount'=>$remaining,
                'memo'=>"Nhận Giá thu đơn #{$order->id}",'request_key'=>$data['request_key']],$order);
            foreach ($data['costs']??[] as $line) {
                $reason=$line['reason']==='SHIPPING'?'Vận chuyển':'Khác';
                $journal->post($actor,[
                    'kind'=>'EXPENSE','account'=>$data['account'],'amount'=>$line['amount'],
                    'memo'=>"Chi phí đơn #{$order->id} · {$reason}: ".($line['note']??''),
                    'request_key'=>(string)\Illuminate\Support\Str::uuid()]);
            }
            DB::table('payment_reports')->whereIn('id',$pending->pluck('id'))->update(['status'=>'RECEIVED','updated_at'=>now()]);
            $journal->updateCod($order);
            return "Đã nhận Giá thu {$gross} đồng; chi phí {$cost} đồng; thực nhập quỹ ".($remaining-$cost).' đồng.';
        }
        $reports = DB::table('payment_reports')->where('order_id', $order->id)->where('status', 'PENDING');
        $pending = (int) (clone $reports)->sum('amount');
        $received = $journal->received($order);
        $amount = (int) ($data['amount'] ?? 0);
        $report = isset($data['report_id']) ? (clone $reports)->where('id', $data['report_id'])->first() : null;
        abort_if(isset($data['report_id']) && (!$report || !in_array($action,['reject','receive'],true)),409,'Báo nộp đã xử lý hoặc không hợp lệ.');
        abort_if($report?->receiver_id && $report->receiver_id != $actor->id,403,'Chỉ người nhận đã chọn được xác nhận.');
        if ($action === 'reject') {
            abort_unless($reports->where('id', $data['report_id'])->update(['status' => 'REJECTED', 'updated_at' => now()]), 409);

            return 'Đã trả lại báo nộp để kiểm tra.';
        }
        if ($action === 'cancel') {
            abort_unless($stage==='WAITING' && !$pending,409,'Chỉ hủy trước khi giao và sau khi xử lý báo nộp đang chờ.');
            foreach ($order->items as $item) {
                $updated = $item->product()->where('status','CONFIRMED')->update(['status'=>'AVAILABLE','seller_id'=>null]);
                abort_unless($updated,409,'Sản phẩm đã thay đổi trạng thái.');
            }
            $order->update(['status'=>OrderStatus::Cancelled,'board_stage'=>'CANCELLED']);
            return 'Đã hủy trước giao. '.$data['memo'].($received>0 ? ' Còn tiền đã nhận cần xử lý.' : '');
        }
        if ($action === 'shipping') {
            abort_unless(in_array($stage,['WAITING','FAILED'],true),409,'Đơn đã xuất đi.');
            $order->shipping_method=$data['method'];
            $order->customer_name_snapshot=$data['name'] ?? null;
            $order->customer_phone_snapshot=$data['phone'] ?? null;
            $order->customer_address_snapshot=['address_line'=>$data['address']??'', 'collection'=>$data['collection']??($data['method']==='POST'?'BANK':'CASH')];
            $driverId = $data['driver_id'] ?? ($data['method']==='BUS' ? User::where('phone','0332479759')->where('is_active',true)->value('id') : ($order->delivery?->assigned_to_id ?? $order->seller_id));
            abort_unless($driverId,422,'Chọn người phụ trách giao và thu tiền.');
            $driver = User::where('is_active',true)->whereNotNull('role_id')->findOrFail($driverId);
            $delivery = $order->delivery ?? new Delivery(['order_id'=>$order->id,'method'=>'INTERNAL','status'=>'WAITING_PACK','cod_amount'=>$order->cod_amount??0]);
            $delivery->assigned_to_id=$driver->id;
            $delivery->save();
            $order->save();
            return 'Đã cập nhật thông tin giao hàng.';
        }
        if ($action === 'note') {
            $order->items()->findOrFail($data['item_id']);
            return $data['memo'];
        }
        if ($action === 'credit') return ItemReturns::credit($order,$data,$journal);
        if ($action === 'refund') return ItemReturns::refund($order,$actor,$data,$journal);
        abort_if(in_array($stage, ['COMPLETE', 'RETURNED','CANCELLED'], true), 409, 'Đơn đã đóng.');
        if ($action === 'due') {
            abort_if(ItemReturns::events($order)->whereNotNull('credit_amount')->exists(),409,'Đã chốt giá trị hàng hoàn.');
            abort_if($amount < $received + $pending, 422, 'Số phải thu thấp hơn tiền đã nhận và đang báo nộp.');
            $order->agreed_total = $amount;
            $order->zero_due_verified_at = $amount === 0 ? now() : null;
            $journal->updateCod($order);

            return 'Đã xác nhận tổng tiền khách phải trả.';
        }
        $due = ItemReturns::netDue($order);
        abort_if($due === null || $amount <= 0 || $received + $pending + $amount - (int) ($report->amount ?? 0) > $due, 422, 'Kiểm tra số phải thu, tiền đã nhận và các báo nộp đang chờ.');
        if ($action === 'deposit') {
            abort_unless($order->agreed_total !== null && in_array($stage,['WAITING','TRANSIT','FAILED'],true),422,'Xác nhận tổng tiền trước khi ghi tiền trả trước.');
            $data['memo'] = $data['memo'] ?? "Khách trả trước đơn #{$order->id}";
            $journal->post($actor,$data + ['kind'=>'DEPOSIT'],$order);
            $journal->updateCod($order);
            return 'Đã nhận tiền trả trước và cập nhật số thu khi giao.';
        }
        if ($action === 'report') {
            abort_if(isset($data['report_id']), 422);
            abort_if(DB::table('payment_reports')->where('request_key', $data['request_key'])->exists(), 409, 'Báo nộp đã ghi.');
            if (in_array($stage, ['WAITING','TRANSIT'], true)) {
                $this->ship($order, $actor, ['action'=>'deliver']);
            }
            $giverId = (int)($order->delivery?->assigned_to_id ?? $data['giver_id'] ?? $actor->id);
            abort_unless($giverId === $actor->id || CashJournal::manager($actor),403);
            $giver = User::where('is_active',true)->findOrFail($giverId);
            $receiver = User::where('is_active',true)->findOrFail($data['receiver_id']);
            abort_unless(CashJournal::manager($receiver) && $giver->id !== $receiver->id,422,'Chọn hai người khác nhau và người nhận có quyền quản lý quỹ.');
            if ($actor->id === $receiver->id) {
                abort_if((clone $reports)->where(fn($q)=>$q->where('giver_id',$giverId)->orWhere(fn($q)=>$q->whereNull('giver_id')->where('actor_id',$giverId)))->exists(),409,'Hãy xác nhận báo nộp đang chờ của người này.');
            }
            $id = DB::table('payment_reports')->insertGetId(['order_id'=>$order->id,'actor_id'=>$actor->id,'giver_id'=>$giverId,'receiver_id'=>$receiver->id,
                'account'=>$data['account'],'amount'=>$amount,'request_key'=>$data['request_key'],'status'=>$receiver->id === $actor->id ? 'RECEIVED':'PENDING','created_at'=>now(),'updated_at'=>now()]);
            $summary = "{$giver->name} giao tiền cho {$receiver->name}.";
            if ($receiver->id !== $actor->id) return $summary.' Chờ người nhận xác nhận.';
            $journal->post($actor,$data + ['kind'=>'RECEIPT','memo'=>$summary],$order,$id);
            if ($actor->role?->key === 'OWNER') {
                $this->recordOwnerPayment($journal, $actor, $order, $data, $id);
                return $summary.' Người làm thuê đã nhận trực tiếp.';
            }
            return $summary.' Đã nhận tiền vào quỹ.';
        }
        if ($report && $amount !== (int)$report->amount) {
            abort_unless($amount < $report->amount && trim($data['memo'] ?? '') !== '',422,'Nhập lý do khi thực nhận thiếu.');
            DB::table('payment_reports')->insert(['order_id'=>$order->id,'actor_id'=>$report->actor_id,'giver_id'=>$report->giver_id,
                'receiver_id'=>$actor->id,'parent_report_id'=>$report->id,'account'=>$report->account,'amount'=>$report->amount-$amount,
                'request_key'=>(string)\Illuminate\Support\Str::uuid(),'status'=>'PENDING','created_at'=>now(),'updated_at'=>now()]);
        }
        $data['memo'] = $data['memo'] ?? "Thu đơn #{$order->id}";
        $journal->post($actor, $data + ['kind' => 'RECEIPT'], $order, $report?->id);
        if ($report) {
            $reports->where('id', $report->id)->update(['status' => 'RECEIVED', 'updated_at' => now()]);
        }


        $direct = $report?->receiver_id == $actor->id && $actor->role?->key === 'OWNER';
        if ($direct) $this->recordOwnerPayment($journal, $actor, $order, $data, $report->id);
        $destination = $direct ? ' trực tiếp' : ' vào quỹ';
        $from = $report ? User::find($report->giver_id ?? $report->actor_id)?->name : 'khách hàng';
        return "{$actor->name} đã nhận tiền từ {$from}{$destination}.".($report && $amount < $report->amount ? ' Phần thiếu đang chờ đối soát.' : '');
    }

    private function recordOwnerPayment(CashJournal $journal, User $owner, Order $order, array $data, int $reportId): void
    {
        $batch = new OwnerHandover(['created_by_id'=>$owner->id, 'received_by_id'=>$owner->id,
            'status'=>'OWNER_RECEIVED', 'received_at'=>now(), 'total_amount'=>$data['amount']]);
        $batch->account = $data['account'];
        $batch->save();
        $receipt = DB::table('cash_journal')->where('report_id', $reportId)->sole()->id;
        DB::table('owner_handover_receipts')->insert(['owner_handover_id'=>$batch->id,
            'journal_id'=>$receipt, 'active_journal_id'=>$receipt]);
        $journal->post($owner, ['kind'=>'OWNER_PAYMENT', 'account'=>$data['account'], 'amount'=>$data['amount'],
            'memo'=>"Người làm thuê nhận trực tiếp đơn #{$order->id} · bàn giao #{$batch->id}",
            'request_key'=>(string)\Illuminate\Support\Str::uuid()]);
    }

    private function ship(Order $order, User $actor, array $data): string
    {
        $action = $data['action'];
        $stage = $order->board_stage;
        $allowed = match ($action) {
            'return' => ['TRANSIT', 'FAILED', 'DELIVERED', 'COMPLETE'],
            'assign' => ['WAITING', 'TRANSIT', 'FAILED'],
            default => ['WAITING', 'TRANSIT'],
        };
        abort_unless(in_array($stage, $allowed, true), 409, 'Trạng thái giao hàng đã thay đổi.');
        $delivery = $order->delivery ?? new Delivery(['order_id' => $order->id, 'method' => 'INTERNAL', 'cod_amount' => $order->cod_amount ?? 0]);
        if ($action==='return') {
            $item=$order->items()->findOrFail($data['item_id']);
            abort_if(ItemReturns::events($order)->where('product_id',$item->product_id)->exists(),409,'Chiếc này đã về kho.');
            $event=new ReturnEvent(['order_id'=>$order->id,'product_id'=>$item->product_id,'actor_id'=>$actor->id,'reason'=>$data['memo'],'occurred_at'=>now()]);
            $event->handler_id=$data['performed_by_id'] ?? $actor->id;
            $event->expected_accessories=$item->expected_accessories ?? $item->product->accessories;
            $event->received_accessories=[$data['checklist']];
            $event->save();
            $product=$item->product()->lockForUpdate()->firstOrFail();
            $product->update(['status'=>'RETURNED']);
            \App\Services\StockLocation::move($product,$actor,'OTHER','Đã nhận lại hàng, chờ xác nhận nơi cất','return');
            if (ItemReturns::events($order)->distinct()->count('product_id')===$order->items()->count()) {
                $delivery->status='RETURNED'; $delivery->save();
                $order->update(['board_stage'=>'RETURNED','status'=>OrderStatus::Returned]);
            }
            return 'Đã nhận lại mã '.$item->product_code_snapshot.'. '.$data['memo'].'. Phụ kiện nhận: '.$data['checklist'];
        }
        if ($action === 'assign') {
            $driver = User::where('is_active', true)->whereNotNull('role_id')->findOrFail($data['driver_id']);
            $delivery->assigned_to_id = $driver->id;
            $message = 'Đã giao việc cho '.$driver->name.'.';
        } else {
            $message = match ($action) {
                'deliver' => 'Đã bàn giao khách hàng.','fail' => 'Giao không thành công.',default => 'Đã nhận lại hàng hoàn.'
            };
        }
        [$order->board_stage,$delivery->status] = match ($action) {
            'assign' => ['TRANSIT', 'IN_TRANSIT'],'deliver' => ['DELIVERED', 'DELIVERED'],
            'fail' => ['FAILED', 'FAILED'],default => ['RETURNED', 'RETURNED'],
        };
        if (in_array($action,['assign','deliver'],true)) {
            foreach ($order->items as $item) {
                if (ItemReturns::events($order)->where('product_id',$item->product_id)->exists()) continue;
                $product=$item->product()->lockForUpdate()->firstOrFail();
                if ($action==='deliver') \App\Services\StockLocation::move($product,$actor,'OTHER','Đã bàn giao khách hàng','deliver');
                elseif ($order->shipping_method!=='PICKUP') \App\Services\StockLocation::move($product,$actor,'TRANSIT','Đơn #'.$order->id.' · '.$driver->name,'dispatch');
                $item->expected_accessories ??= $item->product->accessories;
                if ($action==='deliver') {
                    $item->handed_accessories=$item->expected_accessories;
                    $item->product->update(['status'=>'SOLD']);
                }
                $item->save();
            }
            if ($action==='deliver') {
                $order->status=OrderStatus::Sold;
                $delivery->delivered_at=$order->sold_at=now();
            }
        }
        $delivery->save();
        $order->save();


        return $message;
    }
}
