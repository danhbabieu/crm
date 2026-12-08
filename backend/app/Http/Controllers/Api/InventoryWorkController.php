<?php

namespace App\Http\Controllers\Api;

use App\Models\Lot;
use App\Models\Product;
use App\Models\OrderItem;
use App\Services\CashJournal;
use App\Services\NotificationRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryWorkController
{
    public function technicians(Request $request)
    {
        abort_unless(CashJournal::manager($request->user()),403);
        $rows=Product::where('movement_status','DA_BAO_DUONG')->with('movementEvent.assignee:id,name')->orderBy('code')->get()
            ->filter(fn($p)=>$p->movementEvent?->assignee_id)->map(fn($p)=>[
                'code'=>$p->code,'event_id'=>$p->movementEvent->id,'technician_id'=>$p->movementEvent->assignee_id,'technician'=>$p->movementEvent->assignee->name,
                'paid'=>(bool)$p->movementEvent->paid,
            ])->values();
        return response()->json(['data'=>$rows]);
    }

    public function pay(Request $request,CashJournal $journal)
    {
        $actor=$request->user();
        abort_unless(CashJournal::manager($actor),403);
        $data=$request->validate(['lines'=>'required|array|min:1|max:100','lines.*.event_id'=>'required|uuid|distinct',
            'lines.*.amount'=>'required|integer|min:1|max:99999999999','account'=>'required|in:CASH,BANK','request_key'=>'required|uuid']);
        DB::transaction(function()use($data,$actor,$journal){
            $amounts=collect($data['lines'])->pluck('amount','event_id');
            $productIds=DB::table('maintenance_events')->whereIn('id',$amounts->keys())->pluck('product_id');
            $products=Product::whereKey($productIds)->orderBy('id')->lockForUpdate()->get();
            abort_unless($products->count()===$amounts->count(),422);
            $technician=null;
            foreach ($products as $product) {
                $event=$product->movementEvent;
                abort_unless($event && $product->movement_status==='DA_BAO_DUONG' && $amounts->has($event->id) && !$event->paid && $event->assignee_id,409,'Công thợ đã thay đổi.');
                $technician ??= $event->assignee_id;
                abort_unless($event->assignee_id===$technician,422,'Mỗi phiếu chi cho một thợ.');
            }
            $journal->post($actor,['account'=>$data['account'],'request_key'=>$data['request_key'],'amount'=>$amounts->sum(),'kind'=>'MAINT_PAYOUT','memo'=>'Tiền công bảo dưỡng · '.$products->first()->movementEvent->assignee->name]);
            $journalId=DB::table('cash_journal')->where('request_key',$data['request_key'])->value('id');
            foreach ($products as $product) {
                $event=$product->movementEvent;
                DB::table('maintenance_payout_lines')->insert(['event_id'=>$event->id,'journal_id'=>$journalId,'amount'=>$amounts[$event->id]]);
                $event->paid=true; $event->save();
                app(NotificationRouter::class)->maintenanceHistory($product,$actor,"Đã thanh toán bảo dưỡng · phiếu #{$journalId}",[$technician]);
            }
        },3);
        return response()->noContent();
    }

    public function lots(Request $request)
    {
        $actor=$request->user();
        abort_unless(CashJournal::manager($actor) && $actor->hasPermission('pricing.purchase.view'),403);
        $rows=Lot::withCount('products')->orderByDesc('arrived_on')->get()->map(function($lot){
            $sold=OrderItem::with('product')->whereHas('product',fn($q)=>$q->where('lot_id',$lot->id))
                ->whereHas('order',fn($q)=>$q->where('board_stage','COMPLETE'))
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('return_events as r')->whereColumn('r.order_id','order_items.order_id')->whereColumn('r.product_id','order_items.product_id'))->get();
            $known=$sold->isNotEmpty() && $sold->every(fn($i)=>$i->sale_price!==null && $i->product->purchase_price!==null);
            return ['name'=>$lot->display_name,'total'=>$lot->products_count,'sold'=>$sold->count(),
                'gross_margin'=>$known ? $sold->sum('sale_price')-$sold->sum(fn($i)=>$i->product->purchase_price) : null];
        });
        return response()->json(['data'=>$rows]);
    }
}
