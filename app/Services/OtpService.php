<?php

namespace App\Services;

use App\Models\User;
use App\Services\Otp\OtpChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class OtpService
{
    public const MAX_ATTEMPTS = 5;

    public const TTL_MINUTES = 5;

    public const CHANNELS = ['email'];

    public function __construct(private OtpChannel $channel) {}

    /**
     * Terbitkan kode OTP baru (6 digit) dan kirim lewat kanal. Kode disimpan dalam bentuk hash.
     */
    public function issue(User $user, string $channel = 'email'): void
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('Kanal OTP tidak dikenal.');
        }

        DB::table('otp_verifications')
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->update(['expires_at' => now()->subSecond(), 'updated_at' => now()]);

        $code = (string) random_int(100000, 999999);

        DB::table('otp_verifications')->insert([
            'user_id' => $user->id,
            'channel' => $channel,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'verified_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->channel->send($user, $channel, $code);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'otp.sent',
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['channel' => $channel]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array{ok: bool, error: ?string, attempts_left: int, channel: ?string}
     */
    public function verify(User $user, string $code): array
    {
        $record = DB::table('otp_verifications')
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->orderByDesc('id')
            ->first();

        if (! $record) {
            return ['ok' => false, 'error' => 'Kode OTP belum dikirim. Minta kode baru.', 'attempts_left' => self::MAX_ATTEMPTS, 'channel' => null];
        }

        if (now()->greaterThan($record->expires_at)) {
            return ['ok' => false, 'error' => 'Kode OTP sudah kedaluwarsa. Minta kode baru.', 'attempts_left' => 0, 'channel' => $record->channel];
        }

        if ((int) $record->attempts >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'error' => 'Terlalu banyak percobaan. Minta kode baru.', 'attempts_left' => 0, 'channel' => $record->channel];
        }

        $attempts = (int) $record->attempts + 1;

        if (! Hash::check($code, (string) $record->code_hash)) {
            DB::table('otp_verifications')
                ->where('id', $record->id)
                ->update(['attempts' => $attempts, 'updated_at' => now()]);

            return [
                'ok' => false,
                'error' => 'Kode OTP salah.',
                'attempts_left' => max(0, self::MAX_ATTEMPTS - $attempts),
                'channel' => $record->channel,
            ];
        }

        DB::transaction(function () use ($user, $record, $attempts) {
            DB::table('otp_verifications')
                ->where('id', $record->id)
                ->update(['attempts' => $attempts, 'verified_at' => now(), 'updated_at' => now()]);

            $user->forceFill(['otp_verified_at' => now()])->save();

            DB::table('audit_logs')->insert([
                'user_id' => $user->id,
                'event' => 'otp.verified',
                'ip_address' => request()->ip(),
                'metadata' => json_encode(['channel' => $record->channel]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return ['ok' => true, 'error' => null, 'attempts_left' => self::MAX_ATTEMPTS, 'channel' => $record->channel];
    }

    /**
     * @return array{exists: bool, attempts_left: int, expires_at: ?string, channel: ?string}
     */
    public function activeStatus(User $user): array
    {
        $record = DB::table('otp_verifications')
            ->where('user_id', $user->id)
            ->whereNull('verified_at')
            ->orderByDesc('id')
            ->first();

        $active = $record && now()->lessThanOrEqualTo($record->expires_at) && (int) $record->attempts < self::MAX_ATTEMPTS;

        return [
            'exists' => (bool) $active,
            'attempts_left' => $record ? max(0, self::MAX_ATTEMPTS - (int) $record->attempts) : self::MAX_ATTEMPTS,
            'expires_at' => $record ? (string) $record->expires_at : null,
            'channel' => $record->channel ?? null,
        ];
    }

    public function maskedDestination(User $user): string
    {
        $email = (string) $user->email;
        $at = strpos($email, '@');

        if ($at === false) {
            return '••••••';
        }

        $local = substr($email, 0, $at);
        $domain = substr($email, $at);

        return substr($local, 0, min(2, strlen($local))).'••••'.$domain;
    }
}
