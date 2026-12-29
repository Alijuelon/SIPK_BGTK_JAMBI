<?php

namespace App\Services;

class MockOcrService implements OcrService
{
    public function extract(string $path): array
    {
        return ['name' => '', 'nik' => ''];
    }
}
