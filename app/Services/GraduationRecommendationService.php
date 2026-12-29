<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Application;
use App\Models\AssessmentQuestion;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;
use Illuminate\Support\Facades\DB;

class GraduationRecommendationService
{
    public function __construct(
        private AttendancePercentageService $attendance,
        private FinalScoreService $scores,
    ) {}

    public function pendingGradingBlockers(Activity $activity): array
    {
        $activeUserIds = Application::where('activity_id', $activity->id)
            ->whereIn('status', ['active_participant', 'passed', 'failed'])
            ->pluck('user_id');

        $gradingUrl = "/panitia/kegiatan/{$activity->id}/penilaian";

        if ($activeUserIds->isEmpty()) {
            return [
                'blocked' => false,
                'ungraded_essays' => 0,
                'ungraded_tasks' => 0,
                'total_pending' => 0,
                'grading_url' => $gradingUrl,
            ];
        }

        $now = now();

        $pastDueAssessmentIds = DB::table('assessments')
            ->leftJoin('assessment_settings', 'assessment_settings.assessment_id', '=', 'assessments.id')
            ->where('assessments.activity_id', $activity->id)
            ->where('assessments.type', '!=', 'survey')
            ->whereRaw('COALESCE(assessment_settings.closes_at, assessments.closes_at) <= ?', [$now])
            ->pluck('assessments.id');

        $ungradedEssays = 0;
        if ($pastDueAssessmentIds->isNotEmpty()) {
            $essayQuestionsByAssessment = AssessmentQuestion::whereIn('assessment_id', $pastDueAssessmentIds)
                ->where('type', 'essay')
                ->get(['id', 'assessment_id'])
                ->groupBy('assessment_id');

            if ($essayQuestionsByAssessment->isNotEmpty()) {
                $attempts = EvaluationTask::whereIn('assessment_id', $essayQuestionsByAssessment->keys())
                    ->whereIn('user_id', $activeUserIds)
                    ->whereNotNull('submitted_at')
                    ->where('status', '!=', 'graded')
                    ->get(['id', 'assessment_id']);

                if ($attempts->isNotEmpty()) {
                    $scoredByEval = EvaluationAnswer::whereIn('evaluation_id', $attempts->pluck('id'))
                        ->whereNotNull('score')
                        ->get(['evaluation_id', 'question_id'])
                        ->groupBy('evaluation_id');

                    foreach ($attempts as $attempt) {
                        $essayIds = $essayQuestionsByAssessment->get($attempt->assessment_id, collect())->pluck('id');
                        $scoredIds = $scoredByEval->get($attempt->id, collect())->pluck('question_id');
                        $missing = $essayIds->diff($scoredIds)->count();
                        $ungradedEssays += $missing;
                    }
                }
            }
        }

        $pastDueTaskDefIds = DB::table('task_definitions')
            ->where('activity_id', $activity->id)
            ->where('due_at', '<=', $now)
            ->pluck('id');

        $pastDueClassTaskIds = DB::table('class_tasks')
            ->join('class_sessions', 'class_sessions.id', '=', 'class_tasks.class_session_id')
            ->where('class_sessions.activity_id', $activity->id)
            ->where('class_tasks.due_at', '<=', $now)
            ->pluck('class_tasks.id');

        $ungradedTasks = 0;
        if ($pastDueTaskDefIds->isNotEmpty() || $pastDueClassTaskIds->isNotEmpty()) {
            $ungradedTasks = EvaluationTask::whereIn('user_id', $activeUserIds)
                ->whereNotNull('submitted_at')
                ->where(fn ($q) => $q->whereNull('score')->orWhere('status', 'submitted'))
                ->where(function ($q) use ($pastDueTaskDefIds, $pastDueClassTaskIds) {
                    if ($pastDueTaskDefIds->isNotEmpty()) {
                        $q->whereIn('task_definition_id', $pastDueTaskDefIds);
                    }
                    if ($pastDueClassTaskIds->isNotEmpty()) {
                        $q->orWhereIn('task_id', $pastDueClassTaskIds);
                    }
                })
                ->count();
        }

        $total = $ungradedEssays + $ungradedTasks;

        return [
            'blocked' => $total > 0,
            'ungraded_essays' => $ungradedEssays,
            'ungraded_tasks' => $ungradedTasks,
            'total_pending' => $total,
            'grading_url' => $gradingUrl,
        ];
    }

    public function evaluateParticipant(Activity $activity, Application $application): array
    {
        $attendancePct = $this->attendance->forParticipantInActivity($activity->id, $application->user_id);
        $breakdown = $this->scores->breakdown($application->user_id, $activity->id);

        $minAttendance = (float) $activity->minimum_attendance;
        $passingScore = (float) $activity->passing_score;
        $finalScore = $breakdown['final_score'];

        $reasons = [];
        if ($attendancePct < $minAttendance) {
            $reasons[] = "Kehadiran {$attendancePct}% di bawah batas minimum {$minAttendance}%.";
        }
        if ($finalScore === null) {
            $reasons[] = 'Nilai akhir belum tersedia.';
        } elseif ($finalScore < $passingScore) {
            $reasons[] = "Nilai akhir {$finalScore} di bawah batas kelulusan {$passingScore}.";
        }

        return [
            'attendance_pct' => $attendancePct,
            'pre_test_score' => $breakdown['pretest'],
            'post_test_score' => $breakdown['posttest'],
            'task_average' => $breakdown['task_average'],
            'final_score' => $finalScore,
            'weights' => $breakdown['weights'],
            'min_attendance' => $minAttendance,
            'passing_score' => $passingScore,
            'system_recommendation' => $reasons === [] ? 'passed' : 'failed',
            'recommendation_reasons' => $reasons,
        ];
    }
}
