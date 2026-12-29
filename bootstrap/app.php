<?php

use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureGtkChecked;
use App\Http\Middleware\EnsureMandatoryTwoFactor;
use App\Http\Middleware\EnsureOtpVerified;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordActionAlert;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);
        $middleware->alias(['active' => EnsureActive::class, 'otp.verified' => EnsureOtpVerified::class, 'gtk.checked' => EnsureGtkChecked::class, 'role' => EnsureRole::class, '2fa.required' => EnsureMandatoryTwoFactor::class]);

        $middleware->web(append: [
            EnsurePasswordChanged::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            RecordActionAlert::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }

            if (! $exception instanceof HttpExceptionInterface) {
                return null;
            }

            $status = $exception->getStatusCode();
            $messages = [
                403 => 'Akses ditolak',
                404 => 'Halaman tidak ditemukan',
                409 => $exception->getMessage() ?: 'Konflik status data',
                419 => 'Sesi berakhir',
                422 => $exception->getMessage() ?: 'Permintaan tidak valid',
                429 => 'Terlalu banyak percobaan',
                500 => 'Terjadi kesalahan server',
                503 => 'Layanan sedang tidak tersedia',
            ];
            $status = array_key_exists($status, $messages) ? $status : 500;

            // Aksi yang ditolak dari halaman aplikasi tampil sebagai pop up, bukan halaman error.
            if ($request->hasHeader('X-Inertia') && ! $request->isMethodSafe() && in_array($status, [403, 409, 422], true)) {
                $message = $exception->getMessage() ?: $messages[$status];
                Inertia::flash('alert', ['title' => $status === 403 ? 'Akses ditolak' : 'Aksi belum dapat diproses', 'message' => $message]);

                return redirect()->back(303)->withErrors(['action' => $message]);
            }

            return Inertia::render('Error', ['status' => $status, 'message' => $messages[$status]])->toResponse($request)->setStatusCode($status);
        });
    })->create();
