<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MemberDeviceCleanup
{
    public function run(User $member, string $mode, ?User $actor): array
    {
        abort_unless(in_array($mode, ['revoked', 'all'], true), 422);
        return DB::transaction(function () use ($member, $mode, $actor) {
            $member = User::lockForUpdate()->findOrFail($member->id);
            abort_if($member->isOwner(), 403, 'Dùng quy trình riêng cho máy Người làm thuê.');
            $devices = $member->approvedDevices();
            if ($mode === 'revoked') $devices->where('status', DeviceStatus::Revoked);
            $ids = $devices->lockForUpdate()->pluck('id');
            $summary = ['devices' => $ids->count(), 'passkeys' => 0];
            if ($mode === 'all') {
                DB::table('device_enrollment_invitations')->where('user_id', $member->id)
                    ->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
                DB::table('member_enrollments')->whereIn('status',['pending','approved'])
                    ->where(function ($q) use ($member) {
                        $q->where('user_id',$member->id);
                        if ($member->phone) $q->orWhere(fn($row)=>$row->whereNull('user_id')->where('phone',$member->phone));
                    })->update(['status'=>'rejected']);
                $summary['passkeys'] = $member->passkeys()->delete();
                $member->increment('session_version');
                DB::table('sessions')->where('user_id', $member->id)->delete();
                DB::table('push_subscriptions')->where('user_id', $member->id)->delete();
            }
            $member->approvedDevices()->whereIn('id',$ids)->delete();
            app(AuditLogger::class)->record($actor,'member.devices.cleaned','user',$member->id,
                $summary + ['mode'=>$mode,'device_ids'=>$ids->all(),'source'=>$actor ? 'owner_page' : 'operator_cli']);
            return $summary;
        }, 3);
    }
}
