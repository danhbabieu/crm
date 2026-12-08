<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PhoneNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->with('role:id,key,label')->get(['id', 'name', 'email', 'phone', 'role_id', 'is_active', 'workflow_denied']),
            'roles' => Role::query()->get(['id', 'key', 'label']),
        ]);
    }

    public function workflowAccess(Request $request, User $user, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->isOwner() && !$user->isOwner(),403);
        $data = $request->validate(['denied'=>'present|array','denied.*'=>'distinct|in:orders.manage,delivery.manage,finance.manage']);
        DB::transaction(function() use ($user,$data,$audit,$request) {
            $user->workflow_denied = array_values($data['denied']);
            $user->save();
            $audit->record($request->user(),'user.workflow_access','user',$user->id,$data);
        });
        return response()->json(['ok'=>true]);
    }

    public function updateRole(User $user, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate(['role_id' => ['required', 'integer', 'exists:roles,id']]);
        $before = $user->role_id;
        $user->update(['role_id' => $validated['role_id']]);

        $auditLogger->record($request->user(), 'user.role_changed', 'user', $user->getKey(), [
            'from_role_id' => $before,
            'to_role_id' => $user->role_id,
        ]);

        return response()->json(['data' => $user->fresh('role')]);
    }

    public function updateStatus(User $user, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        abort_if(! $validated['is_active'] && $request->user()->is($user), 422, 'Không thể khóa tài khoản Người làm thuê đang dùng.');

        DB::transaction(function () use ($user, $request, $validated, $auditLogger): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $user->update(['is_active' => $validated['is_active']]);

            if (! $user->is_active) {
                $user->approvedDevices()->where('status', '!=', DeviceStatus::Revoked)->update([
                    'status' => DeviceStatus::Revoked,
                    'revoked_at' => now(),
                    'revoked_by' => $request->user()->id,
                ]);
                $this->invalidateEnrollments($user);
                $user->increment('session_version');
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $auditLogger->record($request->user(), 'user.status_changed', 'user', $user->id, [
                'is_active' => $user->is_active,
            ]);
        });

        return response()->json(['data' => $user->fresh()]);
    }

    public function updatePhone(User $user, Request $request, PhoneNormalizer $normalizer, AuditLogger $audit): JsonResponse
    {
        $input = $request->validate(['phone' => ['required', 'string', 'max:32', 'regex:/^[+0-9().\s-]+$/']]);
        try {
            $phone = $normalizer->normalize($input['phone']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => 'Số điện thoại không hợp lệ.']);
        }

        try {
            DB::transaction(function () use ($user, $request, $phone, $audit): void {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($user->phone === $phone) {
                    return;
                }

                abort_if($user->phone !== null, 409, 'Số điện thoại đã gắn với tài khoản và không thể thay đổi.');
                $user->forceFill(['phone' => $phone])->save();
                $audit->record($request->user(), 'user.phone_assigned', 'user', $user->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['phone' => 'Số điện thoại đã thuộc về thành viên khác.']);
        }

        return response()->json(['data' => $user->fresh()]);
    }

    private function invalidateEnrollments(User $user): void
    {
        DB::table('member_enrollments')->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])->update(['status' => 'rejected']);
    }
}
