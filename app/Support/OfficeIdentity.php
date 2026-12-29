<?php

namespace App\Support;

use App\Services\SystemSettingService;

/**
 * Identitas balai dan pejabat penanda tangan pada surat serta dokumen keuangan.
 * Disimpan di system_settings dengan awalan `bgtk_`; nilai bawaan dari config.
 */
final class OfficeIdentity
{
    /** Kunci => [label, panjang maksimum]. */
    public const FIELDS = [
        'province' => ['Provinsi', 100],
        'city' => ['Kota penerbitan surat', 100],
        'address' => ['Alamat balai', 255],
        'unit_code' => ['Kode satker', 30],
        'head_name' => ['Nama Kepala Balai', 150],
        'head_nip' => ['NIP Kepala Balai', 30],
        'ppk_name' => ['Nama PPK', 150],
        'ppk_nip' => ['NIP PPK', 30],
        'ppspm_name' => ['Nama PPSPM', 150],
        'ppspm_nip' => ['NIP PPSPM', 30],
        'treasurer_name' => ['Nama Bendahara Pengeluaran', 150],
        'treasurer_nip' => ['NIP Bendahara Pengeluaran', 30],
    ];

    /** Tempat nama yang belum diisi, agar dapat ditulis tangan. */
    public const BLANK_NAME = '(........................................)';

    public static function get(string $field): string
    {
        $value = SystemSettingService::get('bgtk_'.$field);
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' ? $value : trim((string) config('sipk.office.'.$field, ''));
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return collect(self::FIELDS)->map(fn ($meta, string $field) => self::get($field))->all();
    }

    public static function name(): string
    {
        $province = self::get('province');

        return 'Balai Guru dan Tenaga Kependidikan'.($province !== '' ? ' Provinsi '.$province : '');
    }

    /** @return array{name: string, nip: string} */
    public static function official(string $prefix): array
    {
        return [
            'name' => self::get($prefix.'_name') ?: self::BLANK_NAME,
            'nip' => self::get($prefix.'_nip') ?: '-',
        ];
    }

    /**
     * Pejabat yang namanya belum diisi.
     *
     * @param  list<string>  $prefixes
     * @return list<string>
     */
    public static function missingOfficials(array $prefixes): array
    {
        $labels = ['head' => 'Kepala Balai', 'ppk' => 'PPK', 'ppspm' => 'PPSPM', 'treasurer' => 'Bendahara Pengeluaran'];

        return array_values(array_map(
            fn (string $prefix) => $labels[$prefix],
            array_filter($prefixes, fn (string $prefix) => self::get($prefix.'_name') === ''),
        ));
    }
}
