<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('CONFIRMED');
            $table->string('customer_name_snapshot');
            $table->string('customer_phone_snapshot');
            $table->json('customer_address_snapshot')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();
            $table->index(['seller_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
