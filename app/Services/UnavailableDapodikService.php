<?php

namespace App\Services;

/**
 * Adapter fail-closed untuk lingkungan non local/testing saat integrasi Dapodik belum dikonfigurasi.
 */
final class UnavailableDapodikService implements DapodikService
{
    /** @return array<string, mixed> */
    public function check(string $type, string $identity): array
    {
        return [
            'state' => 'outage',
            'reason' => 'Layanan Dapodik belum dikonfigurasi pada lingkungan ini. Silakan tempuh pemeriksaan manual.',
        ];
    }
}
