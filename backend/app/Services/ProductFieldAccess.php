<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

class ProductFieldAccess
{
    /** @var array<int, list<string>> */
    private array $fieldCache = [];

    /** @return array<string, string> */
    public function definitions(): array
    {
        return [
            'name' => 'Tên sản phẩm',
            'dimensions' => 'Kích thước',
            'accessories' => 'Phụ kiện',
            'lot_id' => 'Lô hàng',
            'rod_count' => 'Số côn',
            'hammer_count' => 'Số búa',
            'group' => 'Nhóm sản phẩm',
            'type' => 'Thể loại chi tiết',
            'description' => 'Mô tả',
            'cover_media_id' => 'Ảnh sản phẩm',
        ];
    }

    /** @return list<string> */
    public function editableFields(User $user): array
    {
        $roleId = $user->role_id;
        if ($roleId === null) {
            return [];
        }

        $role = $user->role;
        if ($role === null) {
            return [];
        }

        return $this->fieldCache[$roleId] ??= $this->editableFieldsForRole($role);
    }

    /** @return list<string> */
    public function editableFieldsForRole(Role $role): array
    {
        $role->loadMissing('permissions');
        $grantedKeys = $role->permissions->pluck('key')->all();

        return array_values(array_filter(
            array_keys($this->definitions()),
            fn (string $field): bool => in_array($this->permissionKey($field), $grantedKeys, true),
        ));
    }

    /** @param list<string> $fields */
    public function replaceRoleFields(Role $role, array $fields): void
    {
        $definitionKeys = array_keys($this->definitions());
        abort_unless(array_diff($fields, $definitionKeys) === [], 422, 'Danh sách trường không hợp lệ.');

        $allPermissionKeys = array_map(fn (string $field): string => $this->permissionKey($field), $definitionKeys);
        $permissionIds = Permission::query()->whereIn('key', $allPermissionKeys)->pluck('id', 'key');
        abort_unless($permissionIds->count() === count($allPermissionKeys), 500, 'Danh mục quyền trường sản phẩm chưa được cài đặt.');

        $existingOtherIds = $role->permissions()->whereNotIn('permissions.key', $allPermissionKeys)->pluck('permissions.id')->all();
        $newFieldIds = collect($fields)->map(fn (string $field): int => (int) $permissionIds[$this->permissionKey($field)])->all();
        $role->permissions()->sync(array_values(array_unique([...$existingOtherIds, ...$newFieldIds])));
        $role->unsetRelation('permissions');
        unset($this->fieldCache[$role->id]);
    }

    public function permissionKey(string $field): string
    {
        abort_unless(array_key_exists($field, $this->definitions()), 422, 'Trường sản phẩm không có trong danh mục phân quyền.');

        return "product.field.{$field}.update";
    }
}
