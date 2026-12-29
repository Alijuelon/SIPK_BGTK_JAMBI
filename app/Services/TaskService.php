<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ActivityClassMember;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\TaskDefinition;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class TaskService
{
    public function __construct(
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Activity $activity, array $data, User $actor): TaskDefinition
    {
        $classId = isset($data['activity_class_id']) && $data['activity_class_id'] !== ''
            ? (int) $data['activity_class_id']
            : null;

        if ($classId !== null) {
            abort_unless(
                ActivityClass::whereKey($classId)->where('activity_id', $activity->id)->exists(),
                422,
                'Kelas tidak termasuk dalam kegiatan ini.',
            );
        }

        $task = TaskDefinition::create([
            'activity_id' => $activity->id,
            'activity_class_id' => $classId,
            'created_by' => $actor->id,
            'title' => $data['title'],
            'instructions' => $data['instructions'],
            'due_at' => $data['due_at'],
            'grading_due_at' => $data['grading_due_at'] ?? null,
            'allowed_mimes' => $data['allowed_mimes'] ?? config('learning.tasks.allowed_mimes', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']),
            'max_size_kb' => (int) ($data['max_size_kb'] ?? config('learning.tasks.max_size_kb', 20480)),
            'status' => 'published',
        ]);

        $recipientIds = $classId
            ? ActivityClassMember::where('activity_class_id', $classId)
                ->whereHas('application', fn ($q) => $q->where('status', 'active_participant'))
                ->pluck('user_id')
            : DB::table('applications')
                ->where('activity_id', $activity->id)
                ->where('status', 'active_participant')
                ->pluck('user_id');

        $this->notifier->send(
            $recipientIds,
            $activity->id,
            'task_deadline',
            'Tugas Baru: '.$task->title,
            'Batas pengumpulan tugas hingga '.$task->due_at->format('d M Y H:i').'.',
        );

        $this->audit($actor, 'task_definition.created', [
            'activity_id' => $activity->id,
            'task_definition_id' => $task->id,
            'activity_class_id' => $classId,
        ]);

        return $task;
    }

    public function update(TaskDefinition $task, array $data, User $actor): TaskDefinition
    {
        $hasSubmissions = $task->submissions()->exists();
        abort_if(
            $hasSubmissions && $data['title'] !== $task->title,
            422,
            'Judul tugas yang sudah dikumpulkan peserta tidak dapat diubah.',
        );

        $task->update([
            'title' => $data['title'],
            'instructions' => $data['instructions'],
            'due_at' => $data['due_at'],
            'grading_due_at' => $data['grading_due_at'] ?? null,
        ]);

        $this->audit($actor, 'task_definition.updated', [
            'activity_id' => $task->activity_id,
            'task_definition_id' => $task->id,
        ]);

        return $task->fresh();
    }

    public function delete(TaskDefinition $task, User $actor): void
    {
        abort_if($task->submissions()->exists(), 422, 'Tugas yang sudah dikumpulkan peserta tidak dapat dihapus.');

        $id = $task->id;
        $activityId = $task->activity_id;
        $task->delete();

        $this->audit($actor, 'task_definition.deleted', [
            'activity_id' => $activityId,
            'task_definition_id' => $id,
        ]);
    }

    public function submit(TaskDefinition $task, UploadedFile $file, User $user): EvaluationTask
    {
        abort_if(now()->greaterThan($task->due_at), 422, 'Tenggat tugas sudah lewat. Pengumpulan atau penggantian berkas ditutup.');

        $classId = $task->activity_class_id ?? ActivityClassMember::where('activity_id', $task->activity_id)
            ->where('user_id', $user->id)
            ->value('activity_class_id');

        $path = $file->store('task-submissions', 'private');
        $sha = hash_file('sha256', $file->getRealPath());

        return DB::transaction(function () use ($task, $file, $user, $classId, $path, $sha) {
            $evaluation = EvaluationTask::where('task_definition_id', $task->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $evaluation) {
                $evaluation = EvaluationTask::create([
                    'task_definition_id' => $task->id,
                    'user_id' => $user->id,
                    'activity_id' => $task->activity_id,
                    'activity_class_id' => $classId,
                    'evaluation_type' => 'task',
                    'started_at' => now(),
                    'server_started_at' => now(),
                    'status' => 'in_progress',
                ]);
            }

            $oldSubmission = DB::table('task_submissions')->where('evaluation_id', $evaluation->id)->first();
            if ($oldSubmission && Storage::disk('private')->exists($oldSubmission->path)) {
                Storage::disk('private')->delete($oldSubmission->path);
            }

            DB::table('task_submissions')->updateOrInsert(
                ['evaluation_id' => $evaluation->id],
                [
                    'path' => $path,
                    'mime' => $file->getMimeType() ?? 'application/octet-stream',
                    'size' => $file->getSize(),
                    'sha256' => $sha,
                    'created_at' => $oldSubmission->created_at ?? now(),
                    'updated_at' => now(),
                ],
            );

            $wasGraded = $evaluation->status === 'graded';

            $evaluation->update([
                'submitted_at' => now(),
                'server_submitted_at' => now(),
                'status' => 'submitted',
                'is_late' => false,
                'score' => $wasGraded ? null : $evaluation->score,
                'graded_by' => $wasGraded ? null : $evaluation->graded_by,
                'graded_at' => $wasGraded ? null : $evaluation->graded_at,
                'finalized_at' => $wasGraded ? null : $evaluation->finalized_at,
            ]);

            $this->audit($user, 'task_submission.uploaded', [
                'evaluation_id' => $evaluation->id,
                'task_definition_id' => $task->id,
                'replaced' => $oldSubmission !== null,
                'sha256' => $sha,
            ]);

            return $evaluation->fresh();
        });
    }

    /**
     * Pengumpulan tugas sesi lama (`class_tasks`) untuk kompatibilitas.
     */
    public function submitSessionTask(ClassSession $session, EvaluationTask $evaluation, UploadedFile $file, User $user): void
    {
        $path = $file->store('task-submissions', 'private');
        $sha = hash_file('sha256', $file->getRealPath());

        DB::transaction(function () use ($session, $evaluation, $file, $path, $sha, $user) {
            $old = DB::table('task_submissions')->where('evaluation_id', $evaluation->id)->first();
            if ($old && Storage::disk('private')->exists($old->path)) {
                Storage::disk('private')->delete($old->path);
            }

            DB::table('task_submissions')->updateOrInsert(
                ['evaluation_id' => $evaluation->id],
                [
                    'path' => $path,
                    'mime' => $file->getMimeType() ?? 'application/octet-stream',
                    'size' => $file->getSize(),
                    'sha256' => $sha,
                    'created_at' => $old->created_at ?? now(),
                    'updated_at' => now(),
                ],
            );

            DB::table('evaluations_and_tasks')
                ->where('id', $evaluation->id)
                ->update([
                    'submitted_at' => now(),
                    'server_submitted_at' => now(),
                    'status' => 'submitted',
                    'updated_at' => now(),
                ]);

            $this->audit($user, 'task_submission.uploaded', [
                'evaluation_id' => $evaluation->id,
                'class_session_id' => $session->id,
                'sha256' => $sha,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(User $actor, string $event, array $metadata): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode($metadata),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
