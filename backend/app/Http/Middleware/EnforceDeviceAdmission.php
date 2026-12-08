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
        // Only gate top-level page loads on the public CRM host.
        $navigation = $request->getHost() === 'kho.nhakho.vn'
            && in_array($request->method(), ['GET', 'HEAD'], true)
            && ($request->headers->get('Sec-Fetch-Mode') === 'navigate' || str_contains($request->header('Accept', ''), 'text/html'))
            && ! $request->is('api/*', 'passkeys/*', 'user/*', 'enrollment/*')
            && ! $request->expectsJson();

        if ($navigation) {
            $ua = $request->userAgent() ?? '';
            $appleMobile = preg_match('~\b(iPhone|iPad|iPod)\b~i', $ua) && str_contains($ua, 'AppleWebKit/');
            $safariOrWebClip = preg_match('~\bMobile/[\w.]+(?: Safari/[\d.]+)?$~', $ua)
                && ! preg_match('~CriOS|EdgiOS|FxiOS|OPiOS|DuckDuckGo~i', $ua);
            if (! $appleMobile || ! $safariOrWebClip) {
                return redirect()->away('https://nhakho.vn/')
                    ->header('Cache-Control', 'private, no-store')
                    ->header('Referrer-Policy', 'no-referrer')
                    ->header('Vary', 'User-Agent, Accept, Sec-Fetch-Mode');
            }
        }

        if ($request->is('restore-owner/*') || DeviceAdmission::isOpen()) {
            return $next($request);
        }

        $device = DeviceAdmission::known($request);
        if ($device && ! $request->is('passkeys/first-owner*', 'enrollment', 'enrollment/*') && ! ($request->isMethod('POST') && $request->is('api/devices'))) {
            $request->attributes->set('admitted_device', $device);

            return $next($request);
        }

        $isPage = $request->isMethod('GET') && ! $request->is('api/*', 'passkeys/*', 'user/*', 'enrollment/*') && ! $request->expectsJson();
        $response = $isPage ? redirect()->away('https://nhakho.vn') : response('', 404);

        return $response->header('Cache-Control', 'private, no-store')->header('Vary', 'Cookie');
    }
}
