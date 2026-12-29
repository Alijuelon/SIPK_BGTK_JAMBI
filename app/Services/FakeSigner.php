<?php

namespace App\Services;

class FakeSigner implements TteSigner
{
    public function sign(string $pdf, string $passphrase, array $context = []): array
    {
        abort_unless(app()->environment(['local', 'testing']), 404, 'Signer contoh hanya tersedia di local/testing.');
        if ($passphrase === '') {
            return ['success' => false, 'error' => 'Passphrase kosong.'];
        }

        return ['success' => true, 'error' => null];
    }

    public function watermark(string $pdf): string
    {
        return $pdf."\n% CONTOH - TIDAK SAH\n";
    }
}
