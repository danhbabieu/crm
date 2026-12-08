<?php

namespace App\Services;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie as BrowserCookie;

class DeviceAdmission
{
    public const COOKIE = 'crm_device';

    public static function isOpen(bool $lock = false): bool
    {
        $query = DB::table('device_admission_settings')->where('id', 1);
        if ($lock) {
            $query->lockForUpdate();
        }

        return (bool) $query->value('open');
    }

    public static function remember(ApprovedDevice $device): void
    {
        // The web group's EncryptCookies middleware authenticates and encrypts this value.
        Cookie::queue(BrowserCookie::create(self::COOKIE)
            ->withValue((string) $device->getKey())
            ->withExpires(now()->addYear())
            ->withSecure(app()->isProduction() || request()->isSecure())
            ->withHttpOnly(true)
            ->withSameSite(BrowserCookie::SAMESITE_LAX));
    }

    public static function known(Request $request): ?ApprovedDevice
    {
        $id = $request->cookie(self::COOKIE);
        if (! is_string($id) || ! ctype_digit($id)) {
            return null;
        }

        return ApprovedDevice::whereKey($id)->where('status', DeviceStatus::Active)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))->first();
    }

    public static function shell(): Response
    {
        $entry = config('app.spa_entry');
        abort_unless(is_file($entry) && is_readable($entry), 503);
        $mode = self::isOpen() ? 'open' : 'closed';
        $html = str_replace('</head>', '<meta name="crm-admission" content="'.$mode.'"></head>', file_get_contents($entry));

        if (in_array(request()->path(), ['/', 'index.html'], true)) {
            $guard = '<script>(function(){var app=window.matchMedia("(display-mode: standalone)").matches||navigator.standalone===true;var recovery=/(?:first-owner|restore-owner)=/.test(location.hash);if(!app&&!recovery){location.replace("https://nhakho.vn/");}})();</script>';
            $html = str_replace('<head>', '<head>'.$guard, $html);
        }

        return response($html)->header('Cache-Control', 'private, no-store')->header('Vary', 'Cookie');
    }
}
