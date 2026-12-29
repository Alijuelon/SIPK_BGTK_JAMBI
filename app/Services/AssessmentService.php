<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityClassMember;
use App\Models\ActivityScoreSetting;
use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentSetting;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AssessmentService
{
    public const QUESTION_TYPES = ['multiple_choice', 'essay', 'scale'];

    public const ASSESSMENT_TYPES = ['pre_test', 'post_test', 'survey'];

    public const STATUSES = ['draft', 'published', 'closed'];

    public function __construct(
        private readonly AssessmentScoringService $scoring,
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * Data halaman bank soal: assessment + soal + opsi + status kunci (batch, tanpa N+1).
     *
     * @return array<string, mixed>
     */
    public function indexData(Activity $activity): array
    {
        $assessments = Assessment::where('activity_id', $activity->id)
            ->with(['setting', 'questions.optionsList'])
            ->withCount(['questions', 'attempts'])
            ->orderBy('id')
            ->get();

        $questionIds = $assessments->flatMap(fn (Assessment $a) => $a->questions->pluck('id'))->all();
        $lockedIds = [];

        if ($questionIds !== []) {
            $lockedIds = collect()
                ->merge(DB::table('evaluation_answers')->whereIn('question_id', $questionIds)->distinct()->pluck('question_id'))
                ->merge(DB::table('survey_responses')->whereIn('question_id', $questionIds)->distinct()->pluck('question_id'))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();
        }

        $lockedLookup = array_flip($lockedIds);

        $assessments->each(function (Assessment $assessment) use ($lockedLookup) {
            $assessment->questions->each(function (AssessmentQuestion $q) use ($lockedLookup) {
                $q->makeVisible(['answer_key']);
                $q->optionsList->each->makeVisible(['is_correct', 'explanation']);
                $q->setAttribute('is_locked', $q->locked_at !== null || isset($lockedLookup[$q->id]));
            });
        });

        $scoreSetting = ActivityScoreSetting::firstOrNew(
            ['activity_id' => $activity->id],
            ['pre_test_weight' => 20, 'post_test_weight' => 40, 'task_weight' => 40],
        );

        return [
            'assessments' => $assessments,
            'scoreSetting' => $scoreSetting,
            'types' => self::ASSESSMENT_TYPES,
            'statuses' => self::STATUSES,
            'questionTypes' => self::QUESTION_TYPES,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveAssessment(Activity $activity, array $data, User $actor): Assessment
    {
        $assessment = null;
        $wasPublished = false;

        if (! empty($data['assessment_id'])) {
            $assessment = Assessment::where('activity_id', $activity->id)->findOrFail((int) $data['assessment_id']);
            $wasPublished = $assessment->status === 'published';
            $before = $assessment->only(['type', 'title', 'opens_at', 'closes_at', 'duration_minutes', 'status']);

            $assessment->update([
                'type' => $data['type'],
                'title' => $data['title'],
                'opens_at' => $data['opens_at'],
                'closes_at' => $data['closes_at'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'status' => $data['status'],
            ]);

            $this->audit($actor, 'assessment.updated', [
                'activity_id' => $activity->id,
                'assessment_id' => $assessment->id,
                'before' => $before,
                'after' => $assessment->only(['type', 'title', 'status', 'duration_minutes']),
            ]);
        } else {
            $assessment = Assessment::create([
                'activity_id' => $activity->id,
                'type' => $data['type'],
                'title' => $data['title'],
                'opens_at' => $data['opens_at'],
                'closes_at' => $data['closes_at'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'status' => $data['status'],
            ]);

            $this->audit($actor, 'assessment.created', [
                'activity_id' => $activity->id,
                'assessment_id' => $assessment->id,
                'type' => $assessment->type,
                'status' => $assessment->status,
            ]);
        }

        AssessmentSetting::updateOrCreate(
            ['assessment_id' => $assessment->id],
            [
                'max_attempts' => (int) ($data['max_attempts'] ?? 1),
                'duration_minutes' => (int) $data['duration_minutes'],
                'opens_at' => $data['opens_at'],
                'closes_at' => $data['closes_at'],
                'show_explanations' => (bool) ($data['show_explanations'] ?? false),
                'auto_submit' => (bool) ($data['auto_submit'] ?? true),
            ],
        );

        if ($assessment->status === 'published' && ! $wasPublished) {
            $participantIds = DB::table('applications')
                ->where('activity_id', $activity->id)
                ->where('status', 'active_participant')
                ->pluck('user_id');

            $this->notifier->send(
                $participantIds,
                $activity->id,
                'assessment_opened',
                'Tes / Survei Dibuka: '.$assessment->title,
                'Silakan kerjakan sebelum '.$assessment->closes_at->format('d M Y H:i').'.',
            );
        }

        return $assessment->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateScoreSettings(Activity $activity, array $data, User $actor): ActivityScoreSetting
    {
        $sum = round(
            (float) $data['pre_test_weight'] + (float) $data['post_test_weight'] + (float) $data['task_weight'],
            2,
        );
        abort_if(abs($sum - 100.0) > 0.01, 422, 'Total bobot pre-test, post-test, dan tugas harus tepat 100%.');

        $before = ActivityScoreSetting::where('activity_id', $activity->id)->first()?->only([
            'pre_test_weight', 'post_test_weight', 'task_weight',
        ]);

        $setting = ActivityScoreSetting::updateOrCreate(
            ['activity_id' => $activity->id],
            [
                'pre_test_weight' => $data['pre_test_weight'],
                'post_test_weight' => $data['post_test_weight'],
                'task_weight' => $data['task_weight'],
            ],
        );

        $this->audit($actor, 'activity_score_settings.updated', [
            'activity_id' => $activity->id,
            'before' => $before,
            'after' => $setting->only(['pre_test_weight', 'post_test_weight', 'task_weight']),
        ]);

        return $setting;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addQuestion(Assessment $assessment, array $data, User $actor): AssessmentQuestion
    {
        return DB::transaction(function () use ($assessment, $data, $actor) {
            $type = (string) $data['type'];
            $options = $this->normalizeOptions($assessment, $type, $data['options'] ?? []);
            $nextPos = (int) ($data['position'] ?? ((int) $assessment->questions()->max('position') + 1));

            $question = AssessmentQuestion::create([
                'assessment_id' => $assessment->id,
                'type' => $type,
                'allow_multiple' => $type === 'multiple_choice' ? (bool) ($data['allow_multiple'] ?? false) : false,
                'prompt' => $data['prompt'],
                'options' => $this->legacyOptionLabels($type, $options),
                'answer_key' => $this->answerKey($options),
                'weight' => $data['weight'],
                'position' => $nextPos,
                'created_by' => $actor->id,
            ]);

            $this->syncOptions($question, $options);

            $this->audit($actor, 'assessment_question.created', [
                'assessment_id' => $assessment->id,
                'question_id' => $question->id,
                'type' => $type,
            ]);

            return $question->fresh(['optionsList']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateQuestion(AssessmentQuestion $question, array $data, User $actor): AssessmentQuestion
    {
        abort_if($question->isLocked(), 422, 'Soal yang sudah dijawab peserta terkunci dan tidak dapat diubah.');

        return DB::transaction(function () use ($question, $data, $actor) {
            $assessment = $question->assessment()->firstOrFail();
            $type = (string) $question->type;
            $hasOptionsInput = array_key_exists('options', $data);
            $options = null;

            if ($type === 'multiple_choice' && $hasOptionsInput) {
                $options = $this->normalizeOptions($assessment, $type, $data['options'] ?? []);
            } elseif ($type === 'scale') {
                $options = $this->normalizeOptions($assessment, $type, []);
            }

            $update = [
                'prompt' => $data['prompt'],
                'weight' => $data['weight'],
                'position' => (int) $data['position'],
            ];

            if ($type === 'multiple_choice') {
                $update['allow_multiple'] = (bool) ($data['allow_multiple'] ?? false);
            }

            if ($options !== null) {
                $update['options'] = $this->legacyOptionLabels($type, $options);
                $update['answer_key'] = $this->answerKey($options);
            }

            $question->update($update);

            if ($type === 'multiple_choice' && $options !== null) {
                $question->optionsList()->delete();
                $this->syncOptions($question, $options);
            }

            $this->audit($actor, 'assessment_question.updated', [
                'assessment_id' => $assessment->id,
                'question_id' => $question->id,
            ]);

            return $question->fresh(['optionsList']);
        });
    }

    public function deleteQuestion(AssessmentQuestion $question, User $actor): void
    {
        abort_if($question->isLocked(), 422, 'Soal yang sudah dijawab peserta terkunci dan tidak dapat dihapus.');

        $assessmentId = $question->assessment_id;
        $questionId = $question->id;
        $question->delete();

        $this->audit($actor, 'assessment_question.deleted', [
            'assessment_id' => $assessmentId,
            'question_id' => $questionId,
        ]);
    }

    public function duplicateQuestion(AssessmentQuestion $question, User $actor): AssessmentQuestion
    {
        $assessment = $question->assessment()->firstOrFail();

        return DB::transaction(function () use ($question, $assessment, $actor) {
            $nextPos = max(0, (int) $assessment->questions()->max('position') + 1);
            $copy = $question->replicate(['locked_at']);
            $copy->position = $nextPos;
            $copy->created_by = $actor->id;
            $copy->save();

            foreach ($question->optionsList()->get() as $opt) {
                $optCopy = $opt->replicate();
                $optCopy->question_id = $copy->id;
                $optCopy->save();
            }

            $this->audit($actor, 'assessment_question.duplicated', [
                'assessment_id' => $assessment->id,
                'source_question_id' => $question->id,
                'question_id' => $copy->id,
            ]);

            return $copy->fresh(['optionsList']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function previewData(Assessment $assessment): array
    {
        $questions = $assessment->questions()
            ->with(['optionsList' => fn ($q) => $q->select('id', 'question_id', 'label', 'value', 'position')])
            ->get(['id', 'assessment_id', 'type', 'allow_multiple', 'prompt', 'options', 'weight', 'position'])
            ->each(function (AssessmentQuestion $q) {
                $q->makeHidden(['answer_key']);
                $q->optionsList->each->makeHidden(['is_correct', 'explanation']);
            });

        return [
            'assessment' => $assessment->only(['id', 'activity_id', 'type', 'title', 'duration_minutes', 'opens_at', 'closes_at']),
            'questions' => $questions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function instructionsData(Assessment $assessment, User $user): array
    {
        $setting = $assessment->setting;
        $maxAttempts = $setting->max_attempts ?? 1;

        $attempts = EvaluationTask::where('assessment_id', $assessment->id)
            ->where('user_id', $user->id)
            ->orderBy('attempt_number')
            ->get(['id', 'attempt_number', 'status', 'score', 'started_at', 'submitted_at', 'expires_at', 'auto_submitted']);

        $hasInProgress = $attempts->contains(fn ($a) => $a->status === 'in_progress');

        return [
            'assessment' => [
                'id' => $assessment->id,
                'activity_id' => $assessment->activity_id,
                'type' => $assessment->type,
                'title' => $assessment->title,
                'opens_at' => $setting->opens_at ?? $assessment->opens_at,
                'closes_at' => $setting->closes_at ?? $assessment->closes_at,
                'duration_minutes' => $setting->duration_minutes ?? $assessment->duration_minutes,
                'max_attempts' => $maxAttempts,
                'question_count' => $assessment->questions()->count(),
                'is_open' => $this->isWindowOpen($assessment),
            ],
            'attempts' => $attempts,
            'canStart' => $assessment->status === 'published'
                && $this->isWindowOpen($assessment)
                && ($hasInProgress || $attempts->count() < $maxAttempts),
        ];
    }

    public function startOrResume(Assessment $assessment, User $user, ?int $classSessionId = null): EvaluationTask
    {
        abort_if($assessment->status === 'draft', 403, 'Tes belum dibuka.');
        abort_if($assessment->status === 'closed', 422, 'Tes sudah ditutup.');
        abort_unless($this->isWindowOpen($assessment), 422, 'Di luar jadwal pelaksanaan tes.');
        abort_if($assessment->questions()->doesntExist(), 422, 'Tes belum memiliki soal.');

        $inProgress = EvaluationTask::where('user_id', $user->id)
            ->where('assessment_id', $assessment->id)
            ->where('status', 'in_progress')
            ->first();

        if ($inProgress) {
            if (filled($inProgress->expires_at) && now()->greaterThan($inProgress->expires_at)) {
                $this->finalize($inProgress, true);
            } else {
                return $inProgress;
            }
        }

        $setting = $assessment->setting;
        $maxAttempts = $setting->max_attempts ?? 1;
        $existingCount = EvaluationTask::where('user_id', $user->id)
            ->where('assessment_id', $assessment->id)
            ->count();

        abort_if($existingCount >= $maxAttempts, 422, 'Batas jumlah percobaan tes telah tercapai.');

        $duration = $setting->duration_minutes ?? $assessment->duration_minutes;
        $closesAt = $setting->closes_at ?? $assessment->closes_at;
        $expiresAt = now()->addMinutes((int) $duration);
        if ($closesAt->lessThan($expiresAt)) {
            $expiresAt = $closesAt;
        }

        $classId = ActivityClassMember::where('activity_id', $assessment->activity_id)
            ->where('user_id', $user->id)
            ->value('activity_class_id');

        $sessionId = $classSessionId ?? DB::table('class_session_participants')
            ->join('class_sessions', 'class_sessions.id', '=', 'class_session_participants.class_session_id')
            ->where('class_sessions.activity_id', $assessment->activity_id)
            ->where('class_session_participants.user_id', $user->id)
            ->value('class_sessions.id');

        return EvaluationTask::create([
            'user_id' => $user->id,
            'activity_id' => $assessment->activity_id,
            'activity_class_id' => $classId,
            'class_session_id' => $sessionId,
            'assessment_id' => $assessment->id,
            'evaluation_type' => 'assessment',
            'attempt_number' => $existingCount + 1,
            'server_started_at' => now(),
            'started_at' => now(),
            'expires_at' => $expiresAt,
            'status' => 'in_progress',
        ]);
    }

    /**
     * Simpan jawaban satu soal. Mengembalikan false bila waktu habis dan
     * percobaan langsung dikumpulkan otomatis.
     */
    public function saveAnswer(EvaluationTask $attempt, int $questionId, ?string $answer): bool
    {
        abort_unless($attempt->status === 'in_progress', 422, 'Tes sudah dikumpulkan.');

        if ($attempt->expires_at && now()->greaterThan($attempt->expires_at)) {
            $this->finalize($attempt, true);

            return false;
        }

        $question = AssessmentQuestion::where('id', $questionId)
            ->where('assessment_id', $attempt->assessment_id)
            ->firstOrFail();

        if ($question->type === 'scale' && $answer !== null && $answer !== '') {
            abort_unless(is_numeric($answer) && (int) $answer >= 1 && (int) $answer <= 5, 422, 'Jawaban skala harus 1 sampai 5.');
        }

        if ($question->type === 'multiple_choice' && ! $question->allow_multiple && $answer !== null && $answer !== '') {
            $decoded = json_decode($answer, true);
            if (is_array($decoded)) {
                $answer = isset($decoded[0]) ? (string) $decoded[0] : null;
            }
        }

        EvaluationAnswer::updateOrCreate(
            ['evaluation_id' => $attempt->id, 'question_id' => $question->id],
            ['answer' => $answer],
        );

        if ($question->locked_at === null) {
            $question->update(['locked_at' => now()]);
        }

        return true;
    }

    public function finalize(EvaluationTask $attempt, bool $autoSubmitted = false): EvaluationTask
    {
        return DB::transaction(function () use ($attempt, $autoSubmitted) {
            $locked = EvaluationTask::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'in_progress') {
                return $locked;
            }

            $locked->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'server_submitted_at' => now(),
                'auto_submitted' => $autoSubmitted,
            ]);

            $this->lockQuestions($locked->assessment_id);

            return $this->scoring->gradeAttempt($locked);
        });
    }

    public function lockQuestions(int $assessmentId): void
    {
        AssessmentQuestion::where('assessment_id', $assessmentId)
            ->whereNull('locked_at')
            ->update(['locked_at' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function attemptPayload(Assessment $assessment, EvaluationTask $attempt): array
    {
        $setting = $assessment->setting;
        $showExplanations = (bool) ($setting->show_explanations ?? false) && $attempt->status !== 'in_progress';

        $questions = $assessment->questions()
            ->with(['optionsList' => function ($q) use ($showExplanations) {
                $cols = ['id', 'question_id', 'label', 'value', 'position'];
                if ($showExplanations) {
                    $cols[] = 'is_correct';
                    $cols[] = 'explanation';
                }
                $q->select($cols);
            }])
            ->get(['id', 'assessment_id', 'type', 'allow_multiple', 'prompt', 'options', 'weight', 'position'])
            ->each(function (AssessmentQuestion $q) use ($showExplanations) {
                $q->makeHidden(['answer_key']);
                if (! $showExplanations) {
                    $q->optionsList->each->makeHidden(['is_correct', 'explanation']);
                } else {
                    $q->optionsList->each->makeVisible(['is_correct', 'explanation']);
                }
            });

        $answers = EvaluationAnswer::where('evaluation_id', $attempt->id)
            ->get(['id', 'question_id', 'answer', 'score'])
            ->keyBy('question_id');

        $remainingSeconds = $attempt->status === 'in_progress' && $attempt->expires_at
            ? max(0, (int) now()->diffInSeconds($attempt->expires_at, false))
            : 0;

        return [
            'assessment' => [
                'id' => $assessment->id,
                'activity_id' => $assessment->activity_id,
                'type' => $assessment->type,
                'title' => $assessment->title,
                'duration_minutes' => $setting->duration_minutes ?? $assessment->duration_minutes,
                'opens_at' => $setting->opens_at ?? $assessment->opens_at,
                'closes_at' => $setting->closes_at ?? $assessment->closes_at,
                'show_explanations' => $showExplanations,
            ],
            'questions' => $questions,
            'answers' => $answers,
            'attempt' => $attempt->only([
                'id', 'assessment_id', 'attempt_number', 'status', 'score',
                'started_at', 'submitted_at', 'expires_at', 'auto_submitted',
            ]),
            'remainingSeconds' => $remainingSeconds,
        ];
    }

    public function isWindowOpen(Assessment $assessment): bool
    {
        $opens = $assessment->setting->opens_at ?? $assessment->opens_at;
        $closes = $assessment->setting->closes_at ?? $assessment->closes_at;

        return now()->between($opens, $closes);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawOptions
     * @return array<int, array{label: string, value: string, is_correct: bool, explanation: ?string}>
     */
    private function normalizeOptions(Assessment $assessment, string $type, array $rawOptions): array
    {
        if ($type === 'scale') {
            return [];
        }

        if ($type === 'essay') {
            return [];
        }

        $options = [];
        $used = [];

        foreach (array_values($rawOptions) as $idx => $opt) {
            $label = trim((string) ($opt['label'] ?? ''));
            if ($label === '') {
                abort(422, 'Label opsi wajib diisi.');
            }

            $value = trim((string) ($opt['value'] ?? ''));
            if ($value === '' || in_array($value, $used, true)) {
                $value = (string) ($idx + 1);
                while (in_array($value, $used, true)) {
                    $value .= '_';
                }
            }
            $used[] = $value;

            $options[] = [
                'label' => $label,
                'value' => $value,
                'is_correct' => isset($opt['is_correct']) && filter_var($opt['is_correct'], FILTER_VALIDATE_BOOLEAN),
                'explanation' => isset($opt['explanation']) ? (string) $opt['explanation'] : null,
            ];
        }

        if (count($options) < 2) {
            abort(422, 'Soal pilihan ganda minimal memiliki 2 opsi.');
        }

        if ($assessment->type !== 'survey' && ! collect($options)->contains(fn ($o) => $o['is_correct'])) {
            abort(422, 'Pilih minimal satu jawaban benar.');
        }

        if ($assessment->type === 'survey') {
            $options = array_map(fn ($o) => [...$o, 'is_correct' => false], $options);
        }

        return $options;
    }

    /**
     * @param  array<int, array{label: string, value: string, is_correct: bool, explanation: ?string}>  $options
     * @return array<int, string>|null
     */
    private function legacyOptionLabels(string $type, array $options): ?array
    {
        if ($type === 'multiple_choice') {
            return array_values(array_map(fn ($o) => $o['label'], $options));
        }

        if ($type === 'scale') {
            return ['1', '2', '3', '4', '5'];
        }

        return null;
    }

    /**
     * @param  array<int, array{label: string, value: string, is_correct: bool, explanation: ?string}>  $options
     */
    private function answerKey(array $options): ?string
    {
        $correct = array_values(array_map(
            fn ($o) => (string) $o['value'],
            array_filter($options, fn ($o) => $o['is_correct']),
        ));

        return $correct !== [] ? (string) json_encode($correct) : null;
    }

    /**
     * @param  array<int, array{label: string, value: string, is_correct: bool, explanation: ?string}>  $options
     */
    private function syncOptions(AssessmentQuestion $question, array $options): void
    {
        foreach ($options as $idx => $opt) {
            QuestionOption::create([
                'question_id' => $question->id,
                'label' => $opt['label'],
                'value' => $opt['value'],
                'position' => $idx + 1,
                'is_correct' => $opt['is_correct'],
                'explanation' => $opt['explanation'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(User $actor, string $event, array $metadata): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode($metadata),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
