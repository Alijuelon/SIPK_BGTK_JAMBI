<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\EvaluationTask;
use App\Models\RtlAttachment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RtlService
{
    public const STATE_LABELS = [
        'belum_dikirim' => 'Belum dikirim',
        'terkirim' => 'Terkirim',
        'terlambat' => 'Terlambat',
        'perlu_revisi' => 'Perlu revisi',
        'dinilai' => 'Dinilai',
    ];

    /** MIME yang diterima per ekstensi bukti RTL (validasi isi berkas). */
    private const MIME_MAP = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
        ],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
        ],
    ];

    public function __construct(private NotificationDispatchService $notifications) {}

    public function dueAt(?object $activity): ?Carbon
    {
        if (! $activity) {
            return null;
        }
        $value = $activity->rtl_due_date ?? null;
        if (! $value) {
            return null;
        }
        $date = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : substr((string) $value, 0, 10);

        return Carbon::parse($date.' 23:59:59', 'Asia/Jakarta')->utc();
    }

    public function dueAtForActivityId(?int $activityId): ?Carbon
    {
        if (! $activityId) {
            return null;
        }

        return $this->dueAt(DB::table('activities')->where('id', $activityId)->first(['rtl_due_date']));
    }

    public function remainingDays(?object $activity): ?int
    {
        if (! $activity || ! ($activity->rtl_due_date ?? null)) {
            return null;
        }
        $value = $activity->rtl_due_date;
        $date = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
        $due = Carbon::parse($date, 'Asia/Jakarta')->startOfDay();

        return (int) now('Asia/Jakarta')->startOfDay()->diffInDays($due, false);
    }

    public function stateFor(object $report, ?object $activity = null): string
    {
        $status = (string) ($report->status ?? 'draft');
        if ($status === 'graded') {
            return 'dinilai';
        }
        if ($status === 'revision') {
            return 'perlu_revisi';
        }
        if ($status === 'submitted') {
            return ! empty($report->is_late) ? 'terlambat' : 'terkirim';
        }
        $due = $activity ? $this->dueAt($activity) : $this->dueAtForActivityId(isset($report->activity_id) ? (int) $report->activity_id : null);

        return ($due && now()->greaterThan($due)) ? 'terlambat' : 'belum_dikirim';
    }

    public function stateLabel(string $state): string
    {
        return self::STATE_LABELS[$state] ?? $state;
    }

    public function isLocked(EvaluationTask $report): bool
    {
        if ($report->status === 'graded') {
            return true;
        }

        return $report->status === 'revision'
            && $report->revision_due_at !== null
            && now()->greaterThan($report->revision_due_at);
    }

    public function hasIssuedCertificate(string $userId, int $activityId): bool
    {
        return DB::table('tte_documents')
            ->where('user_id', $userId)
            ->where('activity_id', $activityId)
            ->where('doc_type', 'sertifikat')
            ->where('tte_status', 'signed')
            ->exists();
    }

    public function resolveClassId(string $userId, int $activityId): ?int
    {
        $classId = DB::table('activity_class_members')
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->value('activity_class_id');

        return $classId !== null ? (int) $classId : null;
    }

    public function ensureForCertificate(int $documentId): ?EvaluationTask
    {
        $doc = DB::table('tte_documents')->where('id', $documentId)->first();
        if (! $doc || $doc->doc_type !== 'sertifikat' || $doc->tte_status !== 'signed') {
            return null;
        }
        $activity = DB::table('activities')->where('id', $doc->activity_id)->first(['id', 'rtl_due_date']);
        if (! $activity || ! $activity->rtl_due_date) {
            return null;
        }

        return EvaluationTask::firstOrCreate(
            [
                'user_id' => $doc->user_id,
                'activity_id' => $doc->activity_id,
                'task_type' => 'rtl',
            ],
            [
                'application_id' => $doc->application_id,
                'activity_class_id' => $this->resolveClassId((string) $doc->user_id, (int) $doc->activity_id),
                'evaluation_type' => 'rtl',
                'status' => 'draft',
                'revision_count' => 0,
                'started_at' => now(),
                'server_started_at' => now(),
            ],
        );
    }

    public function ensureForUser(User $user): int
    {
        $docs = DB::table('tte_documents as d')
            ->join('activities as a', 'a.id', '=', 'd.activity_id')
            ->where('d.user_id', $user->id)
            ->where('d.doc_type', 'sertifikat')
            ->where('d.tte_status', 'signed')
            ->whereNotNull('a.rtl_due_date')
            ->pluck('d.id');

        $created = 0;
        foreach ($docs as $docId) {
            $before = EvaluationTask::where('user_id', $user->id)->where('activity_id', DB::table('tte_documents')->where('id', $docId)->value('activity_id'))->where('task_type', 'rtl')->exists();
            if ($this->ensureForCertificate((int) $docId) && ! $before) {
                $created++;
            }
        }

        return $created;
    }

    public function backfillForActivity(Activity $activity): int
    {
        if (! $activity->rtl_due_date) {
            return 0;
        }
        $docIds = DB::table('tte_documents')
            ->where('activity_id', $activity->id)
            ->where('doc_type', 'sertifikat')
            ->where('tte_status', 'signed')
            ->pluck('id');

        $created = 0;
        foreach ($docIds as $docId) {
            $doc = DB::table('tte_documents')->where('id', $docId)->first(['user_id']);
            $exists = $doc && EvaluationTask::where('user_id', $doc->user_id)->where('activity_id', $activity->id)->where('task_type', 'rtl')->exists();
            if ($this->ensureForCertificate((int) $docId) && ! $exists) {
                $created++;
            }
        }

        return $created;
    }

    public function backfillAll(): int
    {
        $activities = Activity::whereNotNull('rtl_due_date')->get();
        $created = 0;
        foreach ($activities as $activity) {
            $created += $this->backfillForActivity($activity);
        }

        return $created;
    }

    public function setActivityDueDate(Activity $activity, string $date, User $actor): Activity
    {
        $before = $activity->rtl_due_date?->toDateString();

        return DB::transaction(function () use ($activity, $date, $actor, $before) {
            $locked = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $locked->update(['rtl_due_date' => $date]);

            $this->audit('rtl.due_date_updated', $actor->id, ['activity_id' => $locked->id], ['rtl_due_date' => $before], ['rtl_due_date' => $date]);
            $this->backfillForActivity($locked->refresh());

            return $locked;
        });
    }

    /** @param array<string, mixed> $data */
    public function saveDraft(EvaluationTask $report, array $data): EvaluationTask
    {
        return DB::transaction(function () use ($report, $data) {
            $locked = EvaluationTask::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_if($this->isLocked($locked), 422, 'Laporan RTL yang sudah dinilai atau melewati tenggat revisi tidak dapat diubah.');
            $locked->fill($this->reportFields($data));
            $locked->save();

            return $locked->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function submit(EvaluationTask $report, array $data, User $user): EvaluationTask
    {
        return DB::transaction(function () use ($report, $data, $user) {
            $locked = EvaluationTask::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_if($this->isLocked($locked), 422, 'Laporan RTL yang sudah dinilai atau melewati tenggat revisi tidak dapat diajukan.');
            abort_unless($this->hasIssuedCertificate((string) $locked->user_id, (int) $locked->activity_id), 403, 'Laporan RTL hanya untuk peserta dengan sertifikat terbit.');

            $due = $this->dueAtForActivityId((int) $locked->activity_id);
            $isLate = $due !== null && now()->greaterThan($due);
            $previousStatus = $locked->status;

            $locked->fill($this->reportFields($data));
            $locked->fill([
                'status' => 'submitted',
                'submitted_at' => now(),
                'is_late' => $isLate,
                'application_id' => $locked->application_id ?: DB::table('applications')
                    ->where('activity_id', $locked->activity_id)
                    ->where('user_id', $locked->user_id)
                    ->value('id'),
                'activity_class_id' => $locked->activity_class_id ?: $this->resolveClassId((string) $locked->user_id, (int) $locked->activity_id),
            ]);
            $locked->save();

            $this->audit('rtl.submitted', $user->id, [
                'evaluation_id' => $locked->id,
                'activity_id' => $locked->activity_id,
                'late' => $isLate,
                'previous_status' => $previousStatus,
            ]);

            return $locked->refresh();
        });
    }

    public function requestRevision(EvaluationTask $report, string $feedback, string $revisionDueDate, User $facilitator): EvaluationTask
    {
        return DB::transaction(function () use ($report, $feedback, $revisionDueDate, $facilitator) {
            $locked = EvaluationTask::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'submitted', 422, 'Revisi hanya dapat diminta untuk laporan yang sudah diajukan.');
            abort_if((int) $locked->revision_count >= 1, 422, 'Permintaan revisi hanya dapat dilakukan satu kali.');

            $due = Carbon::parse(substr($revisionDueDate, 0, 10).' 23:59:59', 'Asia/Jakarta')->utc();
            abort_if($due->isPast(), 422, 'Tenggat revisi harus di masa depan.');

            $locked->update([
                'status' => 'revision',
                'feedback' => $feedback,
                'revision_count' => (int) $locked->revision_count + 1,
                'revision_requested_at' => now(),
                'revision_due_at' => $due,
                'graded_by' => null,
                'graded_at' => null,
                'finalized_at' => null,
                'score' => null,
            ]);

            $this->audit('rtl.revision_requested', $facilitator->id, [
                'evaluation_id' => $locked->id,
                'activity_id' => $locked->activity_id,
                'revision_due_at' => $due->toIso8601String(),
            ]);

            $this->notifications->send(
                [$locked->user_id],
                (int) $locked->activity_id,
                'rtl.revision_requested',
                'Laporan RTL perlu revisi',
                'Fasilitator meminta revisi laporan RTL Anda. Batas revisi: '.$due->copy()->setTimezone('Asia/Jakarta')->format('d-m-Y').'.',
            );

            return $locked->refresh();
        });
    }

    public function grade(EvaluationTask $report, float $score, string $feedback, User $grader, ?string $reason = null): EvaluationTask
    {
        return DB::transaction(function () use ($report, $score, $feedback, $grader, $reason) {
            $locked = EvaluationTask::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['submitted', 'graded'], true), 422, 'Laporan RTL belum diajukan atau masih menunggu revisi peserta.');
            abort_if($score < 0 || $score > 100, 422, 'Skor RTL harus berada pada rentang 0 sampai 100.');

            $score = round($score, 2);
            $before = ['score' => $locked->score, 'feedback' => $locked->feedback];

            if ($locked->status === 'graded') {
                $locked->update([
                    'score' => $score,
                    'feedback' => $feedback,
                    'graded_by' => $grader->id,
                    'graded_at' => now(),
                ]);
                $this->audit(
                    'rtl.grade_changed',
                    $grader->id,
                    ['evaluation_id' => $locked->id, 'activity_id' => $locked->activity_id, 'reason' => $reason],
                    $before,
                    ['score' => $score, 'feedback' => $feedback],
                );

                return $locked->refresh();
            }

            $locked->update([
                'score' => $score,
                'feedback' => $feedback,
                'status' => 'graded',
                'graded_by' => $grader->id,
                'graded_at' => now(),
                'finalized_at' => now(),
            ]);

            $this->audit('rtl.graded', $grader->id, [
                'evaluation_id' => $locked->id,
                'activity_id' => $locked->activity_id,
            ], $before, ['score' => $score, 'feedback' => $feedback]);

            $this->notifications->send(
                [$locked->user_id],
                (int) $locked->activity_id,
                'rtl.graded',
                'Laporan RTL telah dinilai',
                'Nilai RTL Anda: '.$this->formatScore($score).'. Umpan balik fasilitator sudah tersedia di halaman RTL.',
            );

            return $locked->refresh();
        });
    }

    public function addAttachment(EvaluationTask $report, UploadedFile $file): RtlAttachment
    {
        $allowed = config('learning.rtl.allowed_mimes', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xlsx']);
        $maxKb = (int) config('learning.rtl.max_size_kb', 10240);
        $maxFiles = (int) config('learning.rtl.max_files', 5);

        $ext = strtolower((string) $file->getClientOriginalExtension());
        abort_unless(in_array($ext, $allowed, true), 422, 'Jenis berkas bukti tidak diizinkan.');
        $mime = (string) $file->getMimeType();
        abort_unless(in_array($mime, self::MIME_MAP[$ext] ?? [], true), 422, 'Isi berkas bukti tidak sesuai dengan ekstensinya.');
        abort_if((int) $file->getSize() > $maxKb * 1024, 422, 'Ukuran berkas bukti melebihi batas '.$maxKb.' KB.');

        return DB::transaction(function () use ($report, $file, $mime, $maxFiles) {
            $locked = EvaluationTask::whereKey($report->id)->lockForUpdate()->firstOrFail();
            abort_if($this->isLocked($locked), 422, 'Bukti laporan RTL yang sudah dinilai atau melewati tenggat revisi tidak dapat diubah.');
            $count = RtlAttachment::where('evaluation_id', $locked->id)->count();
            abort_if($count >= $maxFiles, 422, 'Jumlah bukti maksimal '.$maxFiles.' berkas.');

            $path = $file->store('rtl/'.$locked->id, 'private');
            $sha = hash_file('sha256', $file->getRealPath());

            try {
                $attachment = RtlAttachment::create([
                    'evaluation_id' => $locked->id,
                    'original_name' => mb_substr((string) $file->getClientOriginalName(), 0, 200),
                    'path' => $path,
                    'mime' => $mime,
                    'size' => (int) $file->getSize(),
                    'sha256' => $sha,
                ]);
            } catch (\Throwable $e) {
                Storage::disk('private')->delete((string) $path);
                throw $e;
            }

            $this->audit('rtl.attachment_uploaded', auth()->id(), [
                'evaluation_id' => $locked->id,
                'attachment_id' => $attachment->id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
            ]);

            return $attachment;
        });
    }

    public function removeAttachment(RtlAttachment $attachment, User $user): void
    {
        DB::transaction(function () use ($attachment, $user) {
            $locked = EvaluationTask::whereKey($attachment->evaluation_id)->lockForUpdate()->firstOrFail();
            abort_if($this->isLocked($locked), 422, 'Bukti laporan RTL yang sudah dinilai atau melewati tenggat revisi tidak dapat dihapus.');

            Storage::disk('private')->delete((string) $attachment->path);
            $attachment->delete();

            $this->audit('rtl.attachment_deleted', $user->id, [
                'evaluation_id' => $locked->id,
                'attachment_id' => $attachment->id,
                'name' => $attachment->original_name,
            ]);
        });
    }

    /** @return array<string, int> */
    public function sendReminders(): array
    {
        $counts = ['h7' => 0, 'h1' => 0, 'overdue' => 0];
        $today = now('Asia/Jakarta')->toDateString();

        $rows = DB::table('evaluations_and_tasks as e')
            ->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->where('e.task_type', 'rtl')
            ->where('e.status', 'draft')
            ->whereNotNull('a.rtl_due_date')
            ->select('e.id', 'e.user_id', 'e.activity_id', 'a.rtl_due_date', 'a.title as activity_title')
            ->get();

        foreach ($rows as $row) {
            $dueDate = substr((string) $row->rtl_due_date, 0, 10);
            $due = Carbon::parse($dueDate.' 23:59:59', 'Asia/Jakarta');
            $type = null;

            if (now()->greaterThan($due->copy()->utc())) {
                $type = 'overdue';
            } elseif ($today === $due->copy()->subDays(1)->toDateString()) {
                $type = 'h1';
            } elseif ($today >= $due->copy()->subDays(7)->toDateString() && $today < $due->copy()->subDays(1)->toDateString()) {
                $type = 'h7';
            }

            if ($type === null) {
                continue;
            }

            $exists = DB::table('rtl_reminders')
                ->where('evaluation_id', $row->id)
                ->where('reminder_type', $type)
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('rtl_reminders')->insert([
                'evaluation_id' => $row->id,
                'reminder_type' => $type,
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            [$title, $body] = match ($type) {
                'h7' => ['Pengingat RTL H-7', 'Laporan RTL kegiatan '.$row->activity_title.' harus dikirim paling lambat '.$this->formatDate($dueDate).'.'],
                'h1' => ['Pengingat RTL H-1', 'Laporan RTL kegiatan '.$row->activity_title.' harus dikirim besok (tenggat '.$this->formatDate($dueDate).').'],
                default => ['Laporan RTL terlambat', 'Tenggat laporan RTL kegiatan '.$row->activity_title.' telah lewat. Segera kirim laporan Anda.'],
            };

            $this->notifications->send(
                [$row->user_id],
                (int) $row->activity_id,
                'rtl.reminder.'.$type,
                $title,
                $body,
            );

            $counts[$type]++;
        }

        return $counts;
    }

    public function formatScore(float|string|null $score): string
    {
        if ($score === null || $score === '') {
            return '-';
        }
        $formatted = number_format((float) $score, 2, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    public function formatDate(string $date): string
    {
        return Carbon::parse(substr($date, 0, 10), 'Asia/Jakarta')->format('d-m-Y');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function reportFields(array $data): array
    {
        $fields = [];
        foreach (['title', 'plan_text', 'implementation_text', 'result_text'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key] !== null ? trim((string) $data[$key]) : null;
            }
        }

        return $fields;
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(string $event, string|int|null $userId, array $metadata = [], ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $userId,
            'event' => $event,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'metadata' => json_encode($metadata),
            'before_values' => $before !== null ? json_encode($before) : null,
            'after_values' => $after !== null ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
