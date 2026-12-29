<?php

namespace App\Services;

/**
 * Adapter fail-closed untuk lingkungan non local/testing saat layanan OCR belum dikonfigurasi.
 */
final class UnavailableOcrService implements OcrService
{
    /** @return array<string, mixed> */
    public function extract(string $path): array
    {
        return [
            'name' => '',
            'nik' => '',
            'error' => 'Layanan OCR KTP belum dikonfigurasi pada lingkungan ini. Isi data secara manual.',
        ];
    }
}
