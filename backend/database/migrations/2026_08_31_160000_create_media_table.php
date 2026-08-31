<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('disk', 40);
            $table->string('entity_type', 80);
            $table->string('entity_id', 100);
            $table->string('collection', 80)->default('default');
            $table->string('detail_path');
            $table->string('thumbnail_path');
            $table->string('mime_type', 80);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedInteger('thumbnail_width');
            $table->unsignedInteger('thumbnail_height');
            $table->unsignedBigInteger('detail_size_bytes');
            $table->unsignedBigInteger('thumbnail_size_bytes');
            $table->string('original_filename')->nullable();
            $table->string('sha256', 64);
            $table->timestamps();

            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
