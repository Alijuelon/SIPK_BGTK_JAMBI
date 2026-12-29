<?php

namespace App\Services\Otp;

use App\Models\User;

interface OtpChannel
{
    /**
     * Kirim kode OTP ke pengguna melalui kanal yang dipilih.
     *
     * @throws \RuntimeException bila kanal tidak tersedia/gagal.
     */
    public function send(User $user, string $channel, string $code): void;
}
