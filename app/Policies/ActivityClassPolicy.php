<?php

namespace App\Policies;

use App\Models\ActivityClass;
use App\Models\User;
use App\Support\CommitteeAccess;

class ActivityClassPolicy
{
    public function view(User $user, ActivityClass $class): bool
    {
        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $class->activity_id)) {
            return true;
        }

        if (CommitteeAccess::isClassFacilitator($user, $class->id)) {
            return true;
        }

        return CommitteeAccess::participantClassId($user, $class->activity_id, ['confirmed', 'active_participant']) === $class->id;
    }

    public function manage(User $user, ActivityClass $class): bool
    {
        return CommitteeAccess::canManageClasses($user, $class->activity_id);
    }

    public function delete(User $user, ActivityClass $class): bool
    {
        return $this->manage($user, $class) && ! $class->members()->exists();
    }
}
