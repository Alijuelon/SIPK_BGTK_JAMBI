<?php

namespace App\Services\Otp;

use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kanal OTP untuk local/testing: kode dicatat ke log aplikasi, tidak dikirim keluar.
 */
final class LogOtpChannel implements OtpChannel
{
    public function send(User $user, string $channel, string $code): void
    {
        Log::info('otp.sent', [
            'user_id' => $user->id,
            'channel' => $channel,
            'code' => $code,
        ]);

        if (app()->environment('local')) {
            Cache::put('otp.local_code:'.$user->id, $code, now()->addMinutes(OtpService::TTL_MINUTES));
        }
    }
}
