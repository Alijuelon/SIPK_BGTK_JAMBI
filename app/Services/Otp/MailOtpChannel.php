<?php

namespace App\Services\Otp;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Kanal OTP produksi. WhatsApp belum dikonfigurasi sampai kredensial tersedia (D4).
 */
final class MailOtpChannel implements OtpChannel
{
    public function send(User $user, string $channel, string $code): void
    {
        if ($channel !== 'email') {
            throw new RuntimeException('Kanal '.$channel.' belum dikonfigurasi pada lingkungan ini.');
        }

        try {
            Mail::raw(
                'Kode verifikasi OTP SIPK BGTK Anda: '.$code.'. Berlaku 5 menit. Jangan berikan kode ini kepada siapa pun.',
                function ($message) use ($user) {
                    $message->to($user->email)->subject('Kode Verifikasi OTP SIPK BGTK');
                },
            );
        } catch (\Throwable $e) {
            throw new RuntimeException('Kode OTP gagal dikirim melalui email. Coba lagi nanti.', 0, $e);
        }
    }
}
