<?php

namespace App\Services;

final class MockDapodikService implements DapodikService
{
    public function check(string $type, string $identity): array
    {
        return match ($identity) {
            '1111111111111111' => ['state' => 'eligible', 'name' => 'Siti Aminah', 'school' => 'SD Negeri 1 Medan', 'level' => 'SD', 'region' => 'Kota Medan', 'gtk_type' => 'Guru Kelas'],
            '2222222222222222' => ['state' => 'ineligible', 'reason' => 'Data tidak sesuai dengan jenjang sasaran program.'],
            '3333333333333333' => ['state' => 'outage', 'reason' => 'Layanan Dapodik sedang mengalami gangguan.'],
            default => ['state' => 'not_found'],
        };
    }
}
