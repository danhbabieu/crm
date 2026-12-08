<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEVICE_INDEX = 'approved_devices_one_active_per_user';

    public function up(): void
    {
        if (! Schema::hasColumn('member_enrollments', 'expected_device_id')) {
            Schema::table('member_enrollments', function (Blueprint $table): void {
                $table->unsignedBigInteger('expected_device_id')->nullable();
            });
        }

        $this->dropActiveDeviceIndex();
        $this->reconcileActiveDevices();
        $this->reconcilePendingDevices();
        $this->reconcileEnrollments();
        $this->reconcileCrossPendingRequests();

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('approved_devices', function (Blueprint $table): void {
                if (Schema::hasColumn('approved_devices', 'active_marker')) {
                    $table->dropColumn('active_marker');
                }
                if (Schema::hasColumn('approved_devices', 'owner_parallel')) {
                    $table->dropColumn('owner_parallel');
                }
            });

            Schema::table('approved_devices', function (Blueprint $table): void {
                $table->unsignedTinyInteger('active_marker')->nullable()
                    ->virtualAs("CASE WHEN status = 'ACTIVE' THEN 1 ELSE NULL END");
                $table->unique(['user_id', 'active_marker'], self::DEVICE_INDEX);
            });

            return;
        }

        if (Schema::hasColumn('approved_devices', 'owner_parallel')) {
            Schema::table('approved_devices', function (Blueprint $table): void {
                $table->dropColumn('owner_parallel');
            });
        }
        DB::statement('CREATE UNIQUE INDEX '.self::DEVICE_INDEX." ON approved_devices (user_id) WHERE status = 'ACTIVE'");
    }

    public function down(): void
    {
        $this->dropActiveDeviceIndex();

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('approved_devices', function (Blueprint $table): void {
                if (Schema::hasColumn('approved_devices', 'active_marker')) {
                    $table->dropColumn('active_marker');
                }
                if (! Schema::hasColumn('approved_devices', 'owner_parallel')) {
                    $table->boolean('owner_parallel')->default(false);
                }
            });
            Schema::table('approved_devices', function (Blueprint $table): void {
                $table->unsignedTinyInteger('active_marker')->nullable()
                    ->virtualAs("CASE WHEN status = 'ACTIVE' AND owner_parallel = 0 THEN 1 ELSE NULL END");
                $table->unique(['user_id', 'active_marker'], self::DEVICE_INDEX);
            });
        } else {
            if (! Schema::hasColumn('approved_devices', 'owner_parallel')) {
                Schema::table('approved_devices', function (Blueprint $table): void {
                    $table->boolean('owner_parallel')->default(false);
                });
            }
            DB::statement('CREATE UNIQUE INDEX '.self::DEVICE_INDEX." ON approved_devices (user_id) WHERE status = 'ACTIVE' AND owner_parallel = false");
        }

        if (Schema::hasColumn('member_enrollments', 'expected_device_id')) {
            Schema::table('member_enrollments', function (Blueprint $table): void {
                $table->dropColumn('expected_device_id');
            });
        }
    }

    private function dropActiveDeviceIndex(): void
    {
        if (! Schema::hasIndex('approved_devices', self::DEVICE_INDEX)) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            && ! Schema::hasIndex('approved_devices', 'approved_devices_user_id_index')) {
            Schema::table('approved_devices', function (Blueprint $table): void {
                $table->index('user_id', 'approved_devices_user_id_index');
            });
        }

        Schema::table('approved_devices', function (Blueprint $table): void {
            $table->dropUnique(self::DEVICE_INDEX);
        });
    }

    private function reconcileActiveDevices(): void
    {
        $activeByUser = DB::table('approved_devices')->where('status', 'ACTIVE')
            ->orderBy('user_id')->orderByDesc('last_seen_at')->orderByDesc('approved_at')->orderByDesc('id')
            ->get(['id', 'user_id'])->groupBy('user_id');

        foreach ($activeByUser as $devices) {
            if ($devices->count() < 2) {
                continue;
            }

            $keep = $devices->first();
            foreach ($devices->skip(1) as $device) {
                $this->revokeForMigration((int) $device->id, (int) $keep->id, 'duplicate_active_device');
            }
        }
    }

    private function reconcilePendingDevices(): void
    {
        $pendingByUser = DB::table('approved_devices')->where('status', 'PENDING')
            ->orderBy('user_id')->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'user_id'])->groupBy('user_id');

        foreach ($pendingByUser as $devices) {
            foreach ($devices->skip(1) as $device) {
                $this->revokeForMigration((int) $device->id, (int) $devices->first()->id, 'superseded_pending_device');
            }
        }
    }

    private function reconcileEnrollments(): void
    {
        $requestsByPhone = DB::table('member_enrollments')->whereIn('status', ['pending', 'approved'])
            ->where('expires_at', '>', now())->orderBy('phone')->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'phone'])->groupBy('phone');

        foreach ($requestsByPhone as $requests) {
            foreach ($requests->skip(1) as $request) {
                DB::table('member_enrollments')->where('id', $request->id)->update([
                    'status' => 'rejected',
                    'updated_at' => now(),
                ]);
                $this->recordMigrationAudit('enrollment.rejected', 'member_enrollment', (int) $request->id, [
                    'reason' => 'superseded_by_newer_phone_request',
                    'kept_request_id' => (int) $requests->first()->id,
                ]);
            }
        }
    }

    private function reconcileCrossPendingRequests(): void
    {
        $requests = collect();
        DB::table('approved_devices')->where('status', 'PENDING')->get(['id', 'user_id', 'created_at'])
            ->each(function (object $device) use ($requests): void {
                $requests->push((object) [
                    'type' => 'device', 'id' => (int) $device->id, 'user_id' => (int) $device->user_id,
                    'created_at' => $device->created_at,
                ]);
            });
        DB::table('member_enrollments')->whereIn('status', ['pending', 'approved'])
            ->where('expires_at', '>', now())->get(['id', 'user_id', 'phone', 'created_at'])
            ->each(function (object $enrollment) use ($requests): void {
                $userId = $enrollment->user_id ?? DB::table('users')->where('phone', $enrollment->phone)->value('id');
                if ($userId === null) {
                    return;
                }

                $requests->push((object) [
                    'type' => 'enrollment', 'id' => (int) $enrollment->id, 'user_id' => (int) $userId,
                    'created_at' => $enrollment->created_at,
                ]);
            });

        foreach ($requests->groupBy('user_id') as $userRequests) {
            if ($userRequests->count() < 2) {
                continue;
            }

            $ordered = $userRequests->sort(function (object $left, object $right): int {
                $date = strcmp((string) $right->created_at, (string) $left->created_at);

                return $date !== 0 ? $date : $right->id <=> $left->id;
            })->values();
            $keep = $ordered->first();
            foreach ($ordered->skip(1) as $request) {
                if ($request->type === 'device') {
                    $this->revokeForMigration($request->id, $keep->id, 'superseded_by_newer_device_request');
                } else {
                    DB::table('member_enrollments')->where('id', $request->id)->update([
                        'status' => 'rejected', 'updated_at' => now(),
                    ]);
                    $this->recordMigrationAudit('enrollment.rejected', 'member_enrollment', $request->id, [
                        'reason' => 'superseded_by_newer_device_request',
                        'kept_request_id' => $keep->id,
                    ]);
                }
            }
        }
    }

    private function revokeForMigration(int $deviceId, int $keptDeviceId, string $reason): void
    {
        DB::table('approved_devices')->where('id', $deviceId)->update([
            'status' => 'REVOKED',
            'revoked_at' => now(),
            'revoked_by' => null,
            'updated_at' => now(),
        ]);
        $this->recordMigrationAudit('device.revoked', 'approved_device', $deviceId, [
            'reason' => $reason,
            'kept_device_id' => $keptDeviceId,
        ]);
    }

    /** @param array<string, int|string> $metadata */
    private function recordMigrationAudit(string $action, string $entityType, int $entityId, array $metadata): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        DB::table('audit_logs')->insert([
            'actor_id' => null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }
};
