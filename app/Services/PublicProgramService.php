<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class PublicProgramService
{
    private const STATUSES = ['open', 'ongoing', 'completed'];

    /** @return Builder<Activity> */
    private function baseQuery(): Builder
    {
        return Activity::query()
            ->where('approval_status', 'approved')
            ->whereIn('status', self::STATUSES)
            ->withCount([
                'applications as registered_count' => fn (Builder $query) => $query->whereIn('status', ['selected', 'active_participant', 'passed']),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Activity>
     */
    public function paginate(array $filters, int $perPage = 6): LengthAwarePaginator
    {
        $search = trim((string) ($filters['q'] ?? ''));

        return $this->baseQuery()
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.$search.'%';
                $query->where(fn (Builder $inner) => $inner
                    ->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('type', 'like', $term)
                    ->orWhere('location', 'like', $term)
                    ->orWhere('region', 'like', $term)
                    ->orWhere('level', 'like', $term)
                    ->orWhere('gtk_type', 'like', $term));
            })
            ->when(filled($filters['level'] ?? null), fn (Builder $query) => $query->where('level', $filters['level']))
            ->when(filled($filters['region'] ?? null), fn (Builder $query) => $query->where('region', $filters['region']))
            ->when(filled($filters['gtk_type'] ?? null), fn (Builder $query) => $query->where('gtk_type', $filters['gtk_type']))
            ->when(filled($filters['mode'] ?? null), fn (Builder $query) => $query->where('mode', $filters['mode']))
            ->orderByDesc('registration_opens_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array{levels: array<int, string>, regions: array<int, string>, gtk_types: array<int, string>, modes: array<int, string>} */
    public function filterOptions(): array
    {
        $rows = $this->baseQuery()
            ->toBase()
            ->select('level', 'region', 'gtk_type', 'mode')
            ->distinct()
            ->get();

        $unique = fn (string $column) => $rows->pluck($column)->filter()->unique()->sort()->values()->all();

        return [
            'levels' => $unique('level'),
            'regions' => $unique('region'),
            'gtk_types' => $unique('gtk_type'),
            'modes' => $unique('mode'),
        ];
    }

    public function find(int $id): Activity
    {
        return $this->baseQuery()->findOrFail($id);
    }

    /** @return Collection<int, Activity> */
    public function openPrograms(int $limit = 3): Collection
    {
        return $this->baseQuery()
            ->where('status', 'open')
            ->orderByDesc('registration_opens_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
