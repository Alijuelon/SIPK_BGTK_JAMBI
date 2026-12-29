<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\SurveyCompletion;
use App\Models\SurveyResponse;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class SurveyService
{
    /**
     * @return array<string, mixed>
     */
    public function showData(Assessment $assessment, User $user): array
    {
        $completed = SurveyCompletion::where('assessment_id', $assessment->id)
            ->where('user_id', $user->id)
            ->exists();

        $questions = $assessment->questions()
            ->with(['optionsList' => fn ($q) => $q->select('id', 'question_id', 'label', 'value', 'position')])
            ->get(['id', 'assessment_id', 'type', 'prompt', 'options', 'position']);

        $opens = $assessment->setting->opens_at ?? $assessment->opens_at;
        $closes = $assessment->setting->closes_at ?? $assessment->closes_at;
        $isOpen = now()->between($opens, $closes);

        return [
            'assessment' => [
                'id' => $assessment->id,
                'activity_id' => $assessment->activity_id,
                'title' => $assessment->title,
                'opens_at' => $opens,
                'closes_at' => $closes,
            ],
            'questions' => $questions,
            'completed' => $completed,
            'isOpen' => $isOpen,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     */
    public function submit(Assessment $assessment, array $answers, User $user): void
    {
        $opens = $assessment->setting->opens_at ?? $assessment->opens_at;
        $closes = $assessment->setting->closes_at ?? $assessment->closes_at;
        abort_unless(
            now()->between($opens, $closes),
            422,
            'Survei di luar jadwal.',
        );

        $already = SurveyCompletion::where('assessment_id', $assessment->id)
            ->where('user_id', $user->id)
            ->exists();
        abort_if($already, 409, 'Anda sudah mengisi survei ini.');

        $questions = $assessment->questions()
            ->get(['id', 'type'])
            ->keyBy('id');

        $rows = [];
        foreach ($answers as $row) {
            $questionId = (int) ($row['question_id'] ?? 0);
            $question = $questions->get($questionId);
            if (! $question) {
                continue;
            }

            $scale = isset($row['scale_value']) && $row['scale_value'] !== ''
                ? (int) $row['scale_value']
                : null;
            $answer = isset($row['answer']) && $row['answer'] !== '' ? (string) $row['answer'] : null;
            $comment = isset($row['comment']) && $row['comment'] !== '' ? (string) $row['comment'] : null;

            if ($question->type === 'scale') {
                if ($scale !== null) {
                    abort_unless($scale >= 1 && $scale <= 5, 422, 'Nilai skala harus 1 sampai 5.');
                } elseif ($answer !== null && is_numeric($answer)) {
                    $scale = (int) $answer;
                    abort_unless($scale >= 1 && $scale <= 5, 422, 'Nilai skala harus 1 sampai 5.');
                }
            }

            if ($scale === null && $answer === null && $comment === null) {
                continue;
            }

            $rows[] = [
                'question_id' => $questionId,
                'answer' => $question->type === 'scale' ? null : $answer,
                'scale_value' => $scale,
                'comment' => $comment,
            ];
        }

        abort_if($rows === [], 422, 'Jawaban survei tidak valid.');

        try {
            DB::transaction(function () use ($assessment, $user, $rows) {
                SurveyCompletion::create([
                    'assessment_id' => $assessment->id,
                    'activity_id' => $assessment->activity_id,
                    'user_id' => $user->id,
                    'completed_at' => now(),
                ]);

                foreach ($rows as $row) {
                    // Sengaja tanpa user_id/application_id agar jawaban tetap anonim.
                    SurveyResponse::create([
                        'assessment_id' => $assessment->id,
                        'activity_id' => $assessment->activity_id,
                        'question_id' => $row['question_id'],
                        'answer' => $row['answer'],
                        'scale_value' => $row['scale_value'],
                        'comment' => $row['comment'],
                    ]);
                }

                AssessmentQuestion::where('assessment_id', $assessment->id)
                    ->whereNull('locked_at')
                    ->update(['locked_at' => now()]);

                DB::table('audit_logs')->insert([
                    'user_id' => $user->id,
                    'event' => 'survey.submitted',
                    'ip_address' => request()->ip(),
                    'metadata' => json_encode([
                        'assessment_id' => $assessment->id,
                        'activity_id' => $assessment->activity_id,
                        'answer_count' => count($rows),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (QueryException $e) {
            abort_if(
                SurveyCompletion::where('assessment_id', $assessment->id)->where('user_id', $user->id)->exists(),
                409,
                'Anda sudah mengisi survei ini.',
            );

            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function results(Assessment $assessment): array
    {
        $respondentCount = SurveyCompletion::where('assessment_id', $assessment->id)->count();

        $questions = $assessment->questions()
            ->get(['id', 'type', 'prompt', 'position'])
            ->map(function (AssessmentQuestion $q) use ($assessment) {
                $responses = SurveyResponse::where('assessment_id', $assessment->id)
                    ->where('question_id', $q->id)
                    ->get(['answer', 'scale_value', 'comment']);

                $scaleResponses = $responses->whereNotNull('scale_value');

                $distribution = [];
                foreach (range(1, 5) as $value) {
                    $distribution[$value] = $scaleResponses->where('scale_value', $value)->count();
                }

                $answerCounts = $responses
                    ->whereNotNull('answer')
                    ->groupBy('answer')
                    ->map->count()
                    ->all();

                $avgScale = $scaleResponses->avg('scale_value');

                return [
                    'id' => $q->id,
                    'type' => $q->type,
                    'prompt' => $q->prompt,
                    'response_count' => $responses->count(),
                    'average_scale' => $avgScale !== null ? round((float) $avgScale, 2) : null,
                    'scale_distribution' => $distribution,
                    'answer_distribution' => $answerCounts,
                    'comments' => $responses->pluck('comment')->filter()->values()->all(),
                ];
            });

        return [
            'assessment' => $assessment->only(['id', 'activity_id', 'title']),
            'respondentCount' => $respondentCount,
            'questions' => $questions,
        ];
    }
}
