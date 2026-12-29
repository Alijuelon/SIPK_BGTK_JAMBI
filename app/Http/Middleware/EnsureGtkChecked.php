<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGtkChecked
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) $request->user()?->gtk_check_verified_at, 403, 'Selesaikan cek NUPTK/NIK terlebih dahulu.');

        return $next($request);
    }
}
