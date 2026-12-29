<?php

namespace App\Services;

interface DapodikService
{
    public function check(string $type, string $identity): array;
}
