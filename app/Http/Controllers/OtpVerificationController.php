<?php

namespace App\Http\Controllers;

use App\Services\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

final class OtpVerificationController extends Controller
{
    public function show(Request $request, OtpService $otp): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->otp_verified_at !== null) {
            return redirect()->route('cek-gtk');
        }

        $status = $otp->activeStatus($user);
        $sendError = null;

        if (! $status['exists']) {
            try {
                $otp->issue($user, 'email');
                $status = $otp->activeStatus($user);
            } catch (\RuntimeException $e) {
                $sendError = $e->getMessage();
            }
        }

        return Inertia::render('auth/Otp', [
            'destination' => $otp->maskedDestination($user),
            'attemptsLeft' => $status['attempts_left'],
            'verified' => false,
            'channel' => 'email',
            'status' => $request->session()->get('status'),
            'sendError' => $sendError,
            'debugCode' => app()->environment('local') ? Cache::get('otp.local_code:'.$user->id) : null,
        ]);
    }

    public function verify(Request $request, OtpService $otp): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'digits:6']]);

        $result = $otp->verify($request->user(), $validated['code']);

        if (! $result['ok']) {
            return back()->withErrors(['code' => (string) $result['error']]);
        }

        return redirect()->intended(route('cek-gtk'));
    }

    public function resend(Request $request, OtpService $otp): RedirectResponse
    {
        $validated = $request->validate(['channel' => ['nullable', 'in:email']]);
        $channel = $validated['channel'] ?? 'email';

        $key = 'otp-resend:'.$request->user()->getAuthIdentifier().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->withErrors(['resend' => 'Terlalu banyak permintaan. Coba lagi nanti.']);
        }

        RateLimiter::hit($key, 60);

        try {
            $otp->issue($request->user(), $channel);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['resend' => $e->getMessage()]);
        }

        return back()->with('status', 'Kode OTP baru telah dikirim.');
    }
}
