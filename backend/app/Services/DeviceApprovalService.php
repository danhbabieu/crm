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
        return $this->activate($device, $actor, false);
    }

    public function restore(ApprovedDevice $device, User $actor): ApprovedDevice
    {
        return $this->activate($device, $actor, true);
    }

    private function activate(ApprovedDevice $device, User $actor, bool $restoring): ApprovedDevice
    {
        $this->ensurePermission($actor, 'devices.approve');

        return DB::transaction(function () use ($device, $actor, $restoring): ApprovedDevice {
            $member = User::query()->lockForUpdate()->findOrFail($device->user_id);
            if (! $member->is_active) {
                throw new AuthorizationException('Mở khóa thành viên trước khi duyệt máy.');
            }
            $device = ApprovedDevice::query()->lockForUpdate()->findOrFail($device->getKey());

            if ($restoring !== ($device->status === DeviceStatus::Revoked)) {
                throw new AuthorizationException('Trạng thái thiết bị đã thay đổi.');
            }

            if ($device->status === DeviceStatus::Active) {
                return $device;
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

            User::whereKey($device->user_id)->increment('session_version');
            DB::table('sessions')->where('user_id', $device->user_id)->delete();
            if ($restoring) {
                DB::table('member_enrollments')->where('user_id', $device->user_id)
                    ->whereIn('status', ['pending', 'approved'])->update(['status' => 'rejected']);
            }
            $this->auditLogger->record($actor, $restoring ? 'device.restored' : 'device.approved', 'approved_device', $device->getKey());
            $this->notifications->deviceApproved($device->fresh(['user']));

            return $device->fresh();
        });
    }

    public function revoke(ApprovedDevice $device, User $actor): ApprovedDevice
    {
        $this->ensurePermission($actor, 'devices.revoke');

        return DB::transaction(function () use ($device, $actor): ApprovedDevice {
            User::query()->lockForUpdate()->findOrFail($device->user_id);
            $device = ApprovedDevice::query()->lockForUpdate()->findOrFail($device->getKey());

            if ($device->status === DeviceStatus::Revoked) {
                return $device;
            }

            $device->update([
                'status' => DeviceStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $actor->getKey(),
            ]);

            User::whereKey($device->user_id)->increment('session_version');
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
