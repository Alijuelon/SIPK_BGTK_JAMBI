<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Services\FinanceDummyDataService;
use App\Services\PanitiaDummyDataService;
use App\Services\PanitiaMonitoringService;
use App\Support\CommitteeAccess;
use App\Support\PanitiaPosition;
use App\Support\PanitiaWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PanitiaActivityController extends Controller
{
    public function show(Request $request, Activity $activity): Response
    {
        $position = CommitteeAccess::position($request->user(), $activity->id);
        abort_if($position === null || ! in_array($position, PanitiaPosition::POSITIONS, true), 403);

        [$menu, $section] = PanitiaWorkspace::resolve(
            $position,
            (string) $request->string('menu'),
            (string) $request->string('bagian'),
        );

        return Inertia::render('Panitia/ActivityDetail', [
            'activity' => $activity->only(['id', 'title', 'status', 'starts_at', 'ends_at']),
            'position' => $position,
            'positionLabel' => PanitiaPosition::label($position),
            'backHref' => in_array($activity->status, ['completed', 'archived'], true) ? '/panitia/riwayat' : '/panitia/kegiatan',
            'menu' => $menu,
            'menus' => PanitiaWorkspace::menus($position),
            'sectionKey' => $section,
            'canFillDummy' => PanitiaDummyDataService::fillable($activity, $position),
            'section' => $this->section($request, $activity, $section),
        ]);
    }

    /** Lengkapi satu menu posisi pengguna dengan data contoh (khusus lingkungan lokal). */
    public function fillDummy(Request $request, Activity $activity, PanitiaDummyDataService $dummy): RedirectResponse
    {
        abort_unless(FinanceDummyDataService::available(), 404);
        $position = CommitteeAccess::position($request->user(), $activity->id);
        abort_if($position === null || ! in_array($position, PanitiaPosition::POSITIONS, true), 403);

        $menus = array_column(PanitiaWorkspace::menus($position), 'label', 'key');
        $menu = (string) $request->validate(['menu' => ['required', Rule::in(array_keys($menus))]])['menu'];

        DB::transaction(function () use ($request, $activity, $dummy, $position, $menu) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            if (! PanitiaDummyDataService::fillable($locked, $position)) {
                throw ValidationException::withMessages(['dummy' => $position === 'keuangan'
                    ? 'Kegiatan sudah selesai atau nominatifnya sudah dibayar, sehingga data dummy tidak dapat ditambahkan.'
                    : 'Kegiatan sudah selesai atau kelulusannya sudah final, sehingga data dummy tidak dapat ditambahkan.']);
            }

            $dummy->fillMenu($request, $locked, $request->user(), $position, $menu);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id,
                'event' => 'panitia.dummy_filled',
                'ip_address' => $request->ip(),
                'metadata' => json_encode(['activity_id' => $activity->id, 'position' => $position, 'menu' => $menu]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data dummy '.$menus[$menu].' sudah diisi.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function section(Request $request, Activity $activity, string $section): array
    {
        return match ($section) {
            'ringkasan' => app(PanitiaMonitoringService::class)->summary($activity),
            'info' => $this->infoPayload($request, $activity),
            'rencana' => $this->settingsPayload($request, $activity),
            'tim' => $this->teamPayload($activity),
            'pembelajaran' => app(LearningScheduleController::class)->payload($activity),
            'presensi' => app(AttendanceReviewController::class)->recapPayload($activity),
            'rekap-nilai' => app(AssessmentGradingController::class)->recapPayload($activity),
            'operasional' => $this->operationsPayload($request, $activity, ['dokumen', 'notula', 'kehadiran', 'logistik'], ['dokumentasi']),
            'dokumen-rencana' => $this->operationsPayload($request, $activity, ['dokumen'], ['kak', 'tor', 'rab']),
            'dokumen-spj' => $this->operationsPayload($request, $activity, ['dokumen'], ['spj']),
            'surat' => app(OfficialDocumentController::class)->payload($activity),
            'kelulusan' => ['parts' => ['kelulusan']] + app(GraduationController::class)->payload($activity),
            'laporan-akhir' => ['parts' => ['laporan']] + app(GraduationController::class)->payload($activity),
            'peserta' => app(ParticipantController::class)->payload($request, $activity),
            'keuangan' => app(FinanceController::class)->payload((int) $activity->id),
            'rab' => ['parts' => ['ringkasan', 'rab', 'anggaran', 'komitmen']] + app(FinanceController::class)->payload((int) $activity->id),
            'verifikasi-spj' => ['parts' => ['penerima', 'dokumen', 'klaim', 'kehadiran']] + app(FinanceController::class)->payload((int) $activity->id),
            'nominatif', 'pencairan' => ['view' => $section] + app(FinanceController::class)->nominativePayload((int) $activity->id),
            default => abort(404),
        };
    }

    /**
     * Potongan halaman Dokumen & Operasional: hanya panel dan kategori dokumen
     * yang relevan dengan bagian aktif.
     *
     * @param  list<string>  $parts
     * @param  list<string>  $categories
     * @return array<string, mixed>
     */
    private function operationsPayload(Request $request, Activity $activity, array $parts, array $categories): array
    {
        $payload = app(ActivitySupportController::class)->payload($request, $activity);
        $payload['parts'] = $parts;
        $payload['documents'] = $payload['documents']->whereIn('category', $categories)->values();
        $payload['manageableCategories'] = array_values(array_intersect($payload['manageableCategories'], $categories));

        return $payload;
    }

    /** @return array<string, mixed> */
    private function infoPayload(Request $request, Activity $activity): array
    {
        $team = $this->teamPayload($activity);

        return [
            'activity' => $activity->only(['id', 'title', 'status', 'mode', 'location', 'starts_at', 'ends_at', 'quota']),
            'assignment' => $activity->committees()
                ->where('user_id', $request->user()?->id)
                ->first(['position', 'nomor_st', 'tgl_st', 'file_st_url']),
            'tasks' => app(PanitiaMonitoringService::class)->memberTasks($activity),
            'committees' => $team['committees'],
            'sessions' => $team['sessions'],
        ];
    }

    /** @return array<string, mixed> */
    private function settingsPayload(Request $request, Activity $activity): array
    {
        $payload = $this->operationsPayload($request, $activity, ['dokumen', 'rab', 'logistik'], ['kak', 'tor', 'rab']);
        $payload['activity'] = $activity->only([
            'id', 'title', 'status', 'approval_status', 'starts_at', 'ends_at',
            'registration_opens_at', 'registration_closes_at', 'quota', 'targets', 'requirements',
        ]);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function teamPayload(Activity $activity): array
    {
        $committees = $activity->committees()
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->orderBy('activity_committees.position')
            ->get([
                'activity_committees.position',
                'activity_committees.nomor_st',
                'activity_committees.tgl_st',
                'activity_committees.file_st_url',
                'users.id',
                'users.name',
                'users.email',
            ]);

        $sessions = $activity->sessions()
            ->orderBy('starts_at')
            ->get(['id', 'title', 'starts_at', 'ends_at'])
            ->map(function ($session) {
                $session->facilitators = DB::table('session_facilitators')
                    ->join('users', 'users.id', '=', 'session_facilitators.user_id')
                    ->where('class_session_id', $session->id)
                    ->get(['users.id', 'users.name', 'users.email']);

                return $session;
            });

        return [
            'activity' => $activity->only(['id', 'title']),
            'committees' => $committees,
            'sessions' => $sessions,
            'proposedFacilitators' => $activity->proposed_facilitators ?? [],
        ];
    }
}
