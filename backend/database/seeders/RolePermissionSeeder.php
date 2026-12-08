<?php

namespace Database\Seeders;

use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = collect([
            RoleKey::Owner->value => 'Chủ',
            RoleKey::Accountant->value => 'Kế toán',
            RoleKey::Seller->value => 'Nhân viên bán hàng',
            RoleKey::Delivery->value => 'Nhân viên giao hàng',
        ])->mapWithKeys(function (string $label, string $key): array {
            return [$key => Role::updateOrCreate(['key' => $key], ['label' => $label])];
        });

        $permissions = collect([
            PermissionKey::InventoryView->value => 'Xem kho',
            PermissionKey::InventoryManage->value => 'Quản lý kho',
            PermissionKey::PurchasePriceView->value => 'Xem giá nhập',
            PermissionKey::PurchasePriceWrite->value => 'Nhập giá nhập',
            PermissionKey::CollectionPriceView->value => 'Xem giá thu',
            PermissionKey::CollectionPriceWrite->value => 'Nhập giá thu',
            PermissionKey::MaintenanceManage->value => 'Cập nhật bảo dưỡng',
            PermissionKey::CustomersView->value => 'Xem khách hàng',
            PermissionKey::CustomersManage->value => 'Quản lý khách hàng',
            PermissionKey::OrdersView->value => 'Xem đơn hàng',
            PermissionKey::OrdersManage->value => 'Quản lý đơn hàng',
            PermissionKey::DeliveryView->value => 'Xem giao hàng',
            PermissionKey::DeliveryManage->value => 'Cập nhật giao hàng',
            PermissionKey::FinanceView->value => 'Xem tài chính',
            PermissionKey::FinanceManage->value => 'Nhập quỹ',
            PermissionKey::FinanceApprove->value => 'Xác nhận bàn giao chủ',
            PermissionKey::NotificationsView->value => 'Xem thông báo',
            PermissionKey::DevicesApprove->value => 'Duyệt thiết bị',
            PermissionKey::DevicesRevoke->value => 'Thu hồi thiết bị',
            PermissionKey::UsersManage->value => 'Quản lý người dùng',
            PermissionKey::AuditView->value => 'Xem audit',
        ])->mapWithKeys(function (string $label, string $key): array {
            return [$key => Permission::updateOrCreate(['key' => $key], ['label' => $label])];
        });

        $rolePermissions = [
            RoleKey::Owner->value => $permissions->all(),
            RoleKey::Accountant->value => [
                $permissions[PermissionKey::InventoryView->value],
                $permissions[PermissionKey::InventoryManage->value],
                $permissions[PermissionKey::PurchasePriceView->value],
                $permissions[PermissionKey::PurchasePriceWrite->value],
                $permissions[PermissionKey::CollectionPriceView->value],
                $permissions[PermissionKey::CollectionPriceWrite->value],
                $permissions[PermissionKey::MaintenanceManage->value],
                $permissions[PermissionKey::CustomersView->value],
                $permissions[PermissionKey::CustomersManage->value],
                $permissions[PermissionKey::OrdersView->value],
                $permissions[PermissionKey::OrdersManage->value],
                $permissions[PermissionKey::DeliveryView->value],
                $permissions[PermissionKey::DeliveryManage->value],
                $permissions[PermissionKey::FinanceView->value],
                $permissions[PermissionKey::FinanceManage->value],
                $permissions[PermissionKey::NotificationsView->value],
            ],
            RoleKey::Seller->value => [
                $permissions[PermissionKey::InventoryView->value],
                $permissions[PermissionKey::CollectionPriceView->value],
                $permissions[PermissionKey::MaintenanceManage->value],
                $permissions[PermissionKey::CustomersView->value],
                $permissions[PermissionKey::CustomersManage->value],
                $permissions[PermissionKey::OrdersView->value],
                $permissions[PermissionKey::OrdersManage->value],
                $permissions[PermissionKey::DeliveryView->value],
                $permissions[PermissionKey::DeliveryManage->value],
                $permissions[PermissionKey::FinanceView->value],
                $permissions[PermissionKey::NotificationsView->value],
            ],
            RoleKey::Delivery->value => [
                $permissions[PermissionKey::DeliveryView->value],
                $permissions[PermissionKey::DeliveryManage->value],
                $permissions[PermissionKey::NotificationsView->value],
            ],
        ];

        foreach ($rolePermissions as $roleKey => $grants) {
            $role = $roles[$roleKey];
            $productFieldPermissionIds = $role->permissions()
                ->where('permissions.key', 'like', 'product.field.%')
                ->pluck('permissions.id')
                ->all();
            $role->permissions()->sync(array_values(array_unique([
                ...collect($grants)->pluck('id')->all(),
                ...$productFieldPermissionIds,
            ])));
        }
    }
}
