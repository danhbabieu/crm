<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('push_subscriptions','approved_device_id')) {
            Schema::table('push_subscriptions', fn(Blueprint $t)=>$t->foreignId('approved_device_id')->nullable()->constrained('approved_devices')->cascadeOnDelete());
        }
    }
    public function down(): void
    {
        throw new RuntimeException('Giữ liên kết thiết bị đã duyệt khi rollback ứng dụng.');
    }
};
