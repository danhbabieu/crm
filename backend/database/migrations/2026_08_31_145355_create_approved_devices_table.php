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
        Schema::create('approved_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('platform')->default('ios');
            $table->string('status')->index();
            $table->string('fingerprint_hash')->nullable()->unique();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('approved_devices', function (Blueprint $table): void {
                $table->unsignedTinyInteger('active_marker')->nullable()->virtualAs("CASE WHEN status = 'ACTIVE' THEN 1 ELSE NULL END");
                $table->unique(['user_id', 'active_marker'], 'approved_devices_one_active_per_user');
            });
        } elseif (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX approved_devices_one_active_per_user ON approved_devices (user_id) WHERE status = 'ACTIVE'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS approved_devices_one_active_per_user');
        }

        Schema::dropIfExists('approved_devices');
    }
};
