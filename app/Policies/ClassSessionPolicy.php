<?php

namespace App\Policies;

use App\Models\ClassSession;
use App\Models\User;
use App\Support\CommitteeAccess;
use Illuminate\Support\Facades\DB;

class ClassSessionPolicy
{
    public function view(User $user, ClassSession $session): bool
    {
        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $session->activity_id)) {
            return true;
        }

        if (CommitteeAccess::isSessionFacilitator($user, $session)) {
            return true;
        }

        if ($session->activity_class_id && CommitteeAccess::participantClassId($user, $session->activity_id, ['confirmed', 'active_participant']) === $session->activity_class_id) {
            return true;
        }

        return DB::table('class_session_participants')
            ->where('class_session_id', $session->id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['confirmed', 'active_participant'])
            ->exists();
    }

    public function manage(User $user, ClassSession $session): bool
    {
        return CommitteeAccess::canManageClasses($user, $session->activity_id);
    }

    public function update(User $user, ClassSession $session): bool
    {
        return $this->manage($user, $session) && ! $session->hasAttendance();
    }

    public function displayQr(User $user, ClassSession $session): bool
    {
        return $user->hasRole('admin_bgtk')
            || CommitteeAccess::isSessionFacilitator($user, $session)
            || CommitteeAccess::canDisplayQr($user, $session->activity_id);
    }

    public function validateAttendance(User $user, ClassSession $session): bool
    {
        return CommitteeAccess::canManageAttendance($user, $session->activity_id);
    }

    public function correctAttendance(User $user, ClassSession $session): bool
    {
        return CommitteeAccess::canManageAttendance($user, $session->activity_id);
    }
}
