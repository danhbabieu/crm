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
            PermissionKey::DevicesApprove->value => 'Duyệt thiết bị',
            PermissionKey::DevicesRevoke->value => 'Thu hồi thiết bị',
            PermissionKey::UsersManage->value => 'Quản lý người dùng',
            PermissionKey::AuditView->value => 'Xem audit',
        ])->mapWithKeys(function (string $label, string $key): array {
            return [$key => Permission::updateOrCreate(['key' => $key], ['label' => $label])];
        });

        $rolePermissions = [
            RoleKey::Owner->value => $permissions->all(),
            RoleKey::Accountant->value => [$permissions[PermissionKey::InventoryView->value]],
            RoleKey::Seller->value => [$permissions[PermissionKey::InventoryView->value]],
            RoleKey::Delivery->value => [],
        ];

        foreach ($rolePermissions as $roleKey => $grants) {
            $roles[$roleKey]->permissions()->sync(collect($grants)->pluck('id'));
        }
    }
}
