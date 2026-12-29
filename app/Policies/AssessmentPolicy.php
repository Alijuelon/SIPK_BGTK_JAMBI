<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;
use App\Support\CommitteeAccess;

class AssessmentPolicy
{
    public function view(User $user, Assessment $assessment): bool
    {
        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $assessment->activity_id)) {
            return true;
        }

        if (CommitteeAccess::isActivityFacilitator($user, $assessment->activity_id)) {
            return true;
        }

        return CommitteeAccess::isActiveParticipant($user, $assessment->activity_id);
    }

    public function manage(User $user, Assessment $assessment): bool
    {
        return CommitteeAccess::isActivityFacilitator($user, $assessment->activity_id);
    }

    public function take(User $user, Assessment $assessment): bool
    {
        return CommitteeAccess::isActiveParticipant($user, $assessment->activity_id);
    }
}
