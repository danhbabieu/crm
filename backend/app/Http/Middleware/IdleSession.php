<?php

namespace App\Http\Middleware;

use App\Services\IdleSessionClock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IdleSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return $next($request);
        }

        $id = $request->session()->get('idle_session_id');
        if ($request->session()->get('member_session_version') !== (int) $request->user()->session_version
            || ! is_string($id) || Auth::guard('web')->viaRemember() || IdleSessionClock::remaining($id) === 0) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->isMethod('GET') && $request->is('/', 'index.html') && ! $request->expectsJson()) {
                return $next($request);
            }

            return response()->json(['message' => 'Phiên đăng nhập đã hết hạn.'], 401)
                ->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
