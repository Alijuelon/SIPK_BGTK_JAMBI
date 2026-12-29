<?php

namespace App\Services;

use App\Models\ClassSession;
use Illuminate\Contracts\Encryption\DecryptException;

class QrTokenService
{
    public function interval(ClassSession $session): int
    {
        return max(5, (int) ($session->qr_interval_seconds ?: config('learning.attendance.qr_interval_seconds', 30)));
    }

    public function slot(ClassSession $session, ?int $timestamp = null): int
    {
        return (int) floor(($timestamp ?? now()->timestamp) / $this->interval($session));
    }

    public function secondsRemaining(ClassSession $session, ?int $timestamp = null): int
    {
        $interval = $this->interval($session);
        $now = $timestamp ?? now()->timestamp;

        return $interval - ($now % $interval);
    }

    private function secret(ClassSession $session): string
    {
        try {
            return (string) $session->qr_secret_encrypted;
        } catch (DecryptException) {
            return (string) $session->getRawOriginal('qr_secret_encrypted');
        }
    }

    public function token(ClassSession $session, ?int $slot = null): string
    {
        $slot ??= $this->slot($session);

        return hash_hmac('sha256', $session->id.':'.$slot, $this->secret($session));
    }

    public function valid(ClassSession $session, string $token): bool
    {
        $slot = $this->slot($session);

        return hash_equals($this->token($session, $slot), $token)
            || hash_equals($this->token($session, $slot - 1), $token);
    }

    public function open(ClassSession $session): bool
    {
        $before = (int) ($session->qr_open_before_minutes ?? config('learning.attendance.open_before_minutes', 15));

        return now()->between(
            $session->starts_at->copy()->subMinutes($before),
            $session->ends_at,
        );
    }
}
