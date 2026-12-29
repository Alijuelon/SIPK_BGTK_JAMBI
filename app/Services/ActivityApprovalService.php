<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ActivityApprovalService
{
    public function approve(Activity $activity, User $actor): void
    {
        DB::transaction(function () use ($activity, $actor) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->approval_status === 'pending_approval', 409, 'Kegiatan tidak sedang menunggu persetujuan.');
            abort_if($locked->created_by === $actor->id, 403, 'Pembuat kegiatan tidak dapat menyetujui kegiatannya sendiri.');
            abort_if($locked->budget_validated_at === null, 422, 'Pagu anggaran belum divalidasi oleh Panitia Keuangan. Validasi pagu terlebih dahulu sebelum persetujuan Pimpinan.');

            $before = $this->snapshot($locked);
            DB::table('activities')->where('id', $locked->id)->update([
                'approval_status' => 'approved',
                'status' => 'open',
                'approved_at' => now(),
                'approved_by' => $actor->id,
                'return_reason' => null,
                'updated_at' => now(),
            ]);

            $this->record($locked, $actor, 'approved', null, false, $before, $this->snapshot(Activity::findOrFail($locked->id)));
        });
    }

    public function returnActivity(Activity $activity, User $actor, string $note): void
    {
        DB::transaction(function () use ($activity, $actor, $note) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->approval_status === 'pending_approval', 409, 'Kegiatan tidak sedang menunggu persetujuan.');

            $before = $this->snapshot($locked);
            DB::table('activities')->where('id', $locked->id)->update([
                'approval_status' => 'draft',
                'status' => 'draft',
                'returned_at' => now(),
                'return_reason' => $note,
                'updated_at' => now(),
            ]);

            $this->record($locked, $actor, 'returned', $note, false, $before, $this->snapshot(Activity::findOrFail($locked->id)));
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(Activity $activity, User $actor, string $action, ?string $note, bool $plh, array $before, array $after): void
    {
        $historyId = (int) DB::table('activity_approval_histories')->insertGetId([
            'activity_id' => $activity->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'note' => $note,
            'acted_as_plh' => $plh,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => 'activity.'.$action,
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['history_id' => $historyId, 'activity_id' => $activity->id]),
            'before_values' => json_encode($before),
            'after_values' => json_encode($after),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $recipients = collect([$activity->created_by])
            ->merge(DB::table('activity_committees')->where('activity_id', $activity->id)->pluck('user_id'))
            ->unique()
            ->filter()
            ->values();

        foreach ($recipients as $userId) {
            DB::table('notifications')->insert([
                'user_id' => $userId,
                'activity_id' => $activity->id,
                'type' => 'activity_'.$action,
                'title' => $action === 'approved' ? 'Kegiatan disetujui' : 'Kegiatan dikembalikan',
                'body' => $note ?? 'Status kegiatan diperbarui.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Activity $activity): array
    {
        return [
            'status' => $activity->status,
            'approval_status' => $activity->approval_status,
            'approved_by' => $activity->approved_by,
            'return_reason' => $activity->return_reason,
            'budget_validated_at' => $activity->budget_validated_at,
        ];
    }
}
