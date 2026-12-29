<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    /** @var array<int, string> */
    private const ALLOWED_PREFIXES = [
        'ganti-kata-sandi',
        'logout',
        'login',
        'two-factor-challenge',
        'two-factor',
        'user/two-factor',
        'user/confirmed-two-factor-authentication',
        'settings/security',
        'settings/password',
        'forgot-password',
        'reset-password',
        'verifikasi-otp',
        'up',
        'api/health',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if ($request->is($prefix) || $request->is($prefix.'/*')) {
                return $next($request);
            }
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            abort(403, 'Kata sandi wajib diganti terlebih dahulu.');
        }

        return redirect()->route('password.change');
    }
}
