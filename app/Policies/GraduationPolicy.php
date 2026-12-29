<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;
use App\Support\CommitteeAccess;

class GraduationPolicy
{
    public function viewAny(User $user, Activity $activity): bool
    {
        return $user->hasRole('admin_bgtk')
            || ActivityPolicy::hasActiveLeadershipAuthority($user)
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota', 'keuangan']);
    }

    public function export(User $user, Activity $activity): bool
    {
        return $this->viewAny($user, $activity);
    }

    public function decide(User $user, Activity $activity): bool
    {
        return CommitteeAccess::canDecideGraduation($user, $activity->id);
    }

    public function finalize(User $user, Activity $activity): bool
    {
        return CommitteeAccess::canFinalizeGraduation($user, $activity->id);
    }

    public function reopen(User $user, Activity $activity): bool
    {
        return CommitteeAccess::canFinalizeGraduation($user, $activity->id);
    }

    public function submitCertificate(User $user, Activity $activity): bool
    {
        return $this->decide($user, $activity);
    }

    public function forwardToFinance(User $user, Activity $activity): bool
    {
        return $this->decide($user, $activity);
    }

    public function transitionStatus(User $user, Activity $activity): bool
    {
        return $this->decide($user, $activity);
    }
}
