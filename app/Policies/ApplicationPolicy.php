<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use App\Support\CommitteeAccess;
use App\Support\ParticipantStatus;
use Illuminate\Support\Facades\DB;

class ApplicationPolicy
{
    private function isStaff(User $user, Application $a): bool
    {
        return $user->hasRole('admin_bgtk') || CommitteeAccess::canViewParticipants($user, $a->activity_id);
    }

    public function view(User $user, Application $a): bool
    {
        return $a->user_id === $user->id || $this->isStaff($user, $a);
    }

    public function update(User $user, Application $a): bool
    {
        return $a->user_id === $user->id && in_array($a->status, ParticipantStatus::EDITABLE_STATUSES, true);
    }

    public function download(User $user, Application $a): bool
    {
        return $a->user_id === $user->id || $this->isStaff($user, $a);
    }

    public function confirm(User $user, Application $a): bool
    {
        return $a->user_id === $user->id && $a->status === ParticipantStatus::SELECTED;
    }

    public function withdraw(User $user, Application $a): bool
    {
        return $a->user_id === $user->id && in_array($a->status, [
            ParticipantStatus::SELECTED,
            ParticipantStatus::CONFIRMED,
            ParticipantStatus::WAITLISTED,
        ], true);
    }

    public function review(User $user, Application $a): bool
    {
        return CommitteeAccess::canReviewApplications($user, $a->activity_id);
    }
}
