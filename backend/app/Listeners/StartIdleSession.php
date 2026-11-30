<?php

namespace App\Listeners;

use App\Services\IdleSessionClock;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

class StartIdleSession
{
    public function handle(Login $event): void
    {
        if ($event->guard === 'web' && ! Auth::guard('web')->viaRemember()) {
            session()->put('member_session_version', (int) $event->user->session_version);
            IdleSessionClock::start();
        }
    }
}
