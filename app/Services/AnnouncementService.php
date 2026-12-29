<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnnouncementService
{
    /** @return Collection<int, \stdClass> */
    public function list(): Collection
    {
        return DB::table('announcements')->latest()->get();
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): int
    {
        $id = DB::table('announcements')->insertGetId($data + [
            'slug' => Str::slug((string) $data['title']).'-'.Str::random(5),
            'author_id' => $actor->id,
            'published_at' => ($data['status'] ?? 'draft') === 'published' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit($actor, 'announcement.created', $id, null, $data + ['id' => $id], null);

        return $id;
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data, User $actor): void
    {
        $before = DB::table('announcements')->where('id', $id)->first();
        abort_if($before === null, 404);

        DB::table('announcements')->where('id', $id)->update($data + [
            'published_at' => ($data['status'] ?? 'draft') === 'published' ? ($before->published_at ?? now()) : null,
            'updated_at' => now(),
        ]);

        $after = DB::table('announcements')->where('id', $id)->first();
        $this->audit($actor, 'announcement.updated', $id, (array) $before, (array) $after, null);
    }

    public function delete(int $id, User $actor): void
    {
        $before = DB::table('announcements')->where('id', $id)->first();
        abort_if($before === null, 404);

        DB::table('announcements')->where('id', $id)->delete();

        $this->audit($actor, 'announcement.deleted', $id, (array) $before, null, null);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $actor, string $event, int $id, ?array $before, ?array $after, ?string $ip): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => $ip ?? request()->ip(),
            'metadata' => json_encode(['announcement_id' => $id]),
            'before_values' => $before ? json_encode($before) : null,
            'after_values' => $after ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
