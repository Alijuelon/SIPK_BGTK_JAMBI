<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Support\Facades\DB;

final class AttendanceConfirmationService
{
    public function __construct(private ParticipantStatusService $status) {}

    /**
     * Konfirmasi kehadiran oleh peserta yang sudah ditetapkan (selected → confirmed).
     */
    public function confirm(Application $application, User $actor): void
    {
        DB::transaction(function () use ($application, $actor) {
            $this->lockActivity($application->activity_id);
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            abort_unless($app->user_id === $actor->id, 403, 'Hanya peserta pemilik pendaftaran yang dapat mengonfirmasi kehadiran.');
            abort_unless(
                $app->status === ParticipantStatus::SELECTED,
                422,
                'Hanya peserta berstatus calon peserta yang dapat mengonfirmasi kehadiran.',
            );

            $this->status->applyLocked($app, ParticipantStatus::CONFIRMED, $actor, 'Konfirmasi hadir oleh peserta');

            DB::table('attendance_confirmations')->updateOrInsert(
                ['application_id' => $app->id],
                [
                    'decision' => 'attending',
                    'withdrawal_reason' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'event' => 'application.confirmed',
                'ip_address' => request()->ip(),
                'metadata' => json_encode(['application_id' => $app->id, 'activity_id' => $app->activity_id]),
                'before_values' => json_encode(['status' => ParticipantStatus::SELECTED]),
                'after_values' => json_encode(['status' => ParticipantStatus::CONFIRMED]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Pengunduran diri peserta (pemilik) atau oleh panitia. Bila peserta
     * menempati kursi, peserta cadangan tertua otomatis dipromosikan dan
     * pendaftaran yang mundur ditandai lewat histori `replacement_application_id`
     * (label "Diganti"/`replaced`).
     */
    public function withdraw(Application $application, User $actor, string $reason, bool $byManager = false): void
    {
        $reason = trim($reason);
        abort_if($reason === '', 422, 'Alasan pengunduran diri wajib diisi.');

        DB::transaction(function () use ($application, $actor, $reason, $byManager) {
            $this->lockActivity($application->activity_id);
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if (! $byManager) {
                abort_unless($app->user_id === $actor->id, 403, 'Hanya peserta pemilik pendaftaran yang dapat mengundurkan diri.');
            }

            abort_unless(
                in_array($app->status, [
                    ParticipantStatus::SELECTED,
                    ParticipantStatus::CONFIRMED,
                    ParticipantStatus::WAITLISTED,
                ], true),
                422,
                'Status peserta ini tidak dapat diundurkan.',
            );

            $from = (string) $app->status;
            $occupiesSeat = in_array($from, ParticipantStatus::CAPACITY_STATUSES, true);

            $next = $occupiesSeat
                ? Application::query()
                    ->where('activity_id', $app->activity_id)
                    ->where('status', ParticipantStatus::WAITLISTED)
                    ->whereKeyNot($app->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first()
                : null;

            $this->status->applyLocked($app, ParticipantStatus::WITHDRAWN, $actor, $reason, $next?->id);

            DB::table('attendance_confirmations')->updateOrInsert(
                ['application_id' => $app->id],
                [
                    'decision' => 'withdrawn',
                    'withdrawal_reason' => $reason,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'event' => 'application.withdrawn',
                'ip_address' => request()->ip(),
                'metadata' => json_encode([
                    'application_id' => $app->id,
                    'activity_id' => $app->activity_id,
                    'promoted_application_id' => $next?->id,
                ]),
                'before_values' => json_encode(['status' => $from]),
                'after_values' => json_encode(['status' => ParticipantStatus::WITHDRAWN, 'reason' => $reason]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->status->notifyApplicant(
                $app,
                'application_withdrawn',
                'Pendaftaran diundurkan',
                $reason,
            );

            if ($next !== null) {
                $this->status->applyLocked(
                    $next,
                    ParticipantStatus::SELECTED,
                    $actor,
                    'Naik dari daftar cadangan menggantikan peserta yang mundur.',
                    $app->id,
                );

                $this->status->notifyApplicant(
                    $next,
                    'application_promoted',
                    'Anda dipromosikan dari daftar cadangan',
                    'Posisi peserta yang mundur telah Anda isi. Silakan konfirmasi kehadiran.',
                );
            }
        });
    }

    private function lockActivity(int $activityId): void
    {
        Activity::query()->whereKey($activityId)->lockForUpdate()->firstOrFail();
    }
}
