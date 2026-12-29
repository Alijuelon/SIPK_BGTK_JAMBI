<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Application;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;
use App\Models\TaskDefinition;
use App\Services\AssessmentGradingService;
use App\Services\AttendancePercentageService;
use App\Services\FinalScoreService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentGradingController extends Controller
{
    public function __construct(
        private readonly AssessmentGradingService $grading,
    ) {}

    public function queue(Activity $activity): Response
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
                || CommitteeAccess::canViewLearning($user, $activity->id)
                || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            403,
        );

        return Inertia::render('Facilitator/GradingQueue', $this->queuePayload($activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function queuePayload(Activity $activity): array
    {
        return [
            'activity' => $activity->only(['id', 'title', 'starts_at', 'ends_at']),
            'evaluations' => $this->grading->queue($activity, auth()->user()),
            'isFacilitatorRoute' => request()->is('fasilitator/*'),
        ];
    }

    public function gradeEvaluation(Request $request, EvaluationTask $evaluation): RedirectResponse
    {
        $this->authorize('grade', $evaluation);

        $isAmendment = $evaluation->finalized_at !== null || $evaluation->status === 'graded';
        $v = $request->validate([
            'score' => 'required|numeric|min:0|max:100',
            'feedback' => 'nullable|string|max:2000',
            'reason' => $isAmendment ? 'required|string|max:1000' : 'nullable|string|max:1000',
        ]);

        $this->grading->gradeEvaluation($evaluation, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nilai berhasil disimpan.']);

        return back()->with('status', 'Nilai berhasil disimpan.');
    }

    public function gradeAnswer(Request $request, EvaluationTask $evaluation, EvaluationAnswer $answer): RedirectResponse
    {
        $this->authorize('grade', $evaluation);
        abort_unless((int) $answer->evaluation_id === (int) $evaluation->id, 404);

        $isAmendment = $evaluation->finalized_at !== null || $evaluation->status === 'graded';
        $v = $request->validate([
            'score' => 'required|numeric|min:0|max:100',
            'feedback' => 'nullable|string|max:2000',
            'reason' => $isAmendment ? 'required|string|max:1000' : 'nullable|string|max:1000',
        ]);

        $this->grading->gradeAnswer($answer, $evaluation, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nilai jawaban uraian disimpan.']);

        return back()->with('status', 'Nilai jawaban uraian disimpan.');
    }

    public function recap(Activity $activity, FinalScoreService $finalScores, AttendancePercentageService $attendancePct): Response
    {
        return Inertia::render('Panitia/ScoreRecap', $this->recapPayload($activity, $finalScores, $attendancePct));
    }

    /**
     * @return array<string, mixed>
     */
    public function recapPayload(
        Activity $activity,
        ?FinalScoreService $finalScores = null,
        ?AttendancePercentageService $attendancePct = null,
    ): array {
        $finalScores ??= app(FinalScoreService::class);
        $attendancePct ??= app(AttendancePercentageService::class);
        $user = auth()->user();
        $isCommitteeOrAdmin = $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota']);
        $facClassIds = CommitteeAccess::facilitatorClassIds($user, $activity->id);
        $isFacilitator = CommitteeAccess::isActivityFacilitator($user, $activity->id);

        abort_unless($isCommitteeOrAdmin || $facClassIds !== [] || $isFacilitator, 403);

        $facSessionUserIds = null;
        if (! $isCommitteeOrAdmin && $facClassIds === [] && $isFacilitator) {
            $facSessionIds = DB::table('class_sessions as cs')
                ->where('cs.activity_id', $activity->id)
                ->where(function ($q) use ($user) {
                    $q->where('cs.facilitator_id', $user->id)
                        ->orWhereExists(function ($sub) use ($user) {
                            $sub->selectRaw('1')
                                ->from('session_facilitators as sf')
                                ->whereColumn('sf.class_session_id', 'cs.id')
                                ->where('sf.user_id', $user->id);
                        });
                })
                ->pluck('cs.id')
                ->all();
            $facSessionUserIds = DB::table('class_session_participants')
                ->whereIn('class_session_id', $facSessionIds)
                ->pluck('user_id')
                ->unique()
                ->values()
                ->all();
        }

        $classNames = DB::table('activity_class_members as m')
            ->join('activity_classes as c', 'c.id', '=', 'm.activity_class_id')
            ->where('m.activity_id', $activity->id)
            ->pluck('c.name', 'm.application_id');

        $applications = Application::where('activity_id', $activity->id)
            ->whereIn('status', ['confirmed', 'active_participant', 'passed', 'failed'])
            ->when(! $isCommitteeOrAdmin, function ($q) use ($facClassIds, $facSessionUserIds) {
                if ($facClassIds !== []) {
                    $userIds = DB::table('activity_class_members')
                        ->whereIn('activity_class_id', $facClassIds)
                        ->pluck('user_id');
                    $q->whereIn('user_id', $userIds);
                } else {
                    $q->whereIn('user_id', $facSessionUserIds ?? []);
                }
            })
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->map(function (Application $app) use ($activity, $finalScores, $attendancePct, $classNames) {
                $scores = $finalScores->breakdown($app->user_id, $activity->id);

                return [
                    'application_id' => $app->id,
                    'user_id' => $app->user_id,
                    'name' => $app->user?->name,
                    'email' => $app->user?->email,
                    'status' => $app->status,
                    'class_name' => $classNames[$app->id] ?? null,
                    'attendance_pct' => $attendancePct->forParticipantInActivity($activity->id, $app->user_id),
                    'pretest' => $scores['pretest'],
                    'posttest' => $scores['posttest'],
                    'task_average' => $scores['task_average'],
                    'final_score' => $scores['final_score'],
                    'weights' => $scores['weights'],
                ];
            });

        $recapSubmissions = DB::table('facilitator_recap_submissions as r')
            ->leftJoin('users', 'users.id', '=', 'r.user_id')
            ->leftJoin('activity_classes', 'activity_classes.id', '=', 'r.activity_class_id')
            ->where('r.activity_id', $activity->id)
            ->orderByDesc('r.submitted_at')
            ->get([
                'r.id',
                'r.activity_class_id',
                'users.name as user_name',
                'activity_classes.name as class_name',
                'r.submitted_at',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'activity_class_id' => $row->activity_class_id !== null ? (int) $row->activity_class_id : null,
                'user_name' => $row->user_name ?? '-',
                'class_name' => $row->class_name ?? 'Semua peserta',
                'submitted_at' => (string) $row->submitted_at,
            ])
            ->values()
            ->all();

        $recapTargets = [];
        if (! $isCommitteeOrAdmin) {
            $targets = $facClassIds !== [] ? $facClassIds : ($isFacilitator ? [null] : []);
            $targetClassNames = DB::table('activity_classes')
                ->whereIn('id', array_values(array_filter($targets)))
                ->pluck('name', 'id');
            $submitted = DB::table('facilitator_recap_submissions')
                ->where('activity_id', $activity->id)
                ->where('user_id', $user->id)
                ->get()
                ->mapWithKeys(fn ($row) => [($row->activity_class_id ?? 0) => (string) $row->submitted_at]);
            $recapTargets = collect($targets)
                ->map(fn ($classId) => [
                    'activity_class_id' => $classId,
                    'class_name' => $classId ? ($targetClassNames[$classId] ?? 'Kelas') : 'Semua peserta',
                    'submitted_at' => $submitted[$classId ?? 0] ?? null,
                ])
                ->values()
                ->all();
        }

        return [
            'activity' => $activity->only(['id', 'title', 'passing_score', 'minimum_attendance']),
            'rows' => $applications,
            'formulaNote' => 'Nilai akhir = rata-rata tertimbang pre-test, post-test, dan tugas yang dinormalisasi terhadap komponen tersedia. Bobot dapat diubah per kegiatan di Bank Soal.',
            'isFacilitator' => ! $isCommitteeOrAdmin,
            'recapSubmissions' => $recapSubmissions,
            'recapTargets' => $recapTargets,
        ];
    }

    public function myScores(Activity $activity, FinalScoreService $finalScores, AttendancePercentageService $attendancePct): Response
    {
        $user = auth()->user();
        $userId = $user->id;
        $app = Application::where('activity_id', $activity->id)
            ->where('user_id', $userId)
            ->whereIn('status', ['confirmed', 'active_participant', 'passed', 'failed'])
            ->firstOrFail();

        $breakdown = $finalScores->breakdown($userId, $activity->id);

        $attempts = EvaluationTask::query()
            ->where('user_id', $userId)
            ->where(function ($q) {
                $q->whereNull('task_type')->orWhere('task_type', '!=', 'rtl');
            })
            ->where(function ($q) use ($activity) {
                $q->where('activity_id', $activity->id)
                    ->orWhereHas('assessment', fn ($sub) => $sub->where('activity_id', $activity->id))
                    ->orWhereHas('taskDefinition', fn ($sub) => $sub->where('activity_id', $activity->id));
            })
            ->with(['assessment:id,title,type', 'taskDefinition:id,title'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (EvaluationTask $attempt) {
                $assessmentType = $attempt->assessment?->type;
                $kind = $attempt->assessment
                    ? (in_array($assessmentType, ['pre_test', 'post_test'], true) ? $assessmentType : 'assessment')
                    : 'task';

                return [
                    'id' => $attempt->id,
                    'title' => $attempt->assessment->title
                        ?? $attempt->taskDefinition->title
                        ?? $attempt->title
                        ?? 'Evaluasi',
                    'task_definition_id' => $attempt->task_definition_id,
                    'kind' => $kind,
                    'status' => $attempt->status,
                    'score' => $attempt->score,
                    'attempt_number' => $attempt->attempt_number,
                    'submitted_at' => $attempt->submitted_at,
                    'graded_at' => $attempt->graded_at,
                    'feedback' => $attempt->feedback,
                ];
            })
            ->values();

        $tasks = TaskDefinition::where('activity_id', $activity->id)
            ->where(function ($sub) use ($userId, $activity) {
                $classId = DB::table('activity_class_members')
                    ->where('activity_id', $activity->id)
                    ->where('user_id', $userId)
                    ->value('activity_class_id');
                $sub->whereNull('activity_class_id');
                if ($classId) {
                    $sub->orWhere('activity_class_id', $classId);
                }
            })
            ->orderBy('due_at')
            ->get(['id', 'title', 'instructions', 'due_at', 'grading_due_at', 'allowed_mimes', 'max_size_kb'])
            ->map(function (TaskDefinition $task) use ($attempts) {
                $matched = $attempts->firstWhere('task_definition_id', $task->id);

                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'instructions' => $task->instructions,
                    'due_at' => $task->due_at,
                    'grading_due_at' => $task->grading_due_at,
                    'allowed_mimes' => $task->allowed_mimes,
                    'max_size_kb' => $task->max_size_kb,
                    'submission_status' => $matched['status'] ?? null,
                    'score' => $matched['score'] ?? null,
                ];
            });

        return Inertia::render('Applications/MyScores', [
            'activity' => $activity->only(['id', 'title', 'passing_score', 'minimum_attendance']),
            'status' => $app->status,
            'attendance_pct' => $attendancePct->forParticipantInActivity($activity->id, $userId),
            'breakdown' => $breakdown,
            'attempts' => $attempts,
            'tasks' => $tasks,
        ]);
    }
}
