<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Daftar pilihan tetap untuk formulir agar UI memakai dropdown dan
 * validasi server konsisten dengan pilihan yang tersedia.
 */
final class ReferenceOptions
{
    /** @var array<int, string> */
    public const ASN_STATUSES = ['PNS', 'PPPK', 'Non-ASN'];

    /** @var array<int, string> */
    public const GRADES = [
        'I/a', 'I/b', 'I/c', 'I/d',
        'II/a', 'II/b', 'II/c', 'II/d',
        'III/a', 'III/b', 'III/c', 'III/d',
        'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e',
    ];

    /** @var array<int, string> */
    public const EMPLOYMENT_STATUSES = ['PNS', 'PPPK', 'Non-ASN'];

    /** @var array<int, string> */
    public const GENDERS = ['Laki-laki', 'Perempuan'];

    /** @var array<int, string> */
    public const ANNOUNCEMENT_CATEGORIES = ['Umum', 'Pendaftaran', 'Jadwal', 'Kebijakan'];

    /** @var array<string, string> */
    public const RECIPIENT_TAX_STATUSES = [
        'asn_gol_1_2' => 'ASN Golongan I–II',
        'asn_gol_3' => 'ASN Golongan III',
        'asn_gol_4' => 'ASN Golongan IV',
        'non_asn_npwp' => 'Non-ASN ber-NPWP',
        'non_asn_non_npwp' => 'Non-ASN tanpa NPWP',
    ];

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function educationLevels(): array
    {
        return DB::table('education_levels')
            ->where('status', 'active')
            ->orderBy('id')
            ->get(['name', 'code'])
            ->map(fn ($row) => [
                'value' => (string) $row->code,
                'label' => $row->code.' — '.$row->name,
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function educationLevelCodes(): array
    {
        return array_column(self::educationLevels(), 'value');
    }

    /**
     * Nama wilayah aktif dari master ditambah nilai lama yang sudah tersimpan
     * agar data yang dibuat sebelum dropdown tetap dapat dipilih saat diedit.
     *
     * @return array<int, string>
     */
    public static function regions(): array
    {
        $master = DB::table('regions')
            ->where('status', 'active')
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($value) => (string) $value)
            ->all();

        $activityRegions = DB::table('activities')->whereNotNull('region')->pluck('region')
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->all();

        $profileRegions = DB::table('application_profiles')->whereNotNull('region')->pluck('region')
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->all();

        $targetRegions = DB::table('activities')->whereNotNull('targets')->pluck('targets')
            ->flatMap(function ($raw) {
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

                return is_array($decoded) ? array_column($decoded, 'region') : [];
            })
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->all();

        return collect(array_merge($master, $activityRegions, $profileRegions, $targetRegions))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function recipientTaxStatusOptions(): array
    {
        return collect(self::RECIPIENT_TAX_STATUSES)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    public static function recipientTaxStatusLabel(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::RECIPIENT_TAX_STATUSES[$value] ?? $value;
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, array{value: string, label: string}>
     */
    public static function simpleOptions(array $values): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => $value], $values);
    }
}
