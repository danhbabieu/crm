<?php

namespace App\Providers;

use App\Models\User;
use App\Services\DeviceAdmission;
use App\Services\DeviceVerificationOptions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GenerateVerificationOptions::class, DeviceVerificationOptions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('passkey-ceremony', static fn (Request $request): array => [
            Limit::perMinute(12)->by('browser:'.$request->session()->getId()),
            Limit::perMinute(90)->by('ip:'.$request->ip()),
        ]);
        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $user, Passkey $passkey): bool {
            $device = DeviceAdmission::known($request);

            return $user instanceof User && $user->is_active
                && ($device ? (int) $device->user_id === (int) $user->id : DeviceAdmission::isOpen());
        });
    }
}
