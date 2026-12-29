<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Helper tampilan tanggal: disimpan UTC, ditampilkan Asia/Jakarta.
 */
final class LocalDate
{
    public static function full(CarbonInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return self::asJakarta($value)->translatedFormat('j F Y');
    }

    public static function short(CarbonInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return self::asJakarta($value)->translatedFormat('j M Y');
    }

    public static function range(CarbonInterface|string|null $start, CarbonInterface|string|null $end): string
    {
        if ($start === null || $start === '') {
            return '-';
        }
        if ($end === null || $end === '') {
            return self::short($start);
        }

        $from = self::asJakarta($start);
        $to = self::asJakarta($end);

        if ($from->toDateString() === $to->toDateString()) {
            return $from->translatedFormat('j F Y');
        }

        if ($from->format('Y-m') === $to->format('Y-m')) {
            return $from->translatedFormat('j').'–'.$to->translatedFormat('j F Y');
        }

        return $from->translatedFormat('j M Y').'–'.$to->translatedFormat('j M Y');
    }

    public static function asJakarta(CarbonInterface|string $value): Carbon
    {
        if ($value instanceof Carbon) {
            $carbon = $value->copy();
        } elseif ($value instanceof CarbonInterface) {
            $carbon = Carbon::instance($value);
        } else {
            $carbon = Carbon::parse($value, 'UTC');
        }

        $carbon->setTimezone('Asia/Jakarta');
        $carbon->locale('id');

        return $carbon;
    }
}
