<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Support\Facades\DB;

final class ParticipantStatusService
{
    public function transition(
        Application $application,
        string $toStatus,
        User $actor,
        ?string $note = null,
        ?int $replacementApplicationId = null,
    ): void {
        DB::transaction(function () use ($application, $toStatus, $actor, $note, $replacementApplicationId) {
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $this->applyLocked($app, $toStatus, $actor, $note, $replacementApplicationId);
        });
    }

    /**
     * Perbarui status aplikasi yang sudah dikunci di dalam transaksi pemanggil.
     */
    public function applyLocked(
        Application $app,
        string $toStatus,
        User $actor,
        ?string $note = null,
        ?int $replacementApplicationId = null,
        bool $validate = true,
    ): void {
        $from = (string) $app->status;

        if ($validate) {
            abort_unless(
                ParticipantStatus::canTransition($from, $toStatus),
                422,
                'Transisi status peserta dari '.ParticipantStatus::label($from).' ke '.ParticipantStatus::label($toStatus).' tidak diizinkan.',
            );
        }

        if ($from === $toStatus) {
            return;
        }

        DB::table('applications')->where('id', $app->id)->update([
            'status' => $toStatus,
            'updated_at' => now(),
        ]);

        $app->setAttribute('status', $toStatus);
        $app->syncOriginalAttribute('status');

        $this->record($app, $from, $toStatus, $actor, $note, $replacementApplicationId);
    }

    public function record(
        Application $app,
        string $from,
        string $to,
        User $actor,
        ?string $note = null,
        ?int $replacementApplicationId = null,
    ): void {
        DB::table('participant_status_histories')->insert([
            'application_id' => $app->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'replacement_application_id' => $replacementApplicationId,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => 'participant.status_changed',
            'ip_address' => request()->ip(),
            'metadata' => json_encode([
                'application_id' => $app->id,
                'activity_id' => $app->activity_id,
                'replacement_application_id' => $replacementApplicationId,
            ]),
            'before_values' => json_encode(['status' => $from]),
            'after_values' => json_encode(['status' => $to, 'note' => $note]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Kirim notifikasi in-app ke peserta pemilik pendaftaran.
     */
    public function notifyApplicant(Application $app, string $type, string $title, string $body): void
    {
        DB::table('notifications')->insert([
            'user_id' => $app->user_id,
            'activity_id' => $app->activity_id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Nilai tampilan status: `replaced` (Diganti) untuk peserta mundur yang
     * posisinya sudah diisi peserta cadangan, tanpa mengubah nilai kolom lama.
     */
    public function displayStatus(Application $app, ?string $status = null): string
    {
        $status ??= (string) $app->status;

        if ($status !== ParticipantStatus::WITHDRAWN) {
            return $status;
        }

        $replaced = DB::table('participant_status_histories')
            ->where('application_id', $app->id)
            ->where('to_status', ParticipantStatus::WITHDRAWN)
            ->whereNotNull('replacement_application_id')
            ->exists();

        return $replaced ? 'replaced' : $status;
    }
}
