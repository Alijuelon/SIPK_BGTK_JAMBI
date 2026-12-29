<?php

namespace App\Services;

interface TteSigner
{
    /** @return array{success:bool,error:?string} */
    public function sign(string $pdf, string $passphrase, array $context = []): array;
}
