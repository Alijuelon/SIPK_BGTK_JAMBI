<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class GtkCheckService
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 3600;

    public function __construct(private DapodikService $dapodik) {}

    /**
     * @return array<string, mixed>
     */
    public function check(User $user, string $type, string $identity): array
    {
        $key = $this->rateKey($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return [
                'state' => 'blocked',
                'reason' => 'Terlalu banyak percobaan. Coba lagi setelah '.RateLimiter::availableIn($key).' detik.',
            ];
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $result = $this->dapodik->check($type, $identity);

        $payload = match ($result['state'] ?? 'not_found') {
            'eligible' => [
                'name' => $result['name'] ?? null,
                'school' => $result['school'] ?? null,
                'level' => $result['level'] ?? null,
                'region' => $result['region'] ?? null,
                'gtk_type' => $result['gtk_type'] ?? null,
            ],
            'ineligible', 'outage' => ['reason' => $result['reason'] ?? null],
            default => [],
        };

        $state = (string) ($result['state'] ?? 'not_found');

        DB::table('gtk_checks')->insert([
            'user_id' => $user->id,
            'identity_type' => $type,
            'identity_hash' => hash('sha256', $type.':'.$identity),
            'identity_encrypted' => Crypt::encryptString($identity),
            'status' => $state,
            'result_payload' => json_encode($payload),
            'checked_at' => now(),
            'manual_review_status' => in_array($state, ['not_found', 'outage'], true) ? 'pending' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($state !== 'outage') {
            $user->forceFill(['gtk_check_verified_at' => now()])->save();
        }

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'gtk_check.performed',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'metadata' => json_encode([
                'identity_type' => $type,
                'identity_hash' => hash('sha256', $type.':'.$identity),
                'state' => $state,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $result;
    }

    public function attemptsLeft(User $user): int
    {
        return max(0, self::MAX_ATTEMPTS - RateLimiter::attempts($this->rateKey($user)));
    }

    private function rateKey(User $user): string
    {
        return 'gtk-check:'.$user->getAuthIdentifier();
    }
}
