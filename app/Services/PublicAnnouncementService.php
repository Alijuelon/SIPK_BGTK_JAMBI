<?php

namespace App\Services;

use App\Models\Announcement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class PublicAnnouncementService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Announcement>
     */
    public function paginate(array $filters, int $perPage = 6): LengthAwarePaginator
    {
        $search = trim((string) ($filters['q'] ?? ''));

        return Announcement::query()
            ->published()
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.$search.'%';
                $query->where(fn (Builder $inner) => $inner
                    ->where('title', 'like', $term)
                    ->orWhere('summary', 'like', $term)
                    ->orWhere('body', 'like', $term));
            })
            ->when(filled($filters['category'] ?? null), fn (Builder $query) => $query->where('category', $filters['category']))
            ->orderByDesc('pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array<int, string> */
    public function categories(): array
    {
        return Announcement::query()
            ->published()
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }

    public function find(string $key): Announcement
    {
        $query = Announcement::query()->published();
        $announcement = is_numeric($key)
            ? $query->whereKey($key)->first()
            : $query->where('slug', $key)->first();

        abort_if($announcement === null, 404);

        return $announcement;
    }

    /** @return Collection<int, Announcement> */
    public function related(Announcement $announcement, int $limit = 3)
    {
        return Announcement::query()
            ->published()
            ->where('category', $announcement->category)
            ->whereKeyNot($announcement->id)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Announcement> */
    public function latest(int $limit = 3)
    {
        return Announcement::query()
            ->published()
            ->orderByDesc('pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
