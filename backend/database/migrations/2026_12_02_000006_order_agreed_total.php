<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('agreed_total')->nullable());
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ tổng tiền đã xác nhận khi quay lui mã ứng dụng.');
    }
};
