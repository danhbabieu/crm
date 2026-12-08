<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->text('body');
            $t->timestamps();
            $t->index(['product_id', 'id']);
        });
        Schema::table('reservations', fn (Blueprint $t) => $t->timestamp('expires_at')->nullable()->index());
        Schema::create('product_number_series', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('last_number');
        });
        $max = 0;
        foreach (DB::table('products')->pluck('code') as $code) {
            if (ctype_digit((string) $code)) {
                $max = max($max, (int) $code);
            }
        }
        DB::table('product_number_series')->insert(['id' => 1, 'last_number' => $max]);
    }

    public function down(): void
    {
        Schema::dropIfExists('product_number_series');
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn('expires_at'));
        Schema::dropIfExists('product_comments');
    }
};
