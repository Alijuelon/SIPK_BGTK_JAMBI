<?php

namespace App\Policies;

use App\Models\LearningMaterial;
use App\Models\User;
use App\Support\CommitteeAccess;
use Illuminate\Support\Facades\DB;

class LearningMaterialPolicy
{
    public function view(User $user, LearningMaterial $material): bool
    {
        $activityId = $material->activityClass?->activity_id ?? $material->session?->activity_id;
        if (! $activityId) {
            return false;
        }

        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $activityId)) {
            return true;
        }

        if ($material->activity_class_id && CommitteeAccess::isClassFacilitator($user, $material->activity_class_id)) {
            return true;
        }

        if ($material->session && CommitteeAccess::isSessionFacilitator($user, $material->session)) {
            return true;
        }

        if ($material->activity_class_id) {
            return CommitteeAccess::isActiveParticipant($user, $activityId, $material->activity_class_id);
        }

        if ($material->class_session_id) {
            return DB::table('class_session_participants')
                ->where('class_session_id', $material->class_session_id)
                ->where('user_id', $user->id)
                ->where('status', 'active_participant')
                ->exists();
        }

        return false;
    }

    public function manage(User $user, LearningMaterial $material): bool
    {
        $activityId = $material->activityClass?->activity_id ?? $material->session?->activity_id;
        if ($activityId && CommitteeAccess::canManageMaterials($user, $activityId)) {
            return true;
        }

        if ($material->activity_class_id && CommitteeAccess::isClassFacilitator($user, $material->activity_class_id)) {
            return true;
        }

        if ($material->session && CommitteeAccess::isSessionFacilitator($user, $material->session)) {
            return true;
        }

        return false;
    }
}
