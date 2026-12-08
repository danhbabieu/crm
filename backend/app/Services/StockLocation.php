<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;

class StockLocation
{
    public const LABELS = ['STORE'=>'Cửa hàng','CASE_WORK'=>'Kho làm vỏ','SERVICE_QUEUE'=>'Kho chờ bảo dưỡng','TRANSIT'=>'Trên đường vận chuyển','OTHER'=>'Khác'];

    // All callers hold the product lock or have just inserted the product in their transaction.
    public static function move(Product $product, User $actor, string $code, ?string $note, string $source): void
    {
        if ($product->location_code === $code && $product->location_note === $note) return;
        $before = ['code'=>$product->location_code,'note'=>$product->location_note];
        $product->location_code = $code;
        $product->location_note = $note;
        $product->location_revision = (int)$product->location_revision + 1;
        $product->save();
        app(AuditLogger::class)->record($actor,'product.location.updated','product',$product->id,[
            'before'=>$before,'after'=>compact('code','note'),'source'=>$source,
        ]);
        if ($source === 'manual') app(NotificationRouter::class)->availableUpdate($product,$actor);
        $product->comments()->create(['user_id'=>$actor->id,'body'=>'Vị trí: '.self::LABELS[$code].($note ? ' · '.$note : '')]);
    }
}
