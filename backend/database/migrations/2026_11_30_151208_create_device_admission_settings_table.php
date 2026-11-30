<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('device_admission_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('open');
        });
        DB::table('device_admission_settings')->insert(['id' => 1, 'open' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_admission_settings');
    }
};
