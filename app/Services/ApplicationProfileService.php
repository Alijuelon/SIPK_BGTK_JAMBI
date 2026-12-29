<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationProfile;
use Illuminate\Support\Facades\DB;

final class ApplicationProfileService
{
    /**
     * Simpan profil pendaftaran. Field sensitif dienkripsi oleh cast model; NIK juga di-hash untuk pencarian.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Application $application, array $data): ApplicationProfile
    {
        return DB::transaction(function () use ($application, $data) {
            /** @var ApplicationProfile $profile */
            $profile = $application->profile()->firstOrNew();

            $profile->fill(collect($data)->only([
                'name', 'asn_status', 'grade', 'school', 'level', 'region',
                'class_choice', 'departure_point', 'emergency_contact',
            ])->filter(fn ($value) => $value !== null)->all());

            if (! empty($data['nik'])) {
                $profile->nik_encrypted = (string) $data['nik'];
                $profile->nik_hash = hash('sha256', (string) $data['nik']);
            }

            if (! empty($data['account'])) {
                $profile->account_encrypted = (string) $data['account'];
                $profile->account_masked = $this->mask((string) $data['account']);
            }

            if (! empty($data['tax_id'])) {
                $profile->tax_id_encrypted = (string) $data['tax_id'];
                $profile->tax_id_masked = $this->mask((string) $data['tax_id']);
            }

            $profile->save();

            return $profile;
        });
    }

    public function mask(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        if ($digits === '') {
            return '••••';
        }

        return str_repeat('•', max(0, strlen($digits) - 4)).substr($digits, -4);
    }
}
