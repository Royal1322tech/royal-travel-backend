<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentB2BSession
{
    private const SESSION_KEY = 'b2b_password_session_version';

    public static function stamp(Login $event): void
    {
        $request = request();

        if ($event->guard === 'web' && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $event->user->b2b_session_version);
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $version = $guard->user()?->b2b_session_version;

        if ($version !== null && $request->session()->get(self::SESSION_KEY) !== $version) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
