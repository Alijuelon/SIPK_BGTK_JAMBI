<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;
use App\Models\User;
use App\Support\CommitteeAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class AssessmentGradingService
{
    public function __construct(
        private readonly AssessmentScoringService $scoring,
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * @return Collection<int, EvaluationTask>
     */
    public function queue(Activity $activity, User $user): Collection
    {
        $isCommitteeOrAdmin = $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota']);
        $facClassIds = CommitteeAccess::facilitatorClassIds($user, $activity->id);
        $isFacilitator = CommitteeAccess::isActivityFacilitator($user, $activity->id);

        abort_unless($isCommitteeOrAdmin || $facClassIds !== [] || $isFacilitator, 403);

        $query = EvaluationTask::query()
            ->where(function ($q) {
                $q->whereNull('task_type')->orWhere('task_type', '!=', 'rtl');
            })
            ->where(function ($q) use ($activity) {
                $q->where('activity_id', $activity->id)
                    ->orWhereHas('assessment', fn ($sub) => $sub->where('activity_id', $activity->id))
                    ->orWhereHas('taskDefinition', fn ($sub) => $sub->where('activity_id', $activity->id))
                    ->orWhereHas('session', fn ($sub) => $sub->where('activity_id', $activity->id));
            });

        if (! $isCommitteeOrAdmin) {
            if ($facClassIds !== []) {
                $participantIdsInFacClasses = DB::table('activity_class_members')
                    ->whereIn('activity_class_id', $facClassIds)
                    ->pluck('user_id');

                $query->where(function ($sub) use ($facClassIds, $participantIdsInFacClasses, $activity) {
                    $sub->whereIn('activity_class_id', $facClassIds)
                        ->orWhere(function ($inner) use ($participantIdsInFacClasses, $activity) {
                            $inner->whereNull('activity_class_id')
                                ->whereIn('user_id', $participantIdsInFacClasses)
                                ->where(function ($a) use ($activity) {
                                    $a->where('activity_id', $activity->id)
                                        ->orWhereHas('assessment', fn ($x) => $x->where('activity_id', $activity->id))
                                        ->orWhereHas('taskDefinition', fn ($x) => $x->where('activity_id', $activity->id));
                                });
                        });
                });
            } else {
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

                $participantIdsInFacSessions = DB::table('class_session_participants')
                    ->whereIn('class_session_id', $facSessionIds)
                    ->pluck('user_id');

                $query->where(function ($sub) use ($facSessionIds, $participantIdsInFacSessions) {
                    $sub->whereIn('class_session_id', $facSessionIds)
                        ->orWhereIn('user_id', $participantIdsInFacSessions);
                });
            }
        }

        return $query
            ->with([
                'user:id,name,email',
                'assessment:id,title,type',
                'taskDefinition:id,title,due_at,grading_due_at,activity_class_id',
                'answers:id,evaluation_id,question_id,answer,score',
                'answers.question:id,prompt,type,weight',
            ])
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 ELSE 1 END")
            ->latest('submitted_at')
            ->get()
            ->each(function (EvaluationTask $eval) use ($user) {
                $submission = DB::table('task_submissions')
                    ->where('evaluation_id', $eval->id)
                    ->first(['id', 'mime', 'size']);

                $eval->setAttribute('has_submission', $submission !== null);
                $eval->setAttribute('can_grade', $user->can('grade', $eval));
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function gradeEvaluation(EvaluationTask $evaluation, array $data, User $actor): EvaluationTask
    {
        $isAmendment = $evaluation->finalized_at !== null || $evaluation->status === 'graded';
        abort_if($isAmendment && empty($data['reason']), 422, 'Alasan perubahan nilai wajib diisi.');

        $before = $evaluation->score;

        $evaluation->update([
            'score' => $data['score'],
            'feedback' => $data['feedback'] ?? $evaluation->feedback,
            'status' => 'graded',
            'graded_by' => $actor->id,
            'graded_at' => now(),
            'finalized_at' => $evaluation->finalized_at ?? now(),
        ]);

        DB::table('assessment_audits')->insert([
            'evaluation_id' => $evaluation->id,
            'actor_id' => $actor->id,
            'event' => $isAmendment ? 'score_amended' : 'score_graded',
            'before_score' => $before,
            'after_score' => $data['score'],
            'reason' => $data['reason'] ?? ($data['feedback'] ?? 'Penilaian fasilitator'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityId = $this->activityId($evaluation);

        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $isAmendment ? 'evaluation.score_amended' : 'evaluation.score_graded',
            'ip_address' => request()->ip(),
            'metadata' => json_encode([
                'evaluation_id' => $evaluation->id,
                'activity_id' => $activityId,
                'before_score' => $before,
                'after_score' => (float) $data['score'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->notifier->send(
            [$evaluation->user_id],
            $activityId,
            'grade_published',
            'Nilai Keluar',
            'Penilaian Anda telah diterbitkan dengan skor '.$data['score'].'.',
        );

        return $evaluation->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function gradeAnswer(EvaluationAnswer $answer, EvaluationTask $evaluation, array $data, User $actor): EvaluationTask
    {
        abort_unless((int) $answer->evaluation_id === (int) $evaluation->id, 404);

        $isAmendment = $evaluation->finalized_at !== null || $evaluation->status === 'graded';
        abort_if($isAmendment && empty($data['reason']), 422, 'Alasan perubahan nilai wajib diisi.');

        $beforeTotal = $evaluation->score;

        $answer->update(['score' => $data['score']]);

        $evaluation->update([
            'graded_by' => $actor->id,
            'feedback' => $data['feedback'] ?? $evaluation->feedback,
        ]);

        $this->scoring->recalculateTotal($evaluation, true);
        $fresh = $evaluation->fresh();

        DB::table('assessment_audits')->insert([
            'evaluation_id' => $evaluation->id,
            'actor_id' => $actor->id,
            'event' => $isAmendment ? 'essay_score_amended' : 'essay_score_graded',
            'before_score' => $beforeTotal,
            'after_score' => $fresh->score,
            'reason' => $data['reason'] ?? ($data['feedback'] ?? 'Penilaian soal uraian'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $isAmendment ? 'evaluation.answer_score_amended' : 'evaluation.answer_score_graded',
            'ip_address' => request()->ip(),
            'metadata' => json_encode([
                'evaluation_id' => $evaluation->id,
                'answer_id' => $answer->id,
                'before_score' => $beforeTotal,
                'after_score' => $fresh->score,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($fresh->status === 'graded') {
            $this->notifier->send(
                [$fresh->user_id],
                $this->activityId($fresh),
                'grade_published',
                'Nilai Tes Keluar',
                'Hasil penilaian tes Anda telah diterbitkan dengan skor '.$fresh->score.'.',
            );
        }

        return $fresh;
    }

    private function activityId(EvaluationTask $evaluation): int
    {
        return $evaluation->activity_id
            ?? $evaluation->assessment->activity_id
            ?? $evaluation->taskDefinition->activity_id;
    }
}
