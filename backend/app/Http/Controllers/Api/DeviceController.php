<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovedDevice;
use App\Services\AuditLogger;
use App\Services\DeviceApprovalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => ApprovedDevice::query()->with('user:id,name,email')->latest()->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        if (! $request->user()->is_active) {
            throw new AuthorizationException('Tài khoản không hoạt động.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'platform' => ['required', 'in:ios,android,web'],
            'fingerprint' => ['required', 'string', 'max:255'],
        ]);

        $device = DB::transaction(function () use ($request, $validated, $auditLogger): ApprovedDevice {
            $device = ApprovedDevice::create([
                'user_id' => $request->user()->id,
                'name' => $validated['name'],
                'platform' => $validated['platform'],
                'status' => DeviceStatus::Pending,
                'fingerprint_hash' => hash_hmac('sha256', $validated['fingerprint'], (string) config('app.key')),
            ]);

            $auditLogger->record($request->user(), 'device.requested', 'approved_device', $device->getKey());

            return $device;
        });

        return response()->json(['data' => $device], JsonResponse::HTTP_CREATED);
    }

    public function current(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_active, 403);
        $fingerprint = $request->header('X-Device-Fingerprint');
        $device = is_string($fingerprint) && $fingerprint !== '' && strlen($fingerprint) <= 255
            ? $request->user()->approvedDevices()->where('fingerprint_hash', hash_hmac('sha256', $fingerprint, (string) config('app.key')))->first()
            : null;

        if (! $device) {
            return response()->json(['message' => 'Chưa có thiết bị đăng ký.'], JsonResponse::HTTP_NOT_FOUND);
        }

        return response()->json(['data' => $device->only(['id', 'name', 'platform', 'status'])])->header('Cache-Control', 'private, no-store');
    }

    public function approve(ApprovedDevice $approvedDevice, Request $request, DeviceApprovalService $service): JsonResponse
    {
        return response()->json(['data' => $service->approve($approvedDevice, $request->user())]);
    }

    public function revoke(ApprovedDevice $approvedDevice, Request $request, DeviceApprovalService $service): JsonResponse
    {
        return response()->json(['data' => $service->revoke($approvedDevice, $request->user())]);
    }
}
