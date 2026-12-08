<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('owner_handovers',fn(Blueprint $t)=>$t->string('account',12)->nullable());
        Schema::create('owner_handover_receipts',function(Blueprint $t){
            $t->id(); $t->foreignId('owner_handover_id')->constrained();
            $t->foreignId('journal_id')->constrained('cash_journal');
            $t->unsignedBigInteger('active_journal_id')->nullable()->unique();
        });
        Schema::create('cash_counts',function(Blueprint $t){
            $t->id(); $t->string('account',12); $t->date('booked_on'); $t->bigInteger('expected'); $t->bigInteger('actual');
            $t->bigInteger('difference'); $t->string('memo')->nullable(); $t->foreignId('actor_id')->constrained('users');
            $t->uuid('request_key')->unique(); $t->timestamps();
        });
    }
    public function down():void {throw new RuntimeException('Giữ lịch sử quỹ.');}
};
