<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use App\Support\CommitteeAccess;
use App\Support\ParticipantStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApplicationReviewService
{
    /** @var array<string, string> mime => ekstensi */
    private const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private const MAX_BYTES = 5 * 1024 * 1024;

    /** Masa retensi berkas terverifikasi (tahun) sebelum ditinjau ulang. */
    private const RETENTION_YEARS = 2;

    /** @var array<int, string> status pendaftaran yang masih boleh diverifikasi panitia */
    private const REVIEWABLE_STATUSES = [
        ParticipantStatus::SUBMITTED,
        ParticipantStatus::UNDER_REVIEW,
        ParticipantStatus::NEEDS_REVISION,
        ParticipantStatus::VALID,
    ];

    public function __construct(private ParticipantStatusService $status) {}

    /**
     * Unggah/ganti dokumen persyaratan peserta (status draf atau perlu revisi).
     */
    public function uploadDocument(Application $application, string $type, UploadedFile $file, User $actor): int
    {
        Gate::forUser($actor)->authorize('update', $application);

        $type = trim($type);
        if ($type === '') {
            throw ValidationException::withMessages(['type' => 'Jenis dokumen wajib diisi.']);
        }

        $mime = (string) ($file->getMimeType() ?? '');
        $extension = self::ALLOWED_MIMES[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['file' => 'Berkas harus PDF, JPG, atau PNG.']);
        }

        $realPath = $file->getRealPath();
        $size = $realPath !== false ? (int) filesize($realPath) : (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Ukuran berkas maksimal 5 MB.']);
        }

        $path = 'applications/'.$application->id.'/'.Str::uuid()->toString().'.'.$extension;
        $contents = $realPath !== false ? (string) file_get_contents($realPath) : '';
        Storage::disk('private')->put($path, $contents);
        $sha256 = hash('sha256', $contents);

        $replacedPaths = [];

        try {
            $documentId = DB::transaction(function () use ($application, $type, $size, $mime, $path, $sha256, $actor, &$replacedPaths) {
                $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

                $existing = DB::table('application_documents')
                    ->where('application_id', $app->id)
                    ->where('type', $type)
                    ->get(['id', 'path']);

                foreach ($existing as $old) {
                    $replacedPaths[] = (string) $old->path;
                    DB::table('application_reviews')->where('document_id', $old->id)->delete();
                    DB::table('application_documents')->where('id', $old->id)->delete();
                }

                $id = (int) DB::table('application_documents')->insertGetId([
                    'application_id' => $app->id,
                    'type' => $type,
                    'path' => $path,
                    'mime' => $mime,
                    'size' => $size,
                    'sha256' => $sha256,
                    'status' => 'uploaded',
                    'verification_status' => 'pending',
                    'review_note' => null,
                    'verified_by' => null,
                    'verified_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('audit_logs')->insert([
                    'user_id' => $actor->id,
                    'event' => 'application_document.uploaded',
                    'ip_address' => request()->ip(),
                    'metadata' => json_encode(['application_id' => $app->id, 'document_id' => $id, 'type' => $type]),
                    'before_values' => null,
                    'after_values' => json_encode(['type' => $type, 'mime' => $mime, 'size' => $size, 'sha256' => $sha256]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $id;
            });
        } catch (\Throwable $e) {
            Storage::disk('private')->delete($path);

            throw $e;
        }

        foreach ($replacedPaths as $oldPath) {
            if ($oldPath !== '' && $oldPath !== $path) {
                Storage::disk('private')->delete($oldPath);
            }
        }

        return $documentId;
    }

    public function deleteDocument(Application $application, int $documentId, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $application);

        $document = DB::table('application_documents')
            ->where('application_id', $application->id)
            ->where('id', $documentId)
            ->first();
        abort_if($document === null, 404);

        DB::transaction(function () use ($application, $document, $actor) {
            DB::table('application_reviews')->where('document_id', $document->id)->delete();
            DB::table('application_documents')->where('id', $document->id)->delete();

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'event' => 'application_document.deleted',
                'ip_address' => request()->ip(),
                'metadata' => json_encode(['application_id' => $application->id, 'document_id' => $document->id]),
                'before_values' => json_encode(['type' => $document->type, 'status' => $document->status]),
                'after_values' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Storage::disk('private')->delete((string) $document->path);
    }

    /**
     * Verifikasi berkas oleh panitia: per dokumen (bila document_id diisi)
     * atau seluruh dokumen sekaligus. Status keseluruhan pendaftaran dihitung
     * ulang dari status berkas.
     *
     * @param  array{status: string, note?: string|null, document_id?: int|null}  $data
     */
    public function review(Application $application, array $data, User $actor): string
    {
        abort_unless(
            $actor->hasRole('admin_bgtk') || CommitteeAccess::canReviewApplications($actor, $application->activity_id),
            403,
            'Hanya Ketua atau Anggota panitia yang dapat memverifikasi berkas.',
        );

        $reviewStatus = $data['status'];
        abort_unless(in_array($reviewStatus, ParticipantStatus::REVIEW_STATUSES, true), 422);
        $note = isset($data['note']) && $data['note'] !== '' ? trim((string) $data['note']) : null;
        abort_if(in_array($reviewStatus, [ParticipantStatus::NEEDS_REVISION, ParticipantStatus::REJECTED], true) && $note === null, 422, 'Catatan wajib diisi untuk revisi atau penolakan.');

        return DB::transaction(function () use ($application, $data, $reviewStatus, $note, $actor) {
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                in_array($app->status, self::REVIEWABLE_STATUSES, true),
                422,
                'Pendaftaran dengan status '.ParticipantStatus::label($app->status).' tidak dapat diverifikasi.',
            );

            $documents = DB::table('application_documents')->where('application_id', $app->id)->get(['id', 'status']);

            if ($documents->isNotEmpty()) {
                $targets = isset($data['document_id']) && (int) $data['document_id'] > 0
                    ? $documents->where('id', (int) $data['document_id'])->values()
                    : $documents;

                abort_if($targets->isEmpty(), 404, 'Dokumen tidak ditemukan pada pendaftaran ini.');

                foreach ($targets as $document) {
                    DB::table('application_documents')->where('id', $document->id)->update([
                        'status' => $reviewStatus,
                        'verification_status' => $reviewStatus,
                        'review_note' => $note,
                        'verified_by' => $actor->id,
                        'verified_at' => now(),
                        'retention_until' => $reviewStatus === ParticipantStatus::VALID
                            ? now()->addYears(self::RETENTION_YEARS)->toDateString()
                            : null,
                        'updated_at' => now(),
                    ]);

                    $this->upsertReview($app->id, (int) $document->id, $actor->id, $reviewStatus, $note);

                    DB::table('audit_logs')->insert([
                        'user_id' => $actor->id,
                        'event' => 'application_document.reviewed',
                        'ip_address' => request()->ip(),
                        'metadata' => json_encode(['application_id' => $app->id, 'document_id' => $document->id]),
                        'before_values' => json_encode(['status' => $document->status]),
                        'after_values' => json_encode(['status' => $reviewStatus, 'note' => $note]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } elseif (isset($data['document_id']) && (int) $data['document_id'] > 0) {
                abort(404, 'Dokumen tidak ditemukan pada pendaftaran ini.');
            } else {
                $this->upsertReview($app->id, null, $actor->id, $reviewStatus, $note);
            }

            $freshStatuses = DB::table('application_documents')->where('application_id', $app->id)->pluck('status')->all();
            $newStatus = $this->overallStatus($freshStatuses, $reviewStatus);

            DB::table('applications')->where('id', $app->id)->update([
                'revision_note' => $newStatus === ParticipantStatus::NEEDS_REVISION ? ($note ?? 'Perlu revisi berkas.') : null,
                'status_notes' => $note,
                'updated_at' => now(),
            ]);

            $this->status->applyLocked($app, $newStatus, $actor, $note);

            $this->status->notifyApplicant(
                $app,
                'application_reviewed',
                'Hasil verifikasi berkas: '.ParticipantStatus::label($newStatus),
                $note ?? 'Status pendaftaran Anda telah diperbarui oleh panitia.',
            );

            return $newStatus;
        });
    }

    private function upsertReview(int $applicationId, ?int $documentId, string $reviewerId, string $status, ?string $note): void
    {
        $query = DB::table('application_reviews')
            ->where('application_id', $applicationId)
            ->when($documentId !== null, fn ($q) => $q->where('document_id', $documentId), fn ($q) => $q->whereNull('document_id'));

        if ($query->exists()) {
            $query->update([
                'reviewer_id' => $reviewerId,
                'status' => $status,
                'note' => $note,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('application_reviews')->insert([
            'application_id' => $applicationId,
            'document_id' => $documentId,
            'reviewer_id' => $reviewerId,
            'status' => $status,
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<int, string>  $documentStatuses
     */
    private function overallStatus(array $documentStatuses, string $fallback): string
    {
        if ($documentStatuses === []) {
            return $fallback === ParticipantStatus::NEEDS_REVISION
                ? ParticipantStatus::NEEDS_REVISION
                : ($fallback === ParticipantStatus::REJECTED ? ParticipantStatus::REJECTED : ParticipantStatus::VALID);
        }

        if (in_array(ParticipantStatus::REJECTED, $documentStatuses, true)) {
            return ParticipantStatus::REJECTED;
        }

        if (in_array(ParticipantStatus::NEEDS_REVISION, $documentStatuses, true)) {
            return ParticipantStatus::NEEDS_REVISION;
        }

        $allValid = collect($documentStatuses)->every(fn ($status) => $status === ParticipantStatus::VALID);

        return $allValid ? ParticipantStatus::VALID : ParticipantStatus::UNDER_REVIEW;
    }
}
