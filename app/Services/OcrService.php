<?php

namespace App\Services;

interface OcrService
{
    public function extract(string $path): array;
}
