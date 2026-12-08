<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->json('accessories')->nullable());
        Schema::create('maintenance_payout_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('event_id')->unique()->constrained('maintenance_events');
            $t->foreignId('journal_id')->constrained('cash_journal');
            $t->unsignedBigInteger('amount');
        });
        foreach (['accessories' => 'Phụ kiện', 'lot_id' => 'Lô hàng'] as $field => $label) {
            $id = DB::table('permissions')->insertGetId(['key' => "product.field.{$field}.update", 'label' => "Sửa sản phẩm · {$label}", 'created_at' => now(), 'updated_at' => now()]);
            foreach (DB::table('roles')->whereIn('key', ['ACCOUNTANT', 'OWNER'])->pluck('id') as $roleId) {
                DB::table('role_permission')->insert(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ lịch sử chi trả khi rollback ứng dụng.');
    }
};
