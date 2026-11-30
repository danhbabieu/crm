<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 16)->nullable()->unique();
            $table->unsignedBigInteger('session_version')->default(0);
        });
        Schema::create('member_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 16)->index();
            $table->string('name');
            $table->string('device_name', 120);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('confirmation_code', 8);
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_enrollments');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'session_version']);
        });
    }
};
