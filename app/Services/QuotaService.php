<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Support\Facades\DB;

final class QuotaService
{
    /** @var array<int, string> */
    public const CAPACITY_STATUSES = ParticipantStatus::CAPACITY_STATUSES;

    public function __construct(private ParticipantStatusService $status) {}

    /**
     * Menetapkan status peserta dengan kunci baris kegiatan sehingga kuota
     * tidak pernah terlampaui. Bila kuota penuh, pendaftar otomatis masuk
     * daftar cadangan (`waitlisted`).
     *
     * @param  array{status: string, note?: string|null}  $data
     * @return string status akhir yang tersimpan
     */
    public function select(Application $application, array $data, User $actor): string
    {
        return DB::transaction(function () use ($application, $data, $actor) {
            $activity = Activity::query()->whereKey($application->activity_id)->lockForUpdate()->firstOrFail();
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            $desired = $data['status'];
            abort_unless(
                in_array($desired, [
                    ParticipantStatus::SELECTED,
                    ParticipantStatus::WAITLISTED,
                    ParticipantStatus::CONFIRMED,
                ], true),
                422,
                'Status penetapan tidak dikenal.',
            );

            $note = isset($data['note']) && $data['note'] !== '' ? (string) $data['note'] : null;
            $from = (string) $app->status;
            $final = $desired;

            if (in_array($desired, [ParticipantStatus::SELECTED, ParticipantStatus::CONFIRMED], true)
                && ! in_array($from, self::CAPACITY_STATUSES, true)) {
                $filled = Application::query()
                    ->where('activity_id', $activity->id)
                    ->whereIn('status', self::CAPACITY_STATUSES)
                    ->count();

                if ($filled >= (int) $activity->quota) {
                    $final = ParticipantStatus::WAITLISTED;
                    $note = trim(($note !== null ? $note.' ' : '').'Kuota kegiatan penuh; pendaftar masuk daftar cadangan.');
                }
            }

            abort_unless(
                ParticipantStatus::canTransition($from, $final),
                422,
                'Transisi status peserta dari '.ParticipantStatus::label($from).' ke '.ParticipantStatus::label($final).' tidak diizinkan.',
            );

            DB::table('applications')->where('id', $app->id)->update(['status' => $final, 'updated_at' => now()]);

            DB::table('participant_status_histories')->insert([
                'application_id' => $app->id,
                'from_status' => $from,
                'to_status' => $final,
                'actor_id' => $actor->id,
                'note' => $note,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'event' => $final === ParticipantStatus::WAITLISTED && $desired !== ParticipantStatus::WAITLISTED
                    ? 'application.quota_full_waitlisted'
                    : 'application.status_selected',
                'ip_address' => request()->ip(),
                'metadata' => json_encode(['application_id' => $app->id, 'activity_id' => $activity->id]),
                'before_values' => json_encode(['status' => $from]),
                'after_values' => json_encode(['status' => $final, 'quota' => (int) $activity->quota]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($final !== $from) {
                $this->status->notifyApplicant(
                    $app,
                    'application_status_updated',
                    'Status pendaftaran: '.ParticipantStatus::label($final),
                    $note ?? 'Panitia memperbarui status pendaftaran Anda.',
                );
            }

            return $final;
        });
    }

    public function remainingSeats(int $activityId): int
    {
        $activity = Activity::query()->findOrFail($activityId);

        $filled = Application::query()
            ->where('activity_id', $activity->id)
            ->whereIn('status', self::CAPACITY_STATUSES)
            ->count();

        return max(0, (int) $activity->quota - $filled);
    }
}
