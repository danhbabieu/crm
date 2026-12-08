<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_method', 20)->default('SHIP');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->json('expected_accessories')->nullable();
            $table->json('handed_accessories')->nullable();
        });
        Schema::table('return_events', function (Blueprint $table) {
            $table->json('received_accessories')->nullable();
            $table->json('expected_accessories')->nullable();
            $table->foreignId('handler_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('credit_amount')->nullable();
            $table->unsignedBigInteger('refund_due')->nullable();
        });
        Schema::table('cash_journal', function (Blueprint $table) {
            $table->foreignId('return_event_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ lịch sử hàng hoàn khi quay lui mã ứng dụng.');
    }
};
