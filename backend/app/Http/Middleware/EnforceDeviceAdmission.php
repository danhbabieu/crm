<?php

namespace App\Http\Middleware;

use App\Services\DeviceAdmission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceDeviceAdmission
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('restore-owner/*') || DeviceAdmission::isOpen()) {
            return $next($request);
        }

        $device = DeviceAdmission::known($request);
        if ($device && ! $request->is('passkeys/first-owner*', 'enrollment', 'enrollment/*') && ! ($request->isMethod('POST') && $request->is('api/devices'))) {
            $request->attributes->set('admitted_device', $device);

            return $next($request);
        }

        $isPage = $request->isMethod('GET') && ! $request->is('api/*', 'passkeys/*', 'user/*', 'enrollment/*') && ! $request->expectsJson();
        $response = $isPage ? redirect()->away('https://nhakhoa.vn') : response('', 404);

        return $response->header('Cache-Control', 'private, no-store')->header('Vary', 'Cookie');
    }
}
