<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->with('role:id,key,label')->get(['id', 'name', 'email', 'role_id', 'is_active']),
        ]);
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
        $user->update(['is_active' => $validated['is_active']]);

        if (! $user->is_active) {
            $user->approvedDevices()->update([
                'status' => DeviceStatus::Revoked,
                'revoked_at' => now(),
                'revoked_by' => $request->user()->id,
            ]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $auditLogger->record($request->user(), 'user.status_changed', 'user', $user->getKey(), [
            'is_active' => $user->is_active,
        ]);

        return response()->json(['data' => $user->fresh()]);
    }
}
