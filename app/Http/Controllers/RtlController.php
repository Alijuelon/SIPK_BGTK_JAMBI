<?php

namespace App\Http\Controllers;

use App\Models\ActivityClass;
use App\Models\EvaluationTask;
use App\Models\RtlAttachment;
use App\Services\RtlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RtlController extends Controller
{
    public function __construct(private RtlService $rtl) {}

    private function dueDateLabel(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }
        $date = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);

        return $this->rtl->formatDate($date);
    }

    /** @return array<string, mixed> */
    private function presentForParticipant(EvaluationTask $report, ?object $activity = null): array
    {
        $activity ??= DB::table('activities')->where('id', $report->activity_id)->first(['id', 'title', 'rtl_due_date']);
        $state = $this->rtl->stateFor($report, $activity);

        return [
            'id' => $report->id,
            'activity_id' => $report->activity_id,
            'activity_title' => $activity->title ?? null,
            'title' => $report->title,
            'plan_text' => $report->plan_text,
            'implementation_text' => $report->implementation_text,
            'result_text' => $report->result_text,
            'status' => $report->status,
            'state' => $state,
            'state_label' => $this->rtl->stateLabel($state),
            'due_date' => $this->dueDateLabel($activity->rtl_due_date ?? null),
            'remaining_days' => $this->rtl->remainingDays($activity),
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'is_late' => (bool) $report->is_late,
            'score' => $report->score,
            'score_label' => $this->rtl->formatScore($report->score),
            'feedback' => $report->feedback,
            'revision_count' => (int) $report->revision_count,
            'revision_due_at' => $report->revision_due_at?->toIso8601String(),
            'graded_at' => $report->graded_at?->toIso8601String(),
            'editable' => ! $this->rtl->isLocked($report),
        ];
    }

    public function index(): Response
    {
        $user = auth()->user();
        $this->rtl->ensureForUser($user);

        $reports = EvaluationTask::where('task_type', 'rtl')
            ->where('user_id', $user->id)
            ->with(['attachments', 'activity:id,title,rtl_due_date'])
            ->orderByDesc('activity_id')
            ->get();

        $items = $reports->map(function (EvaluationTask $report) {
            $activity = $report->activity;
            $item = $this->presentForParticipant($report, $activity);
            $item['attachments_count'] = $report->attachments->count();

            return $item;
        })->values();

        return Inertia::render('Rtl/Index', ['reports' => $items]);
    }

    public function show(EvaluationTask $report): Response
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('view', $report);

        $user = auth()->user();
        $isOwner = (string) $report->user_id === (string) $user->id;
        if ($isOwner) {
            $this->rtl->ensureForUser($user);
            $report->refresh();
        }

        $activity = DB::table('activities')->where('id', $report->activity_id)->first(['id', 'title', 'rtl_due_date']);
        $attachments = RtlAttachment::where('evaluation_id', $report->id)->orderBy('id')->get()
            ->map(fn (RtlAttachment $a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'mime' => $a->mime,
                'size' => $a->size,
                'url' => '/rtl/bukti/'.$a->id.'/unduh',
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values();

        $data = $this->presentForParticipant($report, $activity);
        $data['attachments'] = $attachments;
        $data['can_edit'] = $isOwner && ! $this->rtl->isLocked($report)
            && $this->rtl->hasIssuedCertificate((string) $report->user_id, (int) $report->activity_id);
        $data['upload'] = [
            'max_files' => (int) config('learning.rtl.max_files', 5),
            'max_size_kb' => (int) config('learning.rtl.max_size_kb', 10240),
            'allowed_mimes' => config('learning.rtl.allowed_mimes', []),
        ];

        $applicationId = DB::table('applications')
            ->where('user_id', $user->id)
            ->where('activity_id', $report->activity_id)
            ->value('id');

        return Inertia::render('Rtl/Show', [
            'report' => $data,
            'can_view_own' => $isOwner,
            'backHref' => $applicationId ? '/pendaftaran/'.$applicationId : '/rtl',
        ]);
    }

    public function saveDraft(Request $request, EvaluationTask $report): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('rtlSubmit', $report);

        $v = $request->validate([
            'title' => 'nullable|string|max:255',
            'plan_text' => 'nullable|string|max:20000',
            'implementation_text' => 'nullable|string|max:20000',
            'result_text' => 'nullable|string|max:20000',
        ]);

        $this->rtl->saveDraft($report, $v);

        return back()->with('status', 'Draf laporan RTL disimpan.');
    }

    public function submit(Request $request, EvaluationTask $report): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('rtlSubmit', $report);

        $v = $request->validate([
            'title' => 'required|string|max:255',
            'plan_text' => 'required|string|max:20000',
            'implementation_text' => 'required|string|max:20000',
            'result_text' => 'required|string|max:20000',
        ]);

        $this->rtl->submit($report, $v, auth()->user());

        return back()->with('status', 'Laporan RTL berhasil diajukan.');
    }

    public function uploadEvidence(Request $request, EvaluationTask $report): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('rtlSubmit', $report);

        $maxKb = (int) config('learning.rtl.max_size_kb', 10240);
        $allowed = implode(',', config('learning.rtl.allowed_mimes', ['pdf', 'jpg', 'jpeg', 'png']));
        $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimes:'.$allowed],
        ]);

        $this->rtl->addAttachment($report, $request->file('file'));

        return back()->with('status', 'Bukti laporan RTL berhasil diunggah.');
    }

    public function destroyEvidence(EvaluationTask $report, RtlAttachment $attachment): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl' && $attachment->evaluation_id === $report->id, 404);
        Gate::authorize('rtlSubmit', $report);

        $this->rtl->removeAttachment($attachment, auth()->user());

        return back()->with('status', 'Bukti laporan RTL dihapus.');
    }

    public function downloadAttachment(RtlAttachment $attachment): StreamedResponse
    {
        $report = EvaluationTask::find($attachment->evaluation_id);
        abort_unless($report && $report->task_type === 'rtl', 404);
        Gate::authorize('view', $report);
        abort_unless(Storage::disk('private')->exists($attachment->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'rtl.attachment_downloaded',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'metadata' => json_encode([
                'evaluation_id' => $report->id,
                'attachment_id' => $attachment->id,
                'name' => $attachment->original_name,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($attachment->path, $attachment->original_name);
    }

    public function legacyShow(int $application): RedirectResponse
    {
        $app = DB::table('applications')->where('id', $application)->where('user_id', auth()->id())->first();
        abort_unless($app !== null, 403);

        $this->rtl->ensureForUser(auth()->user());
        $report = EvaluationTask::where('task_type', 'rtl')
            ->where('user_id', auth()->id())
            ->where('activity_id', $app->activity_id)
            ->first();

        abort_if($report === null, 404, 'Laporan RTL belum tersedia untuk kegiatan ini.');

        return redirect('/rtl/'.$report->id);
    }

    public function facilitatorIndex(Request $request): Response
    {
        return Inertia::render('Facilitator/Rtl', $this->facilitatorPayload($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function facilitatorPayload(Request $request, ?int $activityId = null): array
    {
        $userId = auth()->id();
        $sessionBase = fn () => DB::table('class_sessions as cs')
            ->where(function ($q) use ($userId) {
                $q->where('cs.facilitator_id', $userId)
                    ->orWhereExists(function ($sub) use ($userId) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'cs.id')
                            ->where('sf.user_id', $userId);
                    });
            });

        $classIds = $sessionBase()->whereNotNull('cs.activity_class_id')->distinct()->pluck('cs.activity_class_id')->all();
        $activityIds = $sessionBase()->distinct()->pluck('cs.activity_id')->all();

        $filters = $request->validate([
            'status' => 'nullable|in:queue,graded,revision,all',
            'activity_id' => 'nullable|integer',
        ]);
        if ($activityId !== null) {
            $filters['activity_id'] = $activityId;
        }
        $tab = $filters['status'] ?? 'queue';

        $query = EvaluationTask::query()
            ->where('task_type', 'rtl')
            ->where(function ($q) use ($classIds, $activityIds) {
                if ($classIds !== []) {
                    $q->orWhereIn('activity_class_id', $classIds);
                }
                if ($activityIds !== []) {
                    $q->orWhere(function ($sub) use ($activityIds) {
                        $sub->whereNull('activity_class_id')->whereIn('activity_id', $activityIds);
                    });
                }
                if ($classIds === [] && $activityIds === []) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when(! empty($filters['activity_id']), fn ($q) => $q->where('activity_id', (int) $filters['activity_id']));

        if ($tab === 'queue') {
            $query->where('status', 'submitted');
        } elseif ($tab === 'graded') {
            $query->where('status', 'graded');
        } elseif ($tab === 'revision') {
            $query->where('status', 'revision');
        }

        $reports = $query->orderBy('submitted_at')->orderBy('id')->get();
        $reportIds = $reports->pluck('id')->all();

        $users = DB::table('users')->whereIn('id', $reports->pluck('user_id')->all())->get(['id', 'name', 'email'])->keyBy('id');
        $activities = DB::table('activities')->whereIn('id', $reports->pluck('activity_id')->all())->get(['id', 'title', 'rtl_due_date'])->keyBy('id');
        $classes = ActivityClass::whereIn('id', $reports->pluck('activity_class_id')->filter()->all())->get(['id', 'name'])->keyBy('id');
        $attachments = RtlAttachment::whereIn('evaluation_id', $reportIds)->orderBy('id')->get()
            ->groupBy('evaluation_id')
            ->map(fn ($group) => $group->map(fn (RtlAttachment $a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'size' => $a->size,
                'mime' => $a->mime,
                'url' => '/rtl/bukti/'.$a->id.'/unduh',
            ])->values()->all());

        $items = $reports->map(function (EvaluationTask $report) use ($users, $activities, $classes, $attachments) {
            $activity = $activities->get($report->activity_id);
            $user = $users->get($report->user_id);
            $state = $this->rtl->stateFor($report, $activity);

            return [
                'id' => $report->id,
                'activity_id' => $report->activity_id,
                'activity_title' => $activity->title ?? null,
                'class_name' => $report->activity_class_id ? ($classes->get($report->activity_class_id)?->name) : null,
                'participant_name' => $user->name ?? null,
                'participant_email' => $user->email ?? null,
                'title' => $report->title,
                'plan_text' => $report->plan_text,
                'implementation_text' => $report->implementation_text,
                'result_text' => $report->result_text,
                'status' => $report->status,
                'state' => $state,
                'state_label' => $this->rtl->stateLabel($state),
                'due_date' => $this->dueDateLabel($activity->rtl_due_date ?? null),
                'remaining_days' => $this->rtl->remainingDays($activity),
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'is_late' => (bool) $report->is_late,
                'score' => $report->score,
                'score_label' => $this->rtl->formatScore($report->score),
                'feedback' => $report->feedback,
                'revision_count' => (int) $report->revision_count,
                'revision_due_at' => $report->revision_due_at?->toIso8601String(),
                'graded_at' => $report->graded_at?->toIso8601String(),
                'attachments' => $attachments->get($report->id, []),
                'can_request_revision' => $report->status === 'submitted' && (int) $report->revision_count < 1,
                'can_grade' => in_array($report->status, ['submitted', 'graded'], true),
                'is_regrade' => $report->status === 'graded',
            ];
        })->sortBy(fn (array $item) => [
            $item['due_date'] ?? '9999-12-31',
            $item['submitted_at'] ?? '',
        ])->values();

        $facilitatedActivities = DB::table('activities')
            ->whereIn('id', DB::table('class_sessions as cs')
                ->where(function ($q) use ($userId) {
                    $q->where('cs.facilitator_id', $userId)
                        ->orWhereExists(function ($sub) use ($userId) {
                            $sub->selectRaw('1')->from('session_facilitators as sf')
                                ->whereColumn('sf.class_session_id', 'cs.id')->where('sf.user_id', $userId);
                        });
                })
                ->distinct()
                ->pluck('cs.activity_id'))
            ->orderBy('title')
            ->get(['id', 'title']);

        $counts = EvaluationTask::where('task_type', 'rtl')
            ->where(function ($q) use ($classIds, $activityIds) {
                if ($classIds !== []) {
                    $q->orWhereIn('activity_class_id', $classIds);
                }
                if ($activityIds !== []) {
                    $q->orWhere(function ($sub) use ($activityIds) {
                        $sub->whereNull('activity_class_id')->whereIn('activity_id', $activityIds);
                    });
                }
                if ($classIds === [] && $activityIds === []) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'reports' => $items,
            'activities' => $facilitatedActivities,
            'filters' => ['status' => $tab, 'activity_id' => $filters['activity_id'] ?? ''],
            'counts' => [
                'queue' => (int) ($counts['submitted'] ?? 0),
                'graded' => (int) ($counts['graded'] ?? 0),
                'revision' => (int) ($counts['revision'] ?? 0),
            ],
            'score_range' => ['min' => 0, 'max' => 100],
        ];
    }

    public function facilitatorGrade(Request $request, EvaluationTask $report): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('rtlGrade', $report);

        $v = $request->validate([
            'score' => 'required|numeric|min:0|max:100',
            'feedback' => 'required|string|max:2000',
            'reason' => 'nullable|string|max:500',
        ]);

        $updated = $this->rtl->grade($report, (float) $v['score'], $v['feedback'], auth()->user(), $v['reason'] ?? null);

        return back()->with('status', $updated->status === 'graded' ? 'Nilai RTL disimpan.' : 'Nilai RTL diperbarui.');
    }

    public function facilitatorRequestRevision(Request $request, EvaluationTask $report): RedirectResponse
    {
        abort_unless($report->task_type === 'rtl', 404);
        Gate::authorize('rtlGrade', $report);

        $v = $request->validate([
            'feedback' => 'required|string|max:2000',
            'revision_due_at' => 'required|date|after:today',
        ]);

        $this->rtl->requestRevision($report, $v['feedback'], $v['revision_due_at'], auth()->user());

        return back()->with('status', 'Permintaan revisi RTL dikirim ke peserta.');
    }
}
