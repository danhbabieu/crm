<?php

namespace App\Http\Middleware;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return new JsonResponse(['message' => 'Tài khoản không hoạt động.'], Response::HTTP_FORBIDDEN);
        }

        $deviceId = $request->header('X-Device-Id');
        $device = $deviceId === null ? null : ApprovedDevice::query()
            ->whereKey($deviceId)
            ->where('user_id', $user->id)
            ->where('status', DeviceStatus::Active)
            ->first();

        if (! $device) {
            return new JsonResponse(['message' => 'Thiết bị chưa được phê duyệt hoặc đã bị thu hồi.'], Response::HTTP_FORBIDDEN);
        }

        $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        $request->attributes->set('approved_device', $device);

        return $next($request);
    }
}
