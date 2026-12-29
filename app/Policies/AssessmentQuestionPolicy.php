<?php

namespace App\Policies;

use App\Models\AssessmentQuestion;
use App\Models\User;
use App\Support\CommitteeAccess;

class AssessmentQuestionPolicy
{
    public function update(User $user, AssessmentQuestion $question): bool
    {
        $activityId = $question->assessment?->activity_id;
        if (! $activityId) {
            return false;
        }

        return CommitteeAccess::isActivityFacilitator($user, $activityId) && ! $question->isLocked();
    }

    public function delete(User $user, AssessmentQuestion $question): bool
    {
        return $this->update($user, $question);
    }
}
