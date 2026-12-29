<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureOtpVerified
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->otp_verified_at, 403);

        return $next($request);
    }
}
