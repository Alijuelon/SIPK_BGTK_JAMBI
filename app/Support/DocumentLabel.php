<?php

namespace App\Support;

/** Istilah Indonesia untuk nilai kode yang tampil pada laporan dan dokumen cetak. */
final class DocumentLabel
{
    /** @var array<string, string> */
    public const LETTER_TYPES = [
        'surat_pemanggilan' => 'Surat Pemanggilan',
        'surat_tugas' => 'Surat Tugas',
        'surat_undangan' => 'Surat Undangan',
        'sk_panitia' => 'SK Panitia',
        'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber',
        'sertifikat' => 'Sertifikat',
    ];

    /** @var array<string, string> */
    public const TTE_STATUSES = [
        'draft' => 'Draf',
        'pending_tte' => 'Menunggu TTE',
        'signed' => 'Ditandatangani',
        'revoked' => 'Dicabut',
    ];

    /** @var array<string, string> */
    public const NOMINATIVE_STATUSES = [
        'draft' => 'draf',
        'returned' => 'perlu revisi',
        'verified' => 'terverifikasi',
        'paid' => 'dibayar',
    ];

    /** @param array<string, string> $labels */
    public static function of(array $labels, ?string $value): string
    {
        return $labels[(string) $value] ?? ucfirst(str_replace('_', ' ', (string) $value));
    }
}
