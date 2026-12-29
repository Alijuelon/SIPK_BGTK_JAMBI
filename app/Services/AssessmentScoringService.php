<?php

namespace App\Services;

use App\Models\AssessmentQuestion;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;

class AssessmentScoringService
{
    public function gradeAttempt(EvaluationTask $attempt): EvaluationTask
    {
        $questions = AssessmentQuestion::where('assessment_id', $attempt->assessment_id)
            ->with('optionsList')
            ->get()
            ->keyBy('id');

        $answers = EvaluationAnswer::where('evaluation_id', $attempt->id)->get()->keyBy('question_id');
        $hasManual = false;

        foreach ($questions as $question) {
            $answer = $answers->get($question->id);
            if ($question->type === 'multiple_choice') {
                $score = $this->scoreMultipleChoice($question, $answer?->answer);
                if ($answer) {
                    $answer->update(['score' => $score]);
                } else {
                    EvaluationAnswer::create([
                        'evaluation_id' => $attempt->id,
                        'question_id' => $question->id,
                        'answer' => null,
                        'score' => 0,
                    ]);
                }
            } elseif ($question->type === 'essay') {
                if ($answer?->score === null) {
                    $hasManual = true;
                }
            } elseif ($question->type === 'scale') {
                if ($answer && is_numeric($answer->answer)) {
                    $answer->update(['score' => (float) $answer->answer]);
                }
            }
        }

        $this->recalculateTotal($attempt, ! $hasManual);

        return $attempt->fresh();
    }

    public function recalculateTotal(EvaluationTask $attempt, bool $finalizeIfComplete = true): void
    {
        $questions = AssessmentQuestion::where('assessment_id', $attempt->assessment_id)->get();
        if ($questions->isEmpty()) {
            return;
        }

        $answers = EvaluationAnswer::where('evaluation_id', $attempt->id)->get()->keyBy('question_id');
        $totalWeight = 0.0;
        $weightedSum = 0.0;
        $allGraded = true;

        foreach ($questions as $q) {
            $ans = $answers->get($q->id);
            if ($q->type === 'essay' && ($ans === null || $ans->score === null)) {
                $allGraded = false;

                continue;
            }
            $weight = max(0.01, (float) $q->weight);
            $score = (float) ($ans?->score ?? 0);
            $weightedSum += $score * $weight;
            $totalWeight += $weight;
        }

        $final = $totalWeight > 0 ? round($weightedSum / $totalWeight, 2) : 0.0;
        $payload = ['score' => $final];
        if ($finalizeIfComplete && $allGraded && $attempt->status !== 'in_progress') {
            $payload['status'] = 'graded';
            $payload['graded_at'] = $attempt->graded_at ?? now();
            $payload['finalized_at'] = $attempt->finalized_at ?? now();
        }

        $attempt->update($payload);
    }

    private function scoreMultipleChoice(AssessmentQuestion $question, ?string $rawAnswer): float
    {
        if ($rawAnswer === null || $rawAnswer === '') {
            return 0.0;
        }

        $correctValues = $question->optionsList->where('is_correct', true)->pluck('value')->values()->all();
        if ($correctValues === [] && $question->answer_key) {
            $decoded = json_decode((string) $question->answer_key, true);
            $correctValues = is_array($decoded) ? $decoded : [(string) $question->answer_key];
        }

        if ($correctValues === []) {
            return 0.0;
        }

        $decodedAns = json_decode($rawAnswer, true);
        $selected = is_array($decodedAns) ? array_map('strval', $decodedAns) : [(string) $rawAnswer];
        $selected = array_values(array_unique(array_filter($selected, fn ($v) => $v !== '')));
        $correct = array_values(array_unique(array_map('strval', $correctValues)));
        sort($selected);
        sort($correct);

        return $selected === $correct ? 100.0 : 0.0;
    }
}
