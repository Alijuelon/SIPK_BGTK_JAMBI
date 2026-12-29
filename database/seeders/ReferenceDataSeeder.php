<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder data acuan untuk semua lingkungan (termasuk produksi), idempoten.
 *
 * - Jenjang pendidikan baku.
 * - Daftar provinsi (kode BPS) sebagai akar wilayah; kabupaten/kota diisi admin
 *   melalui menu Master atau impor data resmi (tidak dikarang di repo).
 * - Template dokumen resmi belum di-seed karena menunggu ketetapan Keuangan (D5).
 */
class ReferenceDataSeeder extends Seeder
{
    /** @var array<string, string> */
    private const EDUCATION_LEVELS = [
        'TK' => 'Taman Kanak-Kanak',
        'SD' => 'Sekolah Dasar',
        'SMP' => 'Sekolah Menengah Pertama',
        'SMA' => 'Sekolah Menengah Atas',
        'SMK' => 'Sekolah Menengah Kejuruan',
        'SLB' => 'Sekolah Luar Biasa',
    ];

    /** @var array<int, string> kode BPS => nama provinsi */
    private const PROVINCES = [
        '11' => 'Aceh',
        '12' => 'Sumatera Utara',
        '13' => 'Sumatera Barat',
        '14' => 'Riau',
        '15' => 'Jambi',
        '16' => 'Sumatera Selatan',
        '17' => 'Bengkulu',
        '18' => 'Lampung',
        '19' => 'Kepulauan Bangka Belitung',
        '21' => 'Kepulauan Riau',
        '31' => 'DKI Jakarta',
        '32' => 'Jawa Barat',
        '33' => 'Jawa Tengah',
        '34' => 'DI Yogyakarta',
        '35' => 'Jawa Timur',
        '36' => 'Banten',
        '51' => 'Bali',
        '52' => 'Nusa Tenggara Barat',
        '53' => 'Nusa Tenggara Timur',
        '61' => 'Kalimantan Barat',
        '62' => 'Kalimantan Tengah',
        '63' => 'Kalimantan Selatan',
        '64' => 'Kalimantan Timur',
        '65' => 'Kalimantan Utara',
        '71' => 'Sulawesi Utara',
        '72' => 'Sulawesi Tengah',
        '73' => 'Sulawesi Selatan',
        '74' => 'Sulawesi Tenggara',
        '75' => 'Gorontalo',
        '76' => 'Sulawesi Barat',
        '81' => 'Maluku',
        '82' => 'Maluku Utara',
        '91' => 'Papua Barat',
        '92' => 'Papua',
        '93' => 'Papua Selatan',
        '94' => 'Papua Tengah',
        '95' => 'Papua Pegunungan',
        '96' => 'Papua Barat Daya',
    ];

    public function run(): void
    {
        foreach (self::EDUCATION_LEVELS as $code => $name) {
            $this->upsertReference('education_levels', $code, [
                'name' => $name,
                'status' => 'active',
            ]);
        }

        foreach (self::PROVINCES as $code => $name) {
            $existing = DB::table('regions')->where('code', $code)->first();
            DB::table('regions')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $name,
                    'type' => 'province',
                    'status' => 'active',
                    'updated_at' => now(),
                    'created_at' => $existing->created_at ?? now(),
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function upsertReference(string $table, string $code, array $values): void
    {
        $existing = DB::table($table)->where('code', $code)->first();
        DB::table($table)->updateOrInsert(
            ['code' => $code],
            $values + ['updated_at' => now(), 'created_at' => $existing->created_at ?? now()],
        );
    }
}
