<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;
use App\Support\CommitteeAccess;
use Illuminate\Support\Facades\DB;

class ActivityPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole('admin_bgtk') || $user->hasRole('panitia');
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->hasRole('admin_bgtk');
    }

    public function update(User $user, Activity $activity): bool
    {
        return $this->ownsDraft($user, $activity) && $activity->approval_status === 'draft';
    }

    public function submit(User $user, Activity $activity): bool
    {
        return $this->update($user, $activity);
    }

    public function delete(User $user, Activity $activity): bool
    {
        return $this->ownsDraft($user, $activity) && $activity->approval_status === 'draft';
    }

    /**
     * Admin BGTK dapat mengelola draf semua kegiatan; panitia (Ketua Tim Kerja)
     * hanya draf rencana kegiatan yang ia ajukan sendiri.
     */
    private function ownsDraft(User $user, Activity $activity): bool
    {
        if ($user->hasRole('admin_bgtk')) {
            return true;
        }

        return $user->hasRole('panitia') && (string) $activity->created_by === (string) $user->id;
    }

    /**
     * @param  array<int, string>  $positions
     */
    public static function hasActiveLeadershipAuthority(User $user): bool
    {
        return $user->hasRole('pimpinan') && $user->leadership_position === 'kasubbag';
    }

    public function approve(User $user, Activity $activity): bool
    {
        if ($activity->created_by === $user->id || $activity->approval_status !== 'pending_approval') {
            return false;
        }

        return self::hasActiveLeadershipAuthority($user);
    }

    public function manageRtl(User $user, Activity $activity): bool
    {
        return CommitteeAccess::canViewLearning($user, $activity->id);
    }

    public function setRtlDueDate(User $user, Activity $activity): bool
    {
        return CommitteeAccess::hasAnyPosition($user, $activity->id, ['ketua', 'anggota']);
    }
}
