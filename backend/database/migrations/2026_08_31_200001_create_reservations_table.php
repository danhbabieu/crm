<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('status', 30)->default('ACTIVE');
            $table->boolean('is_active')->default(true);
            $table->timestamp('reserved_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'status']);
        });

        $predicate = DB::getDriverName() === 'pgsql' ? 'is_active = true' : 'is_active = 1';
        DB::statement("CREATE UNIQUE INDEX reservations_one_active_product ON reservations (product_id) WHERE {$predicate}");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
