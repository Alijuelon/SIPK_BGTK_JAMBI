<?php

namespace App\Policies;

use App\Models\EvaluationTask;
use App\Models\User;
use App\Support\CommitteeAccess;
use Illuminate\Support\Facades\DB;

class EvaluationTaskPolicy
{
    public function view(User $user, EvaluationTask $evaluation): bool
    {
        if ($evaluation->user_id === $user->id) {
            return true;
        }

        $activityId = $evaluation->activity_id
            ?? $evaluation->assessment?->activity_id
            ?? $evaluation->taskDefinition?->activity_id;

        if (! $activityId) {
            return false;
        }

        if ($user->hasRole('admin_bgtk') || CommitteeAccess::canViewLearning($user, $activityId)) {
            return true;
        }

        return $this->grade($user, $evaluation);
    }

    public function grade(User $user, EvaluationTask $evaluation): bool
    {
        if ($evaluation->activity_class_id) {
            return CommitteeAccess::isClassFacilitator($user, $evaluation->activity_class_id);
        }

        if ($evaluation->class_session_id) {
            $sessionFacId = DB::table('class_sessions')->where('id', $evaluation->class_session_id)->value('facilitator_id');

            return CommitteeAccess::isSessionFacilitatorId($user, (int) $evaluation->class_session_id, $sessionFacId ? (string) $sessionFacId : null);
        }

        $activityId = $evaluation->activity_id
            ?? $evaluation->assessment?->activity_id
            ?? $evaluation->taskDefinition?->activity_id;

        if (! $activityId) {
            return false;
        }

        $participantClassId = CommitteeAccess::participantClassId(
            User::findOrFail($evaluation->user_id),
            $activityId,
            ['selected', 'confirmed', 'active_participant', 'passed', 'failed'],
        );

        return $participantClassId !== null
            ? CommitteeAccess::isClassFacilitator($user, $participantClassId)
            : CommitteeAccess::isActivityFacilitator($user, $activityId);
    }

    public function rtlSubmit(User $user, EvaluationTask $evaluation): bool
    {
        if ((string) $evaluation->task_type !== 'rtl' || (string) $evaluation->user_id !== (string) $user->id || ! $evaluation->activity_id) {
            return false;
        }

        return DB::table('tte_documents')
            ->where('user_id', $user->id)
            ->where('activity_id', $evaluation->activity_id)
            ->where('doc_type', 'sertifikat')
            ->where('tte_status', 'signed')
            ->exists();
    }

    public function rtlGrade(User $user, EvaluationTask $evaluation): bool
    {
        if ((string) $evaluation->task_type !== 'rtl' || ! $user->hasRole('fasilitator')) {
            return false;
        }

        return $this->grade($user, $evaluation);
    }
}
