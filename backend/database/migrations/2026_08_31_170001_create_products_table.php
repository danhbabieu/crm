<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->foreignId('source_seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code')->unique();
            $table->string('code_normalized')->unique();
            $table->string('name');
            $table->string('group', 40);
            $table->string('type')->nullable();
            $table->string('brand')->nullable();
            $table->json('keywords')->nullable();
            $table->json('aliases')->nullable();
            $table->unsignedSmallInteger('rod_count')->nullable();
            $table->unsignedSmallInteger('hammer_count')->nullable();
            $table->json('dimensions')->nullable();
            $table->json('attributes')->nullable();
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('purchase_price', 15, 2)->nullable();
            $table->decimal('collection_price', 15, 2)->nullable();
            $table->decimal('listing_price', 15, 2)->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('status', 30)->default('AVAILABLE');
            $table->string('body_status', 30)->default('CHUA_SPA');
            $table->string('movement_status', 30)->default('CHUA_BAO_DUONG');
            $table->foreignUuid('cover_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('search_document');
            $table->timestamps();

            $table->index(['status', 'group']);
            // The token search uses leading wildcards, so an InnoDB prefix index cannot accelerate it.
            if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->index('search_document');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
