<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductParticipants
{
    /** Include historical actions even after a hold expires or the responsible seller changes. */
    public static function members(array $products, array $assigned = []): Collection
    {
        $ids = collect($assigned);
        foreach (['product_comments'=>'user_id', 'reservations'=>'user_id', 'maintenance_events'=>'assignee_id'] as $table=>$column) {
            $ids = $ids->concat(DB::table($table)->whereIn('product_id',$products)->distinct()->pluck($column));
        }
        $ids = $ids->concat(AuditLog::where('entity_type','product')->whereIn('entity_id',array_map('strval',$products))
            ->where('action','like','product.%')->distinct()->pluck('actor_id'));
        $items = DB::table('order_items')->whereIn('product_id',$products)->get(['id','order_id']);
        $orders = $items->pluck('order_id')->unique()->values()->all();
        if ($orders) {
            $ids = $ids->concat(DB::table('orders')->whereIn('id',$orders)->pluck('seller_id'))
                ->concat(DB::table('deliveries')->whereIn('order_id',$orders)->pluck('assigned_to_id'));
            foreach (AuditLog::where('entity_type','order')->whereIn('entity_id',array_map('strval',$orders))->get(['action','actor_id','metadata']) as $event) {
                $data = $event->metadata ?? [];
                if (isset($data['item_id']) && !$items->contains('id',$data['item_id'])) continue;
                $ids->push($event->actor_id);
                foreach (['seller_id','driver_id','performed_by_id','receiver_id','giver_id'] as $key) {
                    if (isset($data[$key])) $ids->push($data[$key]);
                }
                if ($event->action === 'order.seller.transferred') $ids->push($data['before'] ?? null,$data['after'] ?? null);
            }
        }
        return User::with('role.permissions')->where('is_active',true)->whereIntegerInRaw('id',$ids->filter()->unique()->values()->all())
            ->get()->filter(fn(User $u)=>$u->hasPermission('notifications.view'));
    }
}
