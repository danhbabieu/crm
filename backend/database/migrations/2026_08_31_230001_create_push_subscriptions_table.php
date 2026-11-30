<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->text('endpoint')->collation('utf8mb4_bin');
                $table->char('endpoint_digest', 64)->virtualAs('SHA2(endpoint, 256)')->unique();
            } else {
                $table->text('endpoint')->unique();
            }
            $table->text('public_key');
            $table->text('auth_token');
            $table->string('content_encoding', 40)->default('aes128gcm');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
