<?php

namespace Tests;

use App\Models\ApprovedDevice;
use App\Services\DeviceAdmission;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;

abstract class TestCase extends BaseTestCase
{
    public function withDevice(ApprovedDevice $device): static
    {
        return $this->withCredentials()->withCookie(DeviceAdmission::COOKIE, (string) $device->id);
    }

    public function actingAs(Authenticatable $user, $guard = null): static
    {
        $user->refresh();
        $this->startSession();
        Auth::guard($guard)->login($user);
        $this->app['session']->save();

        return parent::actingAs($user, $guard);
    }
}
