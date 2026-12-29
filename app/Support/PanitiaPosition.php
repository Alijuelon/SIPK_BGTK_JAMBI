<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Posisi kepanitiaan (PJ, Ketua, Anggota, Keuangan) dibaca dari
 * activity_committees. Satu pengguna bisa memegang posisi berbeda di
 * beberapa kegiatan; posisi pertama (kegiatan terbaru) menjadi bawaan.
 */
final class PanitiaPosition
{
    /** @var array<int, string> */
    public const POSITIONS = ['pj', 'ketua', 'anggota', 'keuangan'];

    /** @var array<string, string> */
    public const LABELS = [
        'pj' => 'Penanggung Jawab',
        'ketua' => 'Ketua',
        'anggota' => 'Anggota',
        'keuangan' => 'Keuangan',
    ];

    /**
     * @return array<int, string>
     */
    public static function positions(User $user): array
    {
        return DB::table('activity_committees')
            ->where('user_id', $user->id)
            ->orderByDesc('activity_id')
            ->pluck('position')
            ->map(fn ($position) => strtolower((string) $position))
            ->filter(fn ($position) => in_array($position, self::POSITIONS, true))
            ->unique()
            ->values()
            ->all();
    }

    public static function current(User $user, ?string $preferred = null): ?string
    {
        $positions = self::positions($user);

        if ($preferred !== null && in_array($preferred, $positions, true)) {
            return $preferred;
        }

        return $positions[0] ?? null;
    }

    public static function path(?string $position): string
    {
        return $position !== null && in_array($position, self::POSITIONS, true)
            ? '/panitia/'.$position
            : '/panitia';
    }

    public static function label(?string $position): string
    {
        return $position !== null ? (self::LABELS[$position] ?? ucfirst($position)) : 'Panitia';
    }

    public static function isKeuangan(User $user, int $activityId): bool
    {
        return CommitteeAccess::position($user, $activityId) === 'keuangan';
    }

    /**
     * Posisi panitia pengguna pada kegiatan tertentu.
     *
     * @return array<int, string>
     */
    public static function positionsForActivity(User $user, int $activityId): array
    {
        return DB::table('activity_committees')
            ->where('activity_id', $activityId)
            ->where('user_id', $user->id)
            ->pluck('position')
            ->map(fn ($position) => strtolower((string) $position))
            ->filter(fn ($position) => in_array($position, self::POSITIONS, true))
            ->unique()
            ->values()
            ->all();
    }
}
