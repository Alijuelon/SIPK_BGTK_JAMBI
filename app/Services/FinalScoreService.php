<?php

namespace App\Services;

use App\Models\ActivityScoreSetting;
use App\Models\EvaluationTask;

class FinalScoreService
{
    /**
     * Assumption: weights default to pre_test=20, post_test=40, task=40 (overridable via activity_score_settings)
     * and are normalized across components that already have a score.
     */
    public function breakdown(string $userId, int $activityId): array
    {
        $setting = ActivityScoreSetting::where('activity_id', $activityId)->first();
        $weights = [
            'pretest' => $setting?->pre_test_weight ?? 20.0,
            'posttest' => $setting?->post_test_weight ?? 40.0,
            'task' => $setting?->task_weight ?? 40.0,
        ];

        $assessmentRows = EvaluationTask::query()
            ->where('user_id', $userId)
            ->whereHas('assessment', fn ($q) => $q->where('activity_id', $activityId))
            ->whereNotNull('score')
            ->with('assessment:id,type')
            ->get();

        $preScores = [];
        $postScores = [];
        foreach ($assessmentRows as $row) {
            $type = strtolower((string) $row->assessment?->type);
            if (str_contains($type, 'pre')) {
                $preScores[] = (float) $row->score;
            } elseif (str_contains($type, 'post')) {
                $postScores[] = (float) $row->score;
            }
        }

        $taskScores = EvaluationTask::query()
            ->where('user_id', $userId)
            ->where(function ($q) use ($activityId) {
                $q->whereHas('taskDefinition', fn ($sub) => $sub->where('activity_id', $activityId))
                    ->orWhereHas('session', fn ($sub) => $sub->where('activity_id', $activityId)->whereNotNull('task_id'));
            })
            ->whereNotNull('score')
            ->pluck('score')
            ->map(fn ($s) => (float) $s)
            ->all();

        $pre = $preScores !== [] ? round(max($preScores), 2) : null;
        $post = $postScores !== [] ? round(max($postScores), 2) : null;
        $task = $taskScores !== [] ? round(array_sum($taskScores) / count($taskScores), 2) : null;

        $sum = 0.0;
        $activeWeight = 0.0;
        foreach (['pretest' => $pre, 'posttest' => $post, 'task' => $task] as $key => $val) {
            if ($val !== null && $weights[$key] > 0) {
                $sum += $val * $weights[$key];
                $activeWeight += $weights[$key];
            }
        }

        return [
            'pretest' => $pre,
            'posttest' => $post,
            'task_average' => $task,
            'final_score' => $activeWeight > 0 ? round($sum / $activeWeight, 2) : null,
            'weights' => $weights,
        ];
    }

    public function calculate(string $userId, int $activityId): ?float
    {
        return $this->breakdown($userId, $activityId)['final_score'];
    }
}
