<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->json('workflow_denied')->nullable());
        Schema::table('orders', function (Blueprint $t) {
            $t->timestamp('zero_due_verified_at')->nullable();
            $t->string('board_stage', 20)->nullable()->index();
        });
        Schema::create('cash_accounts', function (Blueprint $t) {
            $t->string('code', 12)->primary();
            $t->timestamp('opened_at')->nullable();
        });
        DB::table('cash_accounts')->insert([['code' => 'CASH'], ['code' => 'BANK']]);
        Schema::create('payment_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('actor_id')->constrained('users');
            $t->string('account', 12);
            $t->bigInteger('amount');
            $t->uuid('request_key')->unique();
            $t->string('status', 16)->default('PENDING');
            $t->timestamps();
        });
        Schema::create('cash_journal', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->foreignId('actor_id')->constrained('users');
            $t->foreignId('order_id')->nullable()->constrained();
            $t->foreignId('report_id')->nullable()->unique()->constrained('payment_reports');
            $t->foreignId('reverses_id')->nullable()->unique()->constrained('cash_journal');
            $t->string('kind', 16);
            $t->string('account', 12);
            $t->string('other_account', 12)->nullable();
            $t->bigInteger('amount');
            $t->string('memo');
            $t->date('booked_on')->index();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ schema sổ quỹ khi rollback ứng dụng.');
    }
};
