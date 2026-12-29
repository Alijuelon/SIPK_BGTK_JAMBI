<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\CommitteeAccess;
use App\Support\PanitiaPosition;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PanitiaActivityController extends Controller
{
    /** @var array<string, array<string, string>> */
    private const MENUS = [
        'pj' => [
            'pembelajaran' => 'Daftar Semua Kegiatan',
            'presensi' => 'Monitoring Kinerja Panitia',
            'operasional' => 'Validasi Rencana Kegiatan',
            'kelulusan' => 'Paraf / Validasi Kelulusan & Laporan',
            'rekap-nilai' => 'Rekap Evaluasi Penyelenggaraan',
            'surat' => 'Arsip Kegiatan',
        ],
        'ketua' => [
            'pengaturan' => 'Pengaturan & RAB',
            'tim' => 'Tim & Narasumber',
            'peserta' => 'Approval Peserta',
            'pembelajaran' => 'Pembelajaran',
            'kelulusan' => 'Kelulusan',
            'laporan-akhir' => 'Laporan Pelaksanaan',
            'presensi' => 'Presensi',
        ],
        'anggota' => [
            'peserta' => 'Verifikasi Pendaftaran',
            'pembelajaran' => 'Pembagian Kelas / Kelompok',
            'presensi' => 'Presensi & Daftar Hadir',
            'operasional' => 'Dokumentasi & Materi',
            'rekap-nilai' => 'Tugas & Nilai',
            'kelulusan' => 'Generate & Distribusi Sertifikat',
        ],
        'keuangan' => [
            'keuangan' => 'Keuangan',
            'operasional' => 'Operasional',
        ],
    ];

    public function show(Request $request, Activity $activity): Response
    {
        $position = CommitteeAccess::position($request->user(), $activity->id);
        abort_if($position === null || ! in_array($position, PanitiaPosition::POSITIONS, true), 403);

        $menus = self::MENUS[$position];
        $menu = (string) $request->query('menu', '');
        if (! array_key_exists($menu, $menus)) {
            $menu = (string) array_key_first($menus);
        }

        return Inertia::render('Panitia/ActivityDetail', [
            'activity' => $activity->only(['id', 'title', 'status', 'starts_at', 'ends_at']),
            'position' => $position,
            'positionLabel' => PanitiaPosition::label($position),
            'backHref' => '/panitia/'.$position.'/kegiatan',
            'menu' => $menu,
            'menus' => collect($menus)->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
            ])->values()->all(),
            'section' => $this->section($request, $activity, $menu),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function section(Request $request, Activity $activity, string $menu): array
    {
        return match ($menu) {
            'pengaturan' => $this->settingsPayload($request, $activity),
            'tim' => $this->teamPayload($activity),
            'pembelajaran' => app(LearningScheduleController::class)->payload($activity),
            'presensi' => app(AttendanceReviewController::class)->recapPayload($activity),
            'rekap-nilai' => app(AssessmentGradingController::class)->recapPayload($activity),
            'rtl' => app(RtlMonitoringController::class)->payload($request, $activity),
            'operasional' => app(ActivitySupportController::class)->payload($request, $activity),
            'surat' => app(OfficialDocumentController::class)->payload($activity),
            'kelulusan' => app(GraduationController::class)->payload($activity),
            'laporan-akhir' => app(GraduationController::class)->payload($activity),
            'peserta' => app(ParticipantController::class)->payload($request, $activity),
            'keuangan' => app(FinanceController::class)->payload((int) $activity->id),
        };
    }

    /** @return array<string, mixed> */
    private function settingsPayload(Request $request, Activity $activity): array
    {
        $payload = app(ActivitySupportController::class)->payload($request, $activity);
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
                $session->facilitators = \Illuminate\Support\Facades\DB::table('session_facilitators')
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
