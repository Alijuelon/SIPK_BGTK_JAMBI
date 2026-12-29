<?php

namespace App\Services;

use App\Models\ClassSession;
use Illuminate\Support\Facades\DB;

class AttendancePercentageService
{
    /**
     * Assumption: attendance percentage = (validated session JP for participant in class) / (total JP of all sessions in class) * 100.
     */
    public function forParticipant(int $activityClassId, string $userId): float
    {
        $total = (int) ClassSession::where('activity_class_id', $activityClassId)->sum('total_jp');
        if ($total === 0) {
            return 0.0;
        }

        $validatedSessionIds = DB::table('attendance_records as ar')
            ->join('class_sessions as cs', 'cs.id', '=', 'ar.class_session_id')
            ->where('cs.activity_class_id', $activityClassId)
            ->where('ar.user_id', $userId)
            ->where('ar.validation_status', 'validated')
            ->pluck('ar.class_session_id');

        $attended = (int) ClassSession::whereIn('id', $validatedSessionIds)->sum('total_jp');

        return round(min(100, ($attended / $total) * 100), 2);
    }

    public function forParticipantInActivity(int $activityId, string $userId): float
    {
        $classId = DB::table('activity_class_members')
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->value('activity_class_id');

        if ($classId) {
            return $this->forParticipant((int) $classId, $userId);
        }

        $total = (int) ClassSession::where('activity_id', $activityId)->sum('total_jp');
        if ($total === 0) {
            return 0.0;
        }

        $validatedSessionIds = DB::table('attendance_records as ar')
            ->join('class_sessions as cs', 'cs.id', '=', 'ar.class_session_id')
            ->where('cs.activity_id', $activityId)
            ->where('ar.user_id', $userId)
            ->where('ar.validation_status', 'validated')
            ->pluck('ar.class_session_id');

        $attended = (int) ClassSession::whereIn('id', $validatedSessionIds)->sum('total_jp');

        return round(min(100, ($attended / $total) * 100), 2);
    }

    public function forSession(ClassSession $session): array
    {
        $enrolled = DB::table('class_session_participants')->where('class_session_id', $session->id)->count();
        $validated = DB::table('attendance_records')->where('class_session_id', $session->id)->where('validation_status', 'validated')->count();
        $pending = DB::table('attendance_records')->where('class_session_id', $session->id)->where('validation_status', 'pending')->count();
        $rejected = DB::table('attendance_records')->where('class_session_id', $session->id)->where('validation_status', 'rejected')->count();

        return [
            'enrolled' => $enrolled,
            'validated' => $validated,
            'pending' => $pending,
            'rejected' => $rejected,
            'percentage' => $enrolled > 0 ? round(($validated / $enrolled) * 100, 2) : 0.0,
        ];
    }
}
