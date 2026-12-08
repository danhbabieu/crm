<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->change();
            $table->string('customer_name_snapshot')->nullable()->change();
            $table->string('customer_phone_snapshot')->nullable()->change();
            $table->decimal('cod_amount', 15, 2)->nullable();
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->decimal('sale_price', 15, 2)->nullable()->change());
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ schema khi rollback mã để bảo toàn các đơn có thông tin tùy chọn.');
    }
};
