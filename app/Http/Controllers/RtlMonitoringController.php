<?php

namespace App\Http\Controllers;

use App\Exports\RtlComplianceExport;
use App\Models\Activity;
use App\Services\RtlComplianceService;
use App\Services\RtlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RtlMonitoringController extends Controller
{
    public function __construct(
        private RtlService $rtl,
        private RtlComplianceService $compliance,
    ) {}

    public function index(Request $request, Activity $activity): Response
    {
        return Inertia::render('Panitia/RtlCompliance', $this->payload($request, $activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Request $request, Activity $activity): array
    {
        Gate::authorize('manageRtl', $activity);
        $this->rtl->backfillForActivity($activity);

        $filters = $request->validate([
            'state' => 'nullable|in:belum_dikirim,terkirim,terlambat,perlu_revisi,dinilai',
            'class_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
        ]);

        $rows = $this->compliance->rows($activity, $filters)->map(function ($row) use ($activity) {
            $row->due_date = $activity->rtl_due_date?->toDateString();
            $row->remaining_days = $this->rtl->remainingDays($activity);

            return $row;
        });

        $user = auth()->user();
        $canSetDueDate = $user->can('setRtlDueDate', $activity);

        return [
            'activity' => [
                'id' => $activity->id,
                'title' => $activity->title,
                'ends_at' => $activity->ends_at->toDateString(),
                'rtl_due_date' => $activity->rtl_due_date?->toDateString(),
                'remaining_days' => $this->rtl->remainingDays($activity),
            ],
            'rows' => $rows->values(),
            'summary' => $this->compliance->summary($rows),
            'classes' => $this->compliance->classes($activity),
            'filters' => [
                'state' => $filters['state'] ?? '',
                'class_id' => $filters['class_id'] ?? '',
                'search' => $filters['search'] ?? '',
            ],
            'stateLabels' => RtlService::STATE_LABELS,
            'canSetDueDate' => $canSetDueDate,
        ];
    }

    public function updateDueDate(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('setRtlDueDate', $activity);

        $minDate = $activity->ends_at->toDateString();
        $rules = ['rtl_due_date' => 'required|date'.($minDate ? '|after_or_equal:'.$minDate : '')];
        $v = $request->validate($rules);

        $this->rtl->setActivityDueDate($activity, $v['rtl_due_date'], auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tenggat RTL kegiatan diperbarui.']);

        return back();
    }

    public function export(Request $request, Activity $activity): BinaryFileResponse
    {
        Gate::authorize('manageRtl', $activity);
        $this->rtl->backfillForActivity($activity);

        $filters = $request->validate([
            'state' => 'nullable|in:belum_dikirim,terkirim,terlambat,perlu_revisi,dinilai',
            'class_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
        ]);

        $rows = $this->compliance->rows($activity, $filters)->map(function ($row) use ($activity) {
            $row->due_date = $activity->rtl_due_date?->toDateString();

            return $row;
        })->values();

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'rtl.exported',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'activity_id' => $activity->id,
                'filters' => $filters,
                'rows' => $rows->count(),
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Excel::download(new RtlComplianceExport($rows), 'rtl-kegiatan-'.$activity->id.'.xlsx');
    }
}
