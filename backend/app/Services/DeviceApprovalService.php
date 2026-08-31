<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeviceApprovalService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly NotificationRouter $notifications,
    ) {}

    public function approve(ApprovedDevice $device, User $actor): ApprovedDevice
    {
        $this->ensurePermission($actor, 'devices.approve');

        return DB::transaction(function () use ($device, $actor): ApprovedDevice {
            $device = ApprovedDevice::query()->lockForUpdate()->findOrFail($device->getKey());

            if ($device->status === DeviceStatus::Revoked) {
                throw new AuthorizationException('Thiết bị đã bị thu hồi.');
            }

            ApprovedDevice::query()
                ->where('user_id', $device->user_id)
                ->where('status', DeviceStatus::Active)
                ->where('id', '!=', $device->getKey())
                ->lockForUpdate()
                ->get()
                ->each(function (ApprovedDevice $oldDevice) use ($actor): void {
                    $oldDevice->update([
                        'status' => DeviceStatus::Revoked,
                        'revoked_at' => now(),
                        'revoked_by' => $actor->getKey(),
                    ]);

                    $this->auditLogger->record($actor, 'device.revoked', 'approved_device', $oldDevice->getKey(), [
                        'reason' => 'replaced_by_new_device',
                    ]);
                    $this->notifications->deviceRevoked($oldDevice->fresh(['user']));
                });

            $device->update([
                'status' => DeviceStatus::Active,
                'approved_at' => now(),
                'approved_by' => $actor->getKey(),
                'revoked_at' => null,
                'revoked_by' => null,
            ]);

            DB::table('sessions')->where('user_id', $device->user_id)->delete();
            $this->auditLogger->record($actor, 'device.approved', 'approved_device', $device->getKey());
            $this->notifications->deviceApproved($device->fresh(['user']));

            return $device->fresh();
        });
    }

    public function revoke(ApprovedDevice $device, User $actor): ApprovedDevice
    {
        $this->ensurePermission($actor, 'devices.revoke');

        return DB::transaction(function () use ($device, $actor): ApprovedDevice {
            $device = ApprovedDevice::query()->lockForUpdate()->findOrFail($device->getKey());

            if ($device->status === DeviceStatus::Revoked) {
                return $device;
            }

            $device->update([
                'status' => DeviceStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $actor->getKey(),
            ]);

            DB::table('sessions')->where('user_id', $device->user_id)->delete();
            $this->auditLogger->record($actor, 'device.revoked', 'approved_device', $device->getKey());
            $this->notifications->deviceRevoked($device->fresh(['user']));

            return $device->fresh();
        });
    }

    private function ensurePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('Bạn không có quyền quản lý thiết bị.');
        }
    }
}
