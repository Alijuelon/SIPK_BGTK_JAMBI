<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\TaskDefinition;
use App\Services\TaskService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskDefinitionController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
    ) {}

    public function index(Activity $activity): Response
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota'])
            || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            403,
        );

        return Inertia::render('Panitia/Tasks', $this->payload($activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Activity $activity): array
    {
        $user = auth()->user();
        $isCommitteeOrAdmin = $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota']);
        $allowedClassIds = $isCommitteeOrAdmin ? null : CommitteeAccess::facilitatorClassIds($user, $activity->id);

        $tasks = TaskDefinition::where('activity_id', $activity->id)
            ->when($allowedClassIds !== null, function ($q) use ($allowedClassIds) {
                $q->where(function ($sub) use ($allowedClassIds) {
                    $sub->whereNull('activity_class_id')->orWhereIn('activity_class_id', $allowedClassIds);
                });
            })
            ->with('activityClass:id,name')
            ->withCount(['submissions', 'submissions as graded_count' => fn ($q) => $q->where('status', 'graded')])
            ->orderBy('due_at')
            ->get();

        $classes = ActivityClass::where('activity_id', $activity->id)
            ->when($allowedClassIds !== null, fn ($q) => $q->whereIn('id', $allowedClassIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'activity' => $activity->only(['id', 'title', 'starts_at', 'ends_at']),
            'tasks' => $tasks,
            'classes' => $classes,
            'config' => [
                'allowed_mimes' => config('learning.tasks.allowed_mimes', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']),
                'max_size_kb' => config('learning.tasks.max_size_kb', 20480),
            ],
            'canManage' => CommitteeAccess::canManageLearning($user, $activity->id)
                || CommitteeAccess::isActivityFacilitator($user, $activity->id),
        ];
    }

    public function store(Request $request, Activity $activity): RedirectResponse
    {
        $user = auth()->user();
        $facClassIds = CommitteeAccess::facilitatorClassIds($user, $activity->id);
        abort_unless($facClassIds !== [], 403);

        $v = $request->validate([
            'title' => 'required|string|max:200',
            'instructions' => 'required|string|max:5000',
            'activity_class_id' => 'nullable|integer|exists:activity_classes,id',
            'due_at' => 'required|date|after:now',
            'grading_due_at' => 'nullable|date|after_or_equal:due_at',
            'allowed_mimes' => 'nullable|array',
            'allowed_mimes.*' => 'string|max:16',
            'max_size_kb' => 'nullable|integer|min:100|max:51200',
        ]);

        $classId = ! empty($v['activity_class_id']) ? (int) $v['activity_class_id'] : null;

        if ($classId !== null) {
            abort_unless(ActivityClass::whereKey($classId)->where('activity_id', $activity->id)->exists(), 422);
            abort_unless(collect($facClassIds)->contains($classId), 403);
        } else {
            abort(403, 'Fasilitator hanya dapat membuat tugas untuk kelas yang diampunya.');
        }

        $task = $this->tasks->create($activity, $v, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas berhasil dibuat: '.$task->title.'.']);

        return back()->with('status', 'Tugas berhasil dibuat.');
    }

    public function update(Request $request, TaskDefinition $task): RedirectResponse
    {
        $this->authorize('manage', $task);

        $v = $request->validate([
            'title' => 'required|string|max:200',
            'instructions' => 'required|string|max:5000',
            'due_at' => 'required|date',
            'grading_due_at' => 'nullable|date|after_or_equal:due_at',
        ]);

        $this->tasks->update($task, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas berhasil diperbarui.']);

        return back()->with('status', 'Tugas berhasil diperbarui.');
    }

    public function destroy(TaskDefinition $task): RedirectResponse
    {
        $this->authorize('manage', $task);
        $this->tasks->delete($task, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas dihapus.']);

        return back()->with('status', 'Tugas dihapus.');
    }
}
