<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class InAppNotifications
{
    /**
     * Notifikasi pribadi (role null) selalu terlihat; notifikasi aksi hanya
     * terlihat pada peran yang menjadi sasarannya.
     */
    public static function query(User $user, ?string $role): Builder
    {
        return DB::table('notifications')
            ->where('user_id', $user->id)
            ->where(function (Builder $query) use ($role) {
                $query->whereNull('role');
                if ($role !== null) {
                    $query->orWhere('role', $role);
                }
            });
    }
}
