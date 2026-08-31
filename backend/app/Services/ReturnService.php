<?php

namespace App\Services;

use App\Enums\PermissionKey;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;

class ReturnService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function relist(Product $product, User $actor): Product
    {
        abort_unless($actor->isOwner() && $actor->hasPermission(PermissionKey::InventoryManage->value), 403);
        abort_if($product->status !== ProductStatus::Returned, 422, 'Sản phẩm chưa ở trạng thái hàng hoàn.');
        $product->update(['status' => ProductStatus::Available]);
        $this->audit->record($actor, 'product.returned.relisted', 'product', $product->id);

        return $product->fresh();
    }
}
