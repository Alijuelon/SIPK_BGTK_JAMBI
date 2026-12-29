<?php

namespace App\Support;

/**
 * Susunan tab ruang kerja panitia per posisi (D84). Tab utama mengikuti
 * dokumen "Struktur Menu & Fitur Panitia"; tiap tab memuat satu atau lebih
 * bagian yang memakai ulang halaman modul yang sudah ada.
 */
final class PanitiaWorkspace
{
    /** @var array<string, array<string, array{label: string, sections: array<string, string>}>> */
    private const TABS = [
        'pj' => [
            'persetujuan-awal' => [
                'label' => 'Ringkasan & Persetujuan Awal',
                'sections' => ['rencana' => 'Rencana, KAK & RAB', 'tim' => 'Tim Panitia'],
            ],
            'monitoring' => [
                'label' => 'Monitoring Pelaksanaan',
                'sections' => [
                    'ringkasan' => 'Ringkasan',
                    'peserta' => 'Peserta',
                    'pembelajaran' => 'Kelas & Sesi',
                    'presensi' => 'Presensi',
                    'rekap-nilai' => 'Nilai',
                    'operasional' => 'Dokumentasi & Berita Acara',
                    'keuangan' => 'Keuangan',
                ],
            ],
            'pengesahan' => [
                'label' => 'Pengesahan Akhir',
                'sections' => ['kelulusan' => 'Kelulusan', 'laporan-akhir' => 'Laporan Akhir', 'surat' => 'Surat & Arsip'],
            ],
        ],
        'ketua' => [
            'pengaturan' => [
                'label' => 'Pengaturan & Tim',
                'sections' => ['rencana' => 'Rencana, KAK & RAB', 'tim' => 'Tim & Narasumber', 'surat' => 'Surat Resmi'],
            ],
            'peserta' => [
                'label' => 'Approval Peserta',
                'sections' => ['peserta' => 'Approval Peserta'],
            ],
            'monitoring-kelas' => [
                'label' => 'Monitoring Kelas',
                'sections' => [
                    'pembelajaran' => 'Kelas & Sesi',
                    'presensi' => 'Presensi Peserta',
                    'operasional' => 'Presensi Fasilitator & Dokumentasi',
                    'rekap-nilai' => 'Nilai',
                ],
            ],
            'pengesahan' => [
                'label' => 'Kelulusan & Laporan',
                'sections' => ['kelulusan' => 'Kelulusan', 'laporan-akhir' => 'Laporan Akhir', 'keuangan' => 'Ringkasan Keuangan'],
            ],
        ],
        'anggota' => [
            'info' => [
                'label' => 'Info & Tugas',
                'sections' => ['info' => 'Info & Tugas'],
            ],
            'peserta' => [
                'label' => 'Verifikasi Pendaftar',
                'sections' => ['peserta' => 'Verifikasi Pendaftar'],
            ],
            'operasional-kelas' => [
                'label' => 'Operasional Kelas',
                'sections' => [
                    'pembelajaran' => 'Kelas, Sesi & Materi',
                    'presensi' => 'Presensi',
                    'operasional' => 'Dokumentasi & Berita Acara',
                ],
            ],
            'nilai' => [
                'label' => 'Nilai & E-Sertifikat',
                'sections' => ['rekap-nilai' => 'Tugas & Nilai', 'kelulusan' => 'E-Sertifikat'],
            ],
        ],
        'keuangan' => [
            'rab' => [
                'label' => 'Validasi RAB',
                'sections' => ['rab' => 'RAB & Pagu', 'dokumen-rencana' => 'KAK & Dokumen RAB'],
            ],
            'verifikasi-spj' => [
                'label' => 'Verifikasi SPJ',
                'sections' => ['verifikasi-spj' => 'Penerima & Berkas', 'presensi' => 'Rekap Hadir', 'dokumen-spj' => 'Dokumen SPJ'],
            ],
            'nominatif' => [
                'label' => 'Nominatif & Kuitansi',
                'sections' => ['nominatif' => 'Nominatif & Kuitansi'],
            ],
            'pencairan' => [
                'label' => 'Pencairan & Arsip',
                'sections' => ['pencairan' => 'Pencairan & Arsip'],
            ],
        ],
    ];

    /**
     * Nama lama yang masih dipakai tautan antarhalaman dan notifikasi.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'pendaftar' => 'peserta',
        'undangan' => 'peserta',
        'bank-soal' => 'pembelajaran',
        'tugas' => 'pembelajaran',
        'penilaian' => 'pembelajaran',
    ];

    /** @return list<array{key: string, label: string, sections: list<array{key: string, label: string}>}> */
    public static function menus(string $position): array
    {
        $menus = [];
        foreach (self::TABS[$position] ?? [] as $key => $tab) {
            $sections = [];
            foreach ($tab['sections'] as $sectionKey => $label) {
                $sections[] = ['key' => $sectionKey, 'label' => $label];
            }
            $menus[] = ['key' => $key, 'label' => $tab['label'], 'sections' => $sections];
        }

        return $menus;
    }

    /**
     * Tentukan tab dan bagian aktif. `$menu` boleh berupa kunci tab maupun
     * kunci bagian (tautan lama); nilai yang tidak dikenal jatuh ke tab pertama.
     *
     * @return array{0: string, 1: string}
     */
    public static function resolve(string $position, string $menu, string $section = ''): array
    {
        $tabs = self::TABS[$position];
        $menu = self::ALIASES[$menu] ?? $menu;

        if (! isset($tabs[$menu])) {
            foreach ($tabs as $key => $tab) {
                if (isset($tab['sections'][$menu])) {
                    return [$key, $menu];
                }
            }
            $menu = (string) array_key_first($tabs);
        }

        $sections = $tabs[$menu]['sections'] ?? [];

        return [$menu, isset($sections[$section]) ? $section : (string) array_key_first($sections)];
    }
}
