<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var array<string, string> */
    private array $fields = [
        'name' => 'Tên sản phẩm',
        'dimensions' => 'Kích thước',
        'rod_count' => 'Số côn',
        'hammer_count' => 'Số búa',
        'group' => 'Nhóm sản phẩm',
        'type' => 'Thể loại chi tiết',
        'description' => 'Mô tả',
        'cover_media_id' => 'Ảnh sản phẩm',
    ];

    public function up(): void
    {
        $roleIds = [];
        foreach (['OWNER' => 'Chủ', 'ACCOUNTANT' => 'Kế toán'] as $key => $label) {
            $roleId = DB::table('roles')->where('key', $key)->value('id');
            if ($roleId === null) {
                $roleId = DB::table('roles')->insertGetId(['key' => $key, 'label' => $label, 'created_at' => now(), 'updated_at' => now()]);
            }
            $roleIds[$key] = (int) $roleId;
        }

        foreach ($this->fields as $field => $label) {
            $key = "product.field.{$field}.update";
            $permissionId = DB::table('permissions')->where('key', $key)->value('id');
            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId(['key' => $key, 'label' => "Sửa sản phẩm · {$label}", 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('permissions')->where('id', $permissionId)->update(['label' => "Sửa sản phẩm · {$label}", 'updated_at' => now()]);
            }

            foreach ($roleIds as $roleId) {
                DB::table('role_permission')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    public function down(): void
    {
        $keys = array_map(fn (string $field): string => "product.field.{$field}.update", array_keys($this->fields));
        $permissionIds = DB::table('permissions')->whereIn('key', $keys)->pluck('id');
        DB::table('role_permission')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
