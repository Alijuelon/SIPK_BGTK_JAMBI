<?php

namespace App\Http\Middleware;

use App\Services\SystemSettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMandatoryTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $enforced = app()->environment('production') || (bool) SystemSettingService::get('enforce_2fa', config('sipk.enforce_2fa', true));

        if (! $enforced) {
            return $next($request);
        }

        $user = $request->user();
        $roles = SystemSettingService::getJson('two_factor_roles', (array) config('sipk.two_factor_roles', []));

        if ($user && $user->roles()->whereIn('role', $roles)->exists() && is_null($user->two_factor_confirmed_at)) {
            if ($request->expectsJson() || $request->is('api/*') || ! $request->isMethod('GET')) {
                abort(403, '2FA wajib diaktifkan.');
            }

            return redirect()->route('security.edit')->with('status', 'Wajib mengaktifkan autentikasi dua faktor sebelum melanjutkan.');
        }

        return $next($request);
    }
}
