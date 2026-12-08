<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_reports', function (Blueprint $table) {
            $table->foreignId('giver_id')->nullable()->constrained('users');
            $table->foreignId('receiver_id')->nullable()->constrained('users');
            $table->foreignId('parent_report_id')->nullable()->constrained('payment_reports');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ lịch sử bàn giao khi quay về phiên bản trước.');
    }
};
