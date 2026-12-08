<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovedDevice;
use App\Services\AuditLogger;
use App\Services\DeviceAdmission;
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
            'data' => ApprovedDevice::query()->with('user:id,name,phone,is_active')->latest()->get(),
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
            abort_unless(DeviceAdmission::isOpen(lock: true), 404);
            $member = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($member->is_active, 403);
            abort_unless(is_string($member->phone) && $member->phone !== '', 409, 'Tài khoản cần được gắn số điện thoại trước khi đăng ký máy.');
            $hash = hash_hmac('sha256', $validated['fingerprint'], (string) config('app.key'));
            $existing = ApprovedDevice::where('fingerprint_hash', $hash)->first();
            if ($existing) {
                abort_unless($existing->user_id === $member->id && $existing->status !== DeviceStatus::Revoked, 403);

                return $existing;
            }
            app(DeviceApprovalService::class)->assertNoOtherPendingRequest($member);
            $device = ApprovedDevice::create([
                'user_id' => $request->user()->id,
                'name' => $validated['name'],
                'platform' => $validated['platform'],
                'status' => DeviceStatus::Pending,
                'fingerprint_hash' => $hash,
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

        if ($device->status === DeviceStatus::Active && DeviceAdmission::isOpen()) {
            DeviceAdmission::remember($device);
        }

        return response()->json(['data' => $device->only(['id', 'name', 'platform', 'status'])])->header('Cache-Control', 'private, no-store');
    }

    public function approve(ApprovedDevice $approvedDevice, Request $request, DeviceApprovalService $service): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);

        $data = $request->validate(['expected_device_id' => ['present', 'nullable', 'integer']]);

        return DB::transaction(function () use ($service, $approvedDevice, $request, $data): JsonResponse {
            DeviceAdmission::isOpen(lock: true);
            $member = $approvedDevice->user()->lockForUpdate()->firstOrFail();
            $service->assertNoOtherPendingRequest($member, $approvedDevice->id);
            $service->checkReplacement($member, $data['expected_device_id']);

            return response()->json(['data' => $service->approve($approvedDevice, $request->user())]);
        });
    }

    public function restore(ApprovedDevice $approvedDevice, Request $request, DeviceApprovalService $service): JsonResponse
    {
        $data = $request->validate(['expected_device_id' => ['present', 'nullable', 'integer']]);

        return DB::transaction(function () use ($service, $approvedDevice, $request, $data): JsonResponse {
            DeviceAdmission::isOpen(lock: true);
            $member = $approvedDevice->user()->lockForUpdate()->firstOrFail();
            $service->assertNoOtherPendingRequest($member, $approvedDevice->id);
            $service->checkReplacement($member, $data['expected_device_id']);

            return response()->json(['data' => $service->restore($approvedDevice, $request->user())]);
        });
    }

    public function revoke(ApprovedDevice $approvedDevice, Request $request, DeviceApprovalService $service): JsonResponse
    {
        return response()->json(['data' => $service->revoke($approvedDevice, $request->user())]);
    }
}
