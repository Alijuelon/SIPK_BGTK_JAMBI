<?php

namespace App\Services;

class BsreSigner implements TteSigner
{
    public function sign(string $pdf, string $passphrase, array $context = []): array
    {
        if (! config('services.bsre.enabled', false) || ! config('services.bsre.url')) {
            return ['success' => false, 'error' => 'BSrE belum tersedia atau belum dikonfigurasi.'];
        }

        return ['success' => false, 'error' => 'Adapter BSrE belum dihubungkan ke endpoint instansi.'];
    }
}
