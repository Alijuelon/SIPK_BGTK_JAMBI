<?php

namespace App\Policies;

use App\Models\TaskDefinition;
use App\Models\User;
use App\Support\CommitteeAccess;

class TaskDefinitionPolicy
{
    public function view(User $user, TaskDefinition $task): bool
    {
        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $task->activity_id)) {
            return true;
        }

        if ($task->activity_class_id) {
            if (CommitteeAccess::isClassFacilitator($user, $task->activity_class_id)) {
                return true;
            }

            return CommitteeAccess::isActiveParticipant($user, $task->activity_id, $task->activity_class_id);
        }

        if (CommitteeAccess::isActivityFacilitator($user, $task->activity_id)) {
            return true;
        }

        return CommitteeAccess::isActiveParticipant($user, $task->activity_id);
    }

    public function manage(User $user, TaskDefinition $task): bool
    {
        if ($task->activity_class_id) {
            return CommitteeAccess::isClassFacilitator($user, $task->activity_class_id);
        }

        return CommitteeAccess::isActivityFacilitator($user, $task->activity_id);
    }

    public function submit(User $user, TaskDefinition $task): bool
    {
        if ($task->activity_class_id) {
            return CommitteeAccess::isActiveParticipant($user, $task->activity_id, $task->activity_class_id);
        }

        return CommitteeAccess::isActiveParticipant($user, $task->activity_id);
    }
}
