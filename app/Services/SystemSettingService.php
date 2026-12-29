<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SystemSettingService
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $row = DB::table('system_settings')->where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    /**
     * @param  array<int|string, mixed>  $default
     * @return array<int|string, mixed>
     */
    public static function getJson(string $key, array $default = []): array
    {
        $raw = self::get($key);
        if (! is_string($raw) || $raw === '') {
            return $default;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $default;
    }

    public static function set(string $key, mixed $value, bool $secret = false): void
    {
        $stored = is_bool($value) ? ($value ? '1' : '0') : (is_array($value) ? json_encode($value) : (string) $value);

        DB::table('system_settings')->updateOrInsert(
            ['key' => $key],
            [
                'value' => $stored,
                'is_secret' => $secret,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
