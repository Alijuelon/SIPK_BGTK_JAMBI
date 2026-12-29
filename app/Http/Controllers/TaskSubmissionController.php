<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\TaskDefinition;
use App\Services\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskSubmissionController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
    ) {}

    public function index(ClassSession $session): Response
    {
        $enrolled = DB::table('class_session_participants')
            ->where('class_session_id', $session->id)
            ->where('user_id', auth()->id())
            ->exists();
        abort_unless($enrolled, 403);

        $tasks = DB::table('class_tasks')
            ->leftJoin('evaluations_and_tasks', function ($join) {
                $join->on('evaluations_and_tasks.task_id', '=', 'class_tasks.id')
                    ->where('evaluations_and_tasks.user_id', '=', auth()->id());
            })
            ->where('class_tasks.class_session_id', $session->id)
            ->select(
                'class_tasks.id as task_id',
                'class_tasks.title',
                'class_tasks.instructions',
                'class_tasks.due_at',
                'evaluations_and_tasks.id as id',
                'evaluations_and_tasks.status',
                'evaluations_and_tasks.submitted_at',
                'evaluations_and_tasks.score',
                'evaluations_and_tasks.feedback',
            )
            ->get();

        $applicationId = DB::table('applications')
            ->where('user_id', auth()->id())
            ->where('activity_id', $session->activity_id)
            ->value('id');

        return Inertia::render('Applications/Tasks', [
            'session' => $session->only(['id', 'activity_id', 'title', 'starts_at', 'ends_at', 'total_jp']),
            'tasks' => $tasks,
            'backHref' => $applicationId ? '/pendaftaran/'.$applicationId : '/kegiatan-saya',
        ]);
    }

    public function showTask(TaskDefinition $task): Response
    {
        $this->authorize('view', $task);

        $submission = EvaluationTask::where('task_definition_id', $task->id)
            ->where('user_id', auth()->id())
            ->first();

        $file = $submission
            ? DB::table('task_submissions')->where('evaluation_id', $submission->id)->first(['id', 'mime', 'size', 'updated_at'])
            : null;

        $isPastDue = now()->greaterThan($task->due_at);

        $applicationId = DB::table('applications')
            ->where('user_id', auth()->id())
            ->where('activity_id', $task->activity_id)
            ->value('id');

        return Inertia::render('Applications/TaskDetail', [
            'task' => $task->load('activityClass:id,name')->only([
                'id', 'activity_id', 'activity_class_id', 'title', 'instructions', 'due_at', 'allowed_mimes', 'max_size_kb', 'activity_class',
            ]),
            'submission' => $submission,
            'file' => $file,
            'isPastDue' => $isPastDue,
            'isLate' => $isPastDue && ($submission === null || $submission->submitted_at === null || $submission->is_late),
            'backHref' => $applicationId ? '/pendaftaran/'.$applicationId : '/kegiatan-saya',
        ]);
    }

    public function submitTask(Request $request, TaskDefinition $task): RedirectResponse
    {
        $this->authorize('submit', $task);
        abort_if(now()->greaterThan($task->due_at), 422, 'Tenggat tugas sudah lewat. Pengumpulan atau penggantian berkas ditutup.');

        $mimes = implode(',', $task->allowed_mimes ?: config('learning.tasks.allowed_mimes', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']));
        $maxKb = (int) ($task->max_size_kb ?: config('learning.tasks.max_size_kb', 20480));

        $v = $request->validate([
            'file' => ['required', 'file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ]);

        $this->tasks->submit($task, $v['file'], auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas berhasil diunggah.']);

        return back()->with('status', 'Tugas berhasil diunggah.');
    }

    public function downloadTask(Request $request, TaskDefinition $task, ?EvaluationTask $evaluation = null): StreamedResponse
    {
        $target = $evaluation ?? EvaluationTask::where('task_definition_id', $task->id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        abort_unless((int) $target->task_definition_id === $task->id, 404);
        $this->authorize('view', $target);

        $submission = DB::table('task_submissions')->where('evaluation_id', $target->id)->firstOrFail();
        abort_unless(Storage::disk('private')->exists($submission->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'task_submission.downloaded',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['evaluation_id' => $target->id, 'task_definition_id' => $task->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($submission->path);
    }

    public function submit(Request $request, ClassSession $session, int $evaluation): RedirectResponse
    {
        $e = DB::table('evaluations_and_tasks')
            ->where('id', $evaluation)
            ->where('class_session_id', $session->id)
            ->where('user_id', auth()->id())
            ->first();
        abort_unless($e !== null, 403);

        $dueAt = $e->task_id ? DB::table('class_tasks')->where('id', $e->task_id)->value('due_at') : null;
        abort_if($dueAt && now()->greaterThan($dueAt), 422, 'Tenggat tugas lewat.');

        $v = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,ppt,pptx,zip', 'max:20480'],
        ]);

        $evaluationModel = EvaluationTask::whereKey($evaluation)->firstOrFail();
        $this->tasks->submitSessionTask($session, $evaluationModel, $v['file'], auth()->user());

        return back();
    }

    public function download(Request $request, ClassSession $session, int $evaluation): StreamedResponse
    {
        $eval = DB::table('evaluations_and_tasks')
            ->where('id', $evaluation)
            ->where('class_session_id', $session->id)
            ->firstOrFail();

        $isOwner = $eval->user_id === auth()->id();
        $isFacilitator = DB::table('session_facilitators')
            ->where('class_session_id', $session->id)
            ->where('user_id', auth()->id())
            ->exists()
            || $session->facilitator_id === auth()->id();
        abort_unless($isOwner || $isFacilitator, 403);

        $submission = DB::table('task_submissions')->where('evaluation_id', $evaluation)->firstOrFail();
        abort_unless(Storage::disk('private')->exists($submission->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'task_submission.downloaded',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['evaluation_id' => $evaluation, 'class_session_id' => $session->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($submission->path);
    }
}
