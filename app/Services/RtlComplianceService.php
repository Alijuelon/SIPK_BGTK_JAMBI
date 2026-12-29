<?php

namespace App\Services;

use App\Models\Activity;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RtlComplianceService
{
    public function __construct(private RtlService $rtl) {}

    /**
     * @param  array{state?:string,class_id?:int|string|null,search?:string|null}  $filters
     * @return Collection<int, \stdClass>
     */
    public function rows(Activity $activity, array $filters = []): Collection
    {
        $rows = DB::table('evaluations_and_tasks as e')
            ->join('users', 'users.id', '=', 'e.user_id')
            ->leftJoin('activity_classes as c', 'c.id', '=', 'e.activity_class_id')
            ->leftJoin('users as graders', 'graders.id', '=', 'e.graded_by')
            ->where('e.task_type', 'rtl')
            ->where('e.activity_id', $activity->id)
            ->select(
                'e.id',
                'e.user_id',
                'e.activity_id',
                'e.activity_class_id',
                'e.status',
                'e.is_late',
                'e.title',
                'e.plan_text',
                'e.implementation_text',
                'e.result_text',
                'e.submitted_at',
                'e.score',
                'e.feedback',
                'e.graded_at',
                'e.finalized_at',
                'e.revision_count',
                'e.revision_requested_at',
                'e.revision_due_at',
                'users.name as participant_name',
                'users.email as participant_email',
                'c.name as class_name',
                'graders.name as grader_name',
            )
            ->selectSub(
                DB::table('rtl_attachments')->selectRaw('count(*)')->whereColumn('rtl_attachments.evaluation_id', 'e.id'),
                'attachments_count',
            )
            ->orderBy('users.name')
            ->get();

        $attachmentsByEvaluation = DB::table('rtl_attachments')
            ->whereIn('evaluation_id', $rows->pluck('id')->all())
            ->orderBy('id')
            ->get(['id', 'evaluation_id', 'original_name', 'mime', 'size'])
            ->groupBy('evaluation_id');

        $stateFilter = $filters['state'] ?? null;
        $classFilter = $filters['class_id'] ?? null;
        $search = isset($filters['search']) ? mb_strtolower(trim((string) $filters['search'])) : null;

        return $rows->map(function ($row) use ($activity, $attachmentsByEvaluation) {
            $state = $this->rtl->stateFor($row, $activity);
            $row->state = $state;
            $row->state_label = $this->rtl->stateLabel($state);
            $row->score_label = $this->rtl->formatScore($row->score);
            $row->attachments_count = (int) $row->attachments_count;
            $row->attachments = $attachmentsByEvaluation->get($row->id, collect())
                ->map(fn ($a) => [
                    'id' => (int) $a->id,
                    'original_name' => (string) $a->original_name,
                    'mime' => (string) $a->mime,
                    'size' => (int) $a->size,
                    'url' => '/rtl/bukti/'.$a->id.'/unduh',
                ])
                ->values()
                ->all();
            foreach (['submitted_at', 'graded_at', 'finalized_at', 'revision_requested_at', 'revision_due_at'] as $column) {
                $row->{$column} = $row->{$column} ? Carbon::parse((string) $row->{$column})->toIso8601String() : null;
            }

            return $row;
        })->filter(function ($row) use ($stateFilter, $classFilter, $search) {
            if ($stateFilter && $row->state !== $stateFilter) {
                return false;
            }
            if ($classFilter && (int) $row->activity_class_id !== (int) $classFilter) {
                return false;
            }
            if ($search !== null && $search !== '') {
                return str_contains(mb_strtolower((string) $row->participant_name), $search)
                    || str_contains(mb_strtolower((string) $row->participant_email), $search);
            }

            return true;
        })->values();
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<string, int>
     */
    public function summary(Collection $rows): array
    {
        $summary = ['total' => $rows->count()];
        foreach (array_keys(RtlService::STATE_LABELS) as $state) {
            $summary[$state] = 0;
        }
        foreach ($rows as $row) {
            $summary[$row->state] = ($summary[$row->state] ?? 0) + 1;
        }

        return $summary;
    }

    /**
     * Ringkasan kepatuhan RTL seluruh kegiatan untuk dashboard Pimpinan (Prompt 6).
     *
     * @return array<int, array{status:string,label:string,total:int}>
     */
    public function globalStats(): array
    {
        $rows = DB::table('evaluations_and_tasks as e')
            ->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->where('e.task_type', 'rtl')
            ->select('e.id', 'e.activity_id', 'e.status', 'e.is_late', 'a.rtl_due_date')
            ->get();

        $counts = array_fill_keys(array_keys(RtlService::STATE_LABELS), 0);
        foreach ($rows as $row) {
            $state = $this->rtl->stateFor($row, $row);
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }

        $result = [];
        foreach (RtlService::STATE_LABELS as $state => $label) {
            $result[] = ['status' => $state, 'label' => $label, 'total' => $counts[$state] ?? 0];
        }

        return $result;
    }

    /** @return array<int, array{id:int,name:string}> */
    public function classes(Activity $activity): array
    {
        return DB::table('activity_classes')
            ->where('activity_id', $activity->id)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name])
            ->all();
    }
}
