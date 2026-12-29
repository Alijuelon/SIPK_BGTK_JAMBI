<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Services\FinanceFoundationService;
use App\Services\RtlComplianceService;
use App\Services\RtlService;
use App\Support\PanitiaPosition;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class RoleDashboardController extends Controller
{
    /** @var array<string, array<string, array{component: string, title: string}>> */
    private const PANITIA_SECTIONS = [
        'pj' => [
            'kegiatan' => ['component' => 'Panitia/Pj/Kegiatan', 'title' => 'Kegiatan'],
            'monitoring' => ['component' => 'Panitia/Pj/Monitoring', 'title' => 'Monitoring'],
            'persetujuan' => ['component' => 'Panitia/Pj/Persetujuan', 'title' => 'Persetujuan'],
            'evaluasi' => ['component' => 'Panitia/Pj/Evaluasi', 'title' => 'Rekap Evaluasi Penyelenggaraan'],
            'arsip' => ['component' => 'Panitia/Pj/Arsip', 'title' => 'Arsip Kegiatan'],
        ],
        'ketua' => [
            'kegiatan' => ['component' => 'Panitia/Ketua/Kegiatan', 'title' => 'Kegiatan'],
            'peserta' => ['component' => 'Panitia/Ketua/Peserta', 'title' => 'Peserta'],
            'tim-panitia' => ['component' => 'Panitia/Ketua/TimPanitia', 'title' => 'Tim Panitia'],
        ],
        'anggota' => [
            'kegiatan' => ['component' => 'Panitia/Anggota/Kegiatan', 'title' => 'Kegiatan'],
            'peserta' => ['component' => 'Panitia/Anggota/Peserta', 'title' => 'Peserta'],
            'tugas-saya' => ['component' => 'Panitia/Anggota/TugasSaya', 'title' => 'Tugas Saya'],
        ],
        'keuangan' => [
            'kegiatan' => ['component' => 'Panitia/Keuangan/Kegiatan', 'title' => 'Kegiatan'],
            'transaksi' => ['component' => 'Panitia/Keuangan/Transaksi', 'title' => 'Transaksi'],
            'spj' => ['component' => 'Panitia/Keuangan/Spj', 'title' => 'SPJ'],
            'laporan-keuangan' => ['component' => 'Panitia/Keuangan/LaporanKeuangan', 'title' => 'Laporan Keuangan'],
        ],
    ];

    /** @var array<string, array<string, string>> */
    private const PANITIA_CONTENT = [
        'ketua' => [
            'peserta' => 'participants',
        ],
        'anggota' => [
            'peserta' => 'participants',
            'tugas-saya' => 'tasks',
        ],
        'keuangan' => [
            'transaksi' => 'finance',
            'spj' => 'operations',
        ],
    ];

    public function __construct(private RtlComplianceService $rtlCompliance) {}

    public function participant(): Response
    {
        $userId = auth()->id();

        $applications = DB::table('applications')
            ->join('activities', 'activities.id', '=', 'applications.activity_id')
            ->where('applications.user_id', $userId)
            ->select(
                'applications.id',
                'applications.activity_id',
                'applications.status',
                'applications.updated_at',
                'activities.title as activity_title',
                'activities.mode as activity_mode',
                'activities.starts_at',
            )
            ->latest('applications.id')
            ->limit(6)
            ->get();

        $sessionMap = DB::table('class_session_participants')
            ->join('class_sessions', 'class_sessions.id', '=', 'class_session_participants.class_session_id')
            ->where('class_session_participants.user_id', $userId)
            ->pluck('class_sessions.id', 'class_sessions.activity_id');

        $applications = $applications->map(function ($app) use ($sessionMap) {
            $app->session_id = $sessionMap[$app->activity_id] ?? null;

            return $app;
        });

        $rtlService = app(RtlService::class);
        $rtlService->ensureForUser(auth()->user());
        $rtlMap = DB::table('evaluations_and_tasks')
            ->where('task_type', 'rtl')
            ->where('user_id', $userId)
            ->pluck('id', 'activity_id');
        $applications = $applications->map(function ($app) use ($rtlMap) {
            $app->rtl_report_id = $rtlMap[$app->activity_id] ?? null;

            return $app;
        });

        $taskCounts = DB::table('evaluations_and_tasks')
            ->where('user_id', $userId)
            ->selectRaw('sum(case when submitted_at is not null then 1 else 0 end) as done, sum(case when submitted_at is null then 1 else 0 end) as pending')
            ->first();
        $statusCounts = DB::table('applications')
            ->where('user_id', $userId)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $statusGroups = [
            'Draf / Revisi' => ['draft', 'needs_revision'],
            'Proses' => ['submitted', 'under_review', 'valid', 'selected', 'waitlisted', 'confirmed'],
            'Aktif / Lulus' => ['active_participant', 'passed'],
            'Tidak Lulus / Mundur' => ['failed', 'rejected', 'withdrawn'],
        ];
        $statusLabels = [];
        $statusValues = [];
        foreach ($statusGroups as $label => $statuses) {
            $total = array_sum(array_map(fn ($s) => (int) ($statusCounts[$s] ?? 0), $statuses));
            if ($total > 0) {
                $statusLabels[] = $label;
                $statusValues[] = $total;
            }
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'total_applications' => DB::table('applications')->where('user_id', $userId)->count(),
                'active_or_passed' => DB::table('applications')
                    ->where('user_id', $userId)
                    ->whereIn('status', ['selected', 'active_participant', 'passed'])
                    ->count(),
                'pending_tasks' => DB::table('evaluations_and_tasks')
                    ->where('user_id', $userId)
                    ->whereNull('submitted_at')
                    ->count(),
                'certificates' => DB::table('tte_documents')
                    ->join('applications', 'applications.id', '=', 'tte_documents.application_id')
                    ->where('applications.user_id', $userId)
                    ->where('tte_documents.doc_type', 'sertifikat')
                    ->where('tte_documents.tte_status', 'signed')
                    ->count(),
            ],
            'charts' => [
                'taskProgress' => [
                    'labels' => ['Selesai', 'Belum'],
                    'values' => [(int) ($taskCounts->done ?? 0), (int) ($taskCounts->pending ?? 0)],
                ],
                'applicationStatus' => [
                    'labels' => $statusLabels,
                    'values' => $statusValues,
                ],
            ],
            'applications' => $applications,
            'todos' => $this->participantTodos((string) $userId),
        ]);
    }

    /** @return array<int, array{key: string, label: string, count: int, href: string}> */
    private function participantTodos(string $userId): array
    {
        $todos = [];

        $draft = DB::table('applications')->where('user_id', $userId)->whereIn('status', ['draft', 'needs_revision'])->count();
        if ($draft > 0) {
            $todos[] = ['key' => 'applications', 'label' => 'Lengkapi pendaftaran / revisi berkas', 'count' => $draft, 'href' => '/kegiatan-saya'];
        }

        $confirm = DB::table('applications')->where('user_id', $userId)->where('status', 'selected')->count();
        if ($confirm > 0) {
            $todos[] = ['key' => 'confirmation', 'label' => 'Konfirmasi kehadiran kegiatan', 'count' => $confirm, 'href' => '/kegiatan-saya'];
        }

        $tasks = DB::table('evaluations_and_tasks')
            ->where('user_id', $userId)
            ->whereNull('submitted_at')
            ->when(Schema::hasColumn('evaluations_and_tasks', 'task_type'), fn ($q) => $q->where(fn ($inner) => $inner->where('task_type', '!=', 'rtl')->orWhereNull('task_type')))
            ->count();
        if ($tasks > 0) {
            $todos[] = ['key' => 'tasks', 'label' => 'Kerjakan tugas / evaluasi', 'count' => $tasks, 'href' => '/kegiatan-saya'];
        }

        $rtlId = DB::table('evaluations_and_tasks')->where('user_id', $userId)->where('task_type', 'rtl')->whereIn('status', ['draft', 'revision_requested'])->value('id');
        if ($rtlId) {
            $todos[] = ['key' => 'rtl', 'label' => 'Lengkapi laporan RTL', 'count' => 1, 'href' => '/rtl/'.$rtlId];
        }

        $claimActivity = DB::table('financial_claims')->where('user_id', $userId)->where('status', 'returned')->value('activity_id');
        if ($claimActivity) {
            $count = DB::table('financial_claims')->where('user_id', $userId)->where('status', 'returned')->count();
            $todos[] = ['key' => 'claims', 'label' => 'Perbaiki klaim yang dikembalikan', 'count' => $count, 'href' => '/kegiatan/'.$claimActivity.'/klaim'];
        }

        $certReady = DB::table('tte_documents')
            ->join('applications', 'applications.id', '=', 'tte_documents.application_id')
            ->where('applications.user_id', $userId)
            ->where('tte_documents.doc_type', 'sertifikat')
            ->where('tte_documents.tte_status', 'signed')
            ->count();
        if ($certReady > 0) {
            $todos[] = ['key' => 'certificates', 'label' => 'Unduh sertifikat Anda', 'count' => $certReady, 'href' => '/sertifikat-saya'];
        }

        return $todos;
    }

    public function adminBgtk(): Response
    {
        $pendingApproval = DB::table('activities')->where('approval_status', 'pending_approval')->count();
        $incompleteProfiles = DB::table('applications')
            ->leftJoin('application_profiles', 'application_profiles.application_id', '=', 'applications.id')
            ->whereIn('applications.status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->where(fn ($q) => $q->whereNull('application_profiles.id')->orWhereNull('application_profiles.nik_encrypted')->orWhereNull('application_profiles.account_encrypted'))
            ->count();

        $actions = [];
        if ($pendingApproval > 0) {
            $actions[] = ['key' => 'approval', 'label' => 'Kegiatan menunggu persetujuan pimpinan', 'count' => $pendingApproval, 'href' => '/admin-bgtk/activities'];
        }
        if ($incompleteProfiles > 0) {
            $actions[] = ['key' => 'profiles', 'label' => 'Peserta dengan data/berkas belum lengkap', 'count' => $incompleteProfiles, 'href' => '/admin-bgtk/monitoring'];
        }

        $activityStatusLabels = [
            'draft' => 'Draf',
            'pending_approval' => 'Menunggu Persetujuan',
            'approved' => 'Disetujui',
            'open' => 'Dibuka',
            'ongoing' => 'Berlangsung',
            'completed' => 'Selesai',
            'archived' => 'Diarsipkan',
        ];
        $activityStatusCounts = DB::table('activities')
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $activityStatusChart = ['labels' => [], 'values' => []];
        foreach ($activityStatusLabels as $key => $label) {
            $total = (int) ($activityStatusCounts[$key] ?? 0);
            if ($total > 0) {
                $activityStatusChart['labels'][] = $label;
                $activityStatusChart['values'][] = $total;
            }
        }

        $topActivities = DB::table('activities')
            ->leftJoin('applications', 'applications.activity_id', '=', 'activities.id')
            ->select('activities.title', DB::raw('count(applications.id) as total'))
            ->groupBy('activities.id', 'activities.title')
            ->orderByDesc('total')
            ->limit(8)
            ->get();
        $applicantsByActivity = [
            'labels' => $topActivities->map(fn ($row) => mb_strimwidth((string) $row->title, 0, 22, '…'))->values()->all(),
            'values' => $topActivities->map(fn ($row) => (int) $row->total)->values()->all(),
        ];

        $levelRows = DB::table('application_profiles')
            ->whereNotNull('level')
            ->where('level', '!=', '')
            ->select('level', DB::raw('count(*) as total'))
            ->groupBy('level')
            ->orderByDesc('total')
            ->get();

        return Inertia::render('AdminBgtk/Dashboard', [
            'stats' => [
                'activities' => DB::table('activities')->count(),
                'open_activities' => DB::table('activities')->where('status', 'open')->count(),
                'pending_approval' => $pendingApproval,
                'applications' => DB::table('applications')->count(),
            ],
            'actions' => $actions,
            'charts' => [
                'activityStatus' => $activityStatusChart,
                'applicantsByActivity' => $applicantsByActivity,
                'levelBreakdown' => [
                    'labels' => $levelRows->pluck('level')->all(),
                    'values' => $levelRows->map(fn ($row) => (int) $row->total)->values()->all(),
                ],
            ],
            'activities' => DB::table('activities')->latest()->limit(10)->get(),
        ]);
    }

    public function panitia(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('panitia'), 403);

        $assignments = $this->panitiaAssignments($user);

        if ($assignments === []) {
            return Inertia::render('Panitia/Empty');
        }

        $active = array_values(array_filter($assignments, fn ($a) => ! in_array($a['status'], ['completed', 'archived'], true)));
        $history = array_values(array_filter($assignments, fn ($a) => in_array($a['status'], ['completed', 'archived'], true)));

        $roleCounts = [];
        foreach ($assignments as $assignment) {
            $roleCounts[$assignment['position']] = ($roleCounts[$assignment['position']] ?? 0) + 1;
        }

        $actions = [];
        foreach ($active as $activity) {
            foreach ($activity['actions'] as $action) {
                $actions[] = $action + [
                    'activity_id' => $activity['id'],
                    'activity_title' => $activity['title'],
                    'position' => $activity['position'],
                    'position_label' => $activity['position_label'],
                ];
            }
        }

        $year = (int) now()->year;
        $completedThisYear = array_filter(
            $history,
            fn ($a) => (int) substr((string) ($a['ends_at'] ?? $a['starts_at'] ?? ''), 0, 4) === $year
        );

        return Inertia::render('Panitia/Dashboard', [
            'userName' => (string) $user->name,
            'stats' => [
                'active_activities' => count($active),
                'completed_activities' => count($history),
                'completed_this_year' => count($completedThisYear),
                'role_counts' => collect(PanitiaPosition::POSITIONS)
                    ->map(fn ($key) => ['key' => $key, 'label' => PanitiaPosition::label($key), 'count' => $roleCounts[$key] ?? 0])
                    ->values()
                    ->all(),
                'year' => $year,
            ],
            'actions' => $actions,
        ]);
    }

    public function panitiaKegiatan(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasRole('panitia'), 403);

        $peran = strtolower(trim((string) $request->query('peran', '')));
        $activities = array_values(array_filter(
            $this->panitiaAssignments($user),
            fn ($a) => ! in_array($a['status'], ['completed', 'archived'], true)
        ));
        $counts = $this->positionCounts($activities);

        if (in_array($peran, PanitiaPosition::POSITIONS, true)) {
            $activities = array_values(array_filter($activities, fn ($a) => $a['position'] === $peran));
        } else {
            $peran = '';
        }

        return Inertia::render('Panitia/Kegiatan', [
            'activities' => $activities,
            'counts' => $counts,
            'filters' => ['peran' => $peran],
            'positions' => collect(PanitiaPosition::POSITIONS)
                ->map(fn ($key) => ['key' => $key, 'label' => PanitiaPosition::label($key)])
                ->values()
                ->all(),
        ]);
    }

    public function panitiaRiwayat(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasRole('panitia'), 403);

        $peran = strtolower(trim((string) $request->query('peran', '')));
        $tahun = trim((string) $request->query('tahun', ''));
        $dari = trim((string) $request->query('dari', ''));
        $sampai = trim((string) $request->query('sampai', ''));

        $history = array_values(array_filter(
            $this->panitiaAssignments($user),
            fn ($a) => in_array($a['status'], ['completed', 'archived'], true)
        ));

        $years = collect($history)
            ->map(fn ($a) => (int) substr((string) ($a['ends_at'] ?? $a['starts_at'] ?? ''), 0, 4))
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        if ($tahun !== '' && ctype_digit($tahun)) {
            $history = array_values(array_filter(
                $history,
                fn ($a) => (int) substr((string) ($a['ends_at'] ?? $a['starts_at'] ?? ''), 0, 4) === (int) $tahun
            ));
        } else {
            $tahun = '';
        }

        $validDate = fn (string $date): bool => $date !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') === $date;
        $dari = $validDate($dari) ? $dari : '';
        $sampai = $validDate($sampai) ? $sampai : '';
        if ($dari && $sampai && $dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ($dari || $sampai) {
            $history = array_values(array_filter($history, function ($a) use ($dari, $sampai): bool {
                $start = (string) ($a['starts_at'] ?? '');
                $end = (string) ($a['ends_at'] ?? $start);

                return ($sampai === '' || $start <= $sampai)
                    && ($dari === '' || $end >= $dari);
            }));
        }

        $counts = $this->positionCounts($history);

        if (in_array($peran, PanitiaPosition::POSITIONS, true)) {
            $history = array_values(array_filter($history, fn ($a) => $a['position'] === $peran));
        } else {
            $peran = '';
        }

        return Inertia::render('Panitia/Riwayat', [
            'activities' => array_map(fn ($a) => $this->scopeRiwayatForPosition($a), $history),
            'counts' => $counts,
            'filters' => ['peran' => $peran, 'tahun' => $tahun, 'dari' => $dari, 'sampai' => $sampai],
            'years' => $years,
            'positions' => collect(PanitiaPosition::POSITIONS)
                ->map(fn ($key) => ['key' => $key, 'label' => PanitiaPosition::label($key)])
                ->values()
                ->all(),
        ]);
    }

    public function panitiaRiwayatPdf(Request $request, int $activity): \Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        abort_unless($user->hasRole('panitia'), 403);

        $assignments = collect($this->panitiaAssignments($user))
            ->filter(fn ($a) => (int) $a['id'] === $activity && in_array($a['status'], ['completed', 'archived'], true));

        $peran = strtolower(trim((string) $request->query('peran', '')));
        if (in_array($peran, PanitiaPosition::POSITIONS, true)) {
            $assignments = $assignments->filter(fn ($a) => $a['position'] === $peran);
        }

        $a = $assignments->first();
        abort_unless($a, 404);
        $a = $this->scopeRiwayatForPosition($a);

        $finalReportLabels = [
            '' => 'Belum diajukan',
            'draft' => 'Draf',
            'submitted' => 'Diajukan',
            'revision' => 'Perlu revisi',
            'internally_approved' => 'Disetujui internal',
            'approved' => 'Disahkan',
        ];
        $finalReport = $finalReportLabels[$a['final_report_status']] ?? $a['final_report_status'];
        $nominativeLabels = [
            'draft' => 'Draf',
            'pending_approval' => 'Menunggu persetujuan',
            'approved' => 'Disetujui',
            'paid' => 'Cair',
        ];
        $nominative = $a['nominative_status'] !== null
            ? ($nominativeLabels[$a['nominative_status']] ?? $a['nominative_status'])
            : 'Belum dibuat';
        $attendanceValid = max(0, $a['attendance_total'] - $a['pending_attendance']);
        $canViewParticipants = in_array($a['position'], ['pj', 'ketua', 'anggota'], true);
        $canViewFinance = in_array($a['position'], ['pj', 'ketua', 'keuangan'], true);

        $summary = [];
        if ($canViewParticipants) {
            $summary['Pendaftar'] = $a['applicants_count'].' pendaftar · '.$a['selected_count'].' terpilih';
        }
        $summary['Kelulusan'] = $a['passed_count'].' lulus · '.$a['failed_count'].' tidak lulus · '.($a['graduation_finalized'] ? 'sudah final' : 'belum final');
        if ($canViewParticipants) {
            $summary['Kelas & Presensi'] = $a['sessions_count'].' sesi · '.$attendanceValid.'/'.$a['attendance_total'].' presensi tervalidasi';
        }
        $summary['Laporan Akhir'] = $finalReport;
        if ($canViewFinance) {
            $summary['Klaim & Nominatif'] = $a['verified_claims'].' terverifikasi · '.$a['draft_claims'].' draf · nominatif '.$nominative;
            $summary['Pengesahan SPJ'] = $a['spj_approved_at'] ? 'Disahkan '.$a['spj_approved_at'] : 'Belum disahkan';
        }
        $summaryHtml = '';
        foreach ($summary as $label => $value) {
            $summaryHtml .= '<tr><td>'.e($label).'</td><td>'.e((string) $value).'</td></tr>';
        }

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            .'<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233C}h1{font-size:15px;text-align:center;margin:0 0 2px}.sub{text-align:center;color:#4A5874;margin-bottom:12px}h2{font-size:11px;margin:14px 0 4px}table{width:100%;border-collapse:collapse;margin-top:4px}th,td{border:1px solid #CBD5E1;padding:4px 6px;text-align:left;vertical-align:top}th{background:#EFF6FF}.info td{border:0;padding:2px 6px 2px 0}.info td:first-child{width:150px;color:#4A5874}</style>'
            .'</head><body>'
            .'<h1>RIWAYAT KEGIATAN PANITIA</h1>'
            .'<div class="sub">Dicetak '.now()->format('d-m-Y H:i').' oleh '.e($user->name).'</div>'
            .'<table class="info">'
            .'<tr><td>Judul Kegiatan</td><td><strong>'.e($a['title']).'</strong></td></tr>'
            .'<tr><td>Kode</td><td>'.e($a['code'] ?? '-').'</td></tr>'
            .'<tr><td>Peran</td><td>'.e($a['position_label']).'</td></tr>'
            .'<tr><td>Status Kegiatan</td><td>'.e($a['status_label']).'</td></tr>'
            .'<tr><td>Pelaksanaan</td><td>'.e(($a['starts_at'] ?? '-').' s.d. '.($a['ends_at'] ?? '-')).'</td></tr>'
            .'<tr><td>Lokasi / Moda</td><td>'.e(($a['location'] ?: '-').' / '.($a['mode'] ?: '-')).'</td></tr>'
            .'<tr><td>Tahun Anggaran</td><td>'.e((string) ($a['fiscal_year'] ?? '-')).'</td></tr>'
            .'<tr><td>Surat Tugas</td><td>'.e(($a['nomor_st'] ?? '-').($a['tgl_st'] ? ' · '.$a['tgl_st'] : '')).'</td></tr>'
            .'</table>'
            .'<h2>Ringkasan Pelaksanaan</h2>'
            .'<table class="info">'.$summaryHtml.'</table>'
            .'</body></html>';

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'panitia.riwayat_pdf_exported',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['activity_id' => $a['id'], 'position' => $a['position']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="riwayat-kegiatan-'.$a['id'].'.pdf"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $assignment
     * @return array<string, mixed>
     */
    private function scopeRiwayatForPosition(array $assignment): array
    {
        if (! in_array($assignment['position'], ['pj', 'ketua', 'anggota'], true)) {
            $assignment['applicants_count'] = 0;
            $assignment['pending_applications'] = 0;
            $assignment['selected_count'] = 0;
            $assignment['sessions_count'] = 0;
            $assignment['attendance_total'] = 0;
            $assignment['pending_attendance'] = 0;
        }
        if (! in_array($assignment['position'], ['pj', 'ketua', 'keuangan'], true)) {
            $assignment['draft_claims'] = 0;
            $assignment['verified_claims'] = 0;
            $assignment['nominative_status'] = null;
            $assignment['spj_approved_at'] = null;
        }

        return $assignment;
    }

    /**
     * @param  array<int, array<string, mixed>>  $assignments
     * @return array<string, int>
     */
    private function positionCounts(array $assignments): array
    {
        $counts = ['all' => count($assignments)];
        foreach (PanitiaPosition::POSITIONS as $position) {
            $counts[$position] = count(array_filter($assignments, fn ($a) => $a['position'] === $position));
        }

        return $counts;
    }

    /**
     * Penugasan panitia pengguna lintas posisi beserta ringkasan progres per kegiatan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function panitiaAssignments(User $user): array
    {
        $rows = DB::table('activity_committees')
            ->join('activities', 'activities.id', '=', 'activity_committees.activity_id')
            ->where('activity_committees.user_id', $user->id)
            ->orderByDesc('activities.starts_at')
            ->get([
                'activity_committees.position',
                'activity_committees.nomor_st',
                'activity_committees.tgl_st',
                'activity_committees.file_st_url',
                'activities.id',
                'activities.code',
                'activities.title',
                'activities.type',
                'activities.mode',
                'activities.location',
                'activities.status',
                'activities.starts_at',
                'activities.ends_at',
                'activities.quota',
                'activities.fiscal_year',
                'activities.graduation_finalized_at',
                'activities.final_report_status',
                'activities.final_report_path',
                'activities.final_report_submitted_at',
                'activities.final_report_internal_approved_at',
                'activities.final_report_approved_at',
                'activities.final_report_note',
                'activities.final_report_internal_note',
                'activities.spj_approved_at',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $applicants = DB::table('applications')
            ->whereIn('activity_id', $ids)
            ->select(
                'activity_id',
                DB::raw('count(*) as total'),
                DB::raw("sum(case when status in ('submitted','under_review','needs_revision') then 1 else 0 end) as pending"),
                DB::raw("sum(case when status = 'valid' then 1 else 0 end) as verified"),
                DB::raw("sum(case when status in ('selected','confirmed','active_participant','passed') then 1 else 0 end) as selected"),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');

        $graduations = DB::table('graduation_results')
            ->whereIn('activity_id', $ids)
            ->select(
                'activity_id',
                DB::raw("sum(case when result = 'passed' then 1 else 0 end) as passed"),
                DB::raw("sum(case when result = 'failed' then 1 else 0 end) as failed"),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');

        $sessions = DB::table('class_sessions')
            ->whereIn('activity_id', $ids)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');

        $attendance = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->whereIn('class_sessions.activity_id', $ids)
            ->select(
                'class_sessions.activity_id',
                DB::raw('count(*) as total'),
                DB::raw("sum(case when attendance_records.validation_status is null or attendance_records.validation_status = 'pending' then 1 else 0 end) as pending"),
            )
            ->groupBy('class_sessions.activity_id')
            ->get()
            ->keyBy('activity_id');

        $claims = DB::table('financial_claims')
            ->whereIn('activity_id', $ids)
            ->select(
                'activity_id',
                DB::raw("sum(case when status = 'draft' then 1 else 0 end) as draft"),
                DB::raw("sum(case when status = 'verified' then 1 else 0 end) as verified"),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');

        $nominativeStatus = DB::table('nominative_lists')
            ->whereIn('activity_id', $ids)
            ->pluck('status', 'activity_id');

        $pendingPlans = DB::table('activity_documents')
            ->whereIn('id', DB::table('activity_documents')
                ->selectRaw('MAX(id)')
                ->whereIn('activity_id', $ids)
                ->where('category', 'kak')
                ->groupBy('activity_id'))
            ->where(fn ($query) => $query->whereNull('review_status')->orWhere('review_status', 'pending'))
            ->pluck('id', 'activity_id');

        $statusLabels = [
            'draft' => 'Draf',
            'pending_approval' => 'Menunggu Persetujuan',
            'approved' => 'Disetujui',
            'open' => 'Akan Datang',
            'ongoing' => 'Sedang Berjalan',
            'completed' => 'Selesai',
            'archived' => 'Diarsipkan',
        ];

        return $rows->map(function ($row) use ($applicants, $graduations, $sessions, $attendance, $claims, $nominativeStatus, $pendingPlans, $statusLabels) {
            $id = (int) $row->id;
            $position = strtolower((string) $row->position);
            $app = $applicants[$id] ?? null;
            $grad = $graduations[$id] ?? null;
            $att = $attendance[$id] ?? null;
            $claim = $claims[$id] ?? null;

            $applicantsCount = (int) ($app->total ?? 0);
            $pendingApplications = (int) ($app->pending ?? 0);
            $selectedCount = (int) ($app->selected ?? 0);
            $passedCount = (int) ($grad->passed ?? 0);
            $failedCount = (int) ($grad->failed ?? 0);
            $sessionsCount = (int) ($sessions[$id] ?? 0);
            $attendanceTotal = (int) ($att->total ?? 0);
            $pendingAttendance = (int) ($att->pending ?? 0);
            $draftClaims = (int) ($claim->draft ?? 0);
            $verifiedClaims = (int) ($claim->verified ?? 0);
            $graduationFinalized = $row->graduation_finalized_at !== null;
            $finalReportStatus = (string) ($row->final_report_status ?? '');

            $verifiedApplications = (int) ($app->verified ?? 0);
            $workspace = "/panitia/kegiatan/{$id}";

            $actions = [];
            if ($position === 'ketua') {
                if ($verifiedApplications > 0) {
                    $actions[] = ['label' => 'Tetapkan peserta lolos verifikasi', 'count' => $verifiedApplications, 'href' => "{$workspace}?menu=peserta&status=valid"];
                }
                if ($selectedCount > 0 && ! $graduationFinalized) {
                    $actions[] = ['label' => 'Kunci nilai akhir & ajukan kelulusan', 'count' => $selectedCount, 'href' => "{$workspace}?menu=pengesahan"];
                }
            }
            if ($position === 'anggota') {
                if ($pendingAttendance > 0) {
                    $actions[] = ['label' => 'Validasi presensi tertunda', 'count' => $pendingAttendance, 'href' => "{$workspace}?menu=operasional-kelas&bagian=presensi"];
                }
                if ($pendingApplications > 0) {
                    $actions[] = ['label' => 'Verifikasi registrasi peserta', 'count' => $pendingApplications, 'href' => "{$workspace}?menu=peserta"];
                }
            }
            if ($position === 'keuangan') {
                if ($draftClaims > 0) {
                    $actions[] = ['label' => 'Klaim perlu diverifikasi', 'count' => $draftClaims, 'href' => "{$workspace}?menu=verifikasi-spj"];
                }
                if ($verifiedClaims > 0) {
                    $actions[] = ['label' => 'Klaim menunggu pembayaran', 'count' => $verifiedClaims, 'href' => "{$workspace}?menu=verifikasi-spj"];
                }
            }
            if ($position === 'pj') {
                if (isset($pendingPlans[$id])) {
                    $actions[] = ['label' => 'Setujui KAK kegiatan', 'count' => 1, 'href' => "{$workspace}?menu=persetujuan-awal"];
                }
                if ($selectedCount > 0 && ! $graduationFinalized) {
                    $actions[] = ['label' => 'Sahkan kelulusan & e-Sertifikat', 'count' => $selectedCount, 'href' => "{$workspace}?menu=pengesahan"];
                }
                if (in_array($finalReportStatus, ['submitted', 'revision'], true)) {
                    $actions[] = ['label' => 'Validasi laporan akhir', 'count' => 1, 'href' => "{$workspace}?menu=pengesahan&bagian=laporan-akhir"];
                }
            }

            return [
                'id' => $id,
                'title' => (string) $row->title,
                'code' => $row->code,
                'status' => (string) $row->status,
                'status_label' => $statusLabels[(string) $row->status] ?? ucfirst((string) $row->status),
                'starts_at' => $row->starts_at,
                'ends_at' => $row->ends_at,
                'location' => (string) $row->location,
                'mode' => (string) $row->mode,
                'quota' => (int) $row->quota,
                'fiscal_year' => $row->fiscal_year !== null ? (int) $row->fiscal_year : null,
                'position' => $position,
                'position_label' => PanitiaPosition::label($position),
                'nomor_st' => $row->nomor_st,
                'tgl_st' => $row->tgl_st,
                'file_st_url' => $row->file_st_url,
                'applicants_count' => $applicantsCount,
                'pending_applications' => $pendingApplications,
                'selected_count' => $selectedCount,
                'passed_count' => $passedCount,
                'failed_count' => $failedCount,
                'sessions_count' => $sessionsCount,
                'attendance_total' => $attendanceTotal,
                'pending_attendance' => $pendingAttendance,
                'graduation_finalized' => $graduationFinalized,
                'final_report_status' => $finalReportStatus,
                'final_report_available' => $row->final_report_path !== null,
                'final_report_submitted_at' => $row->final_report_submitted_at,
                'final_report_internal_approved_at' => $row->final_report_internal_approved_at,
                'final_report_approved_at' => $row->final_report_approved_at,
                'spj_approved_at' => $row->spj_approved_at,
                'final_report_note' => $row->final_report_note,
                'final_report_internal_note' => $row->final_report_internal_note,
                'nominative_status' => $nominativeStatus[$id] ?? null,
                'draft_claims' => $draftClaims,
                'verified_claims' => $verifiedClaims,
                'actions' => $actions,
            ];
        })->all();
    }

    public function panitiaPj(Request $request): Response
    {
        return $this->panitiaPosition($request, 'pj');
    }

    public function panitiaKetua(Request $request): Response
    {
        return $this->panitiaPosition($request, 'ketua');
    }

    public function panitiaKetuaActivity(Request $request, Activity $activity): Response
    {
        return $this->panitiaPosition($request, 'ketua', 'kegiatan', $activity);
    }

    public function panitiaAnggota(Request $request): Response
    {
        return $this->panitiaPosition($request, 'anggota');
    }

    public function panitiaKeuangan(Request $request): Response
    {
        return $this->panitiaPosition($request, 'keuangan');
    }

    public function panitiaSection(Request $request, string $position, string $section): Response
    {
        return $this->panitiaPosition($request, $position, $section);
    }

    private function panitiaPosition(Request $request, string $position, ?string $section = null, ?Activity $focusActivity = null): Response
    {
        $user = $request->user();
        abort_unless($user->hasRole('panitia'), 403);
        $positions = PanitiaPosition::positions($user);
        abort_unless(in_array($position, $positions, true), 403, 'Anda tidak ditugaskan pada posisi ini.');

        $activityIds = DB::table('activity_committees')
            ->where('user_id', $user->id)
            ->where('position', $position)
            ->pluck('activity_id')
            ->all();

        if ($focusActivity !== null) {
            abort_unless(in_array($focusActivity->id, $activityIds, true), 403, 'Kegiatan tidak termasuk penugasan posisi ini.');
            $activities = DB::table('activities')->where('id', $focusActivity->id)->get();
        } else {
            $activities = DB::table('activities')->whereIn('id', $activityIds)->latest('starts_at')->get();
        }

        $sessionsByActivity = DB::table('class_sessions')
            ->whereIn('activity_id', $activityIds)
            ->get(['id', 'activity_id', 'title', 'starts_at', 'total_jp'])
            ->groupBy('activity_id');
        $applicantCounts = DB::table('applications')
            ->whereIn('activity_id', $activityIds)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $selectedCounts = DB::table('applications')
            ->whereIn('activity_id', $activityIds)
            ->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $graduationAgg = DB::table('graduation_results')
            ->whereIn('activity_id', $activityIds)
            ->select(
                'activity_id',
                DB::raw("sum(case when result = 'passed' then 1 else 0 end) as passed"),
                DB::raw("sum(case when result = 'failed' then 1 else 0 end) as failed"),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');
        $nominativeStatus = DB::table('nominative_lists')
            ->whereIn('activity_id', $activityIds)
            ->pluck('status', 'activity_id');
        $letterCounts = DB::table('tte_documents')
            ->whereIn('activity_id', $activityIds)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $budgetAgg = DB::table('budget_lines')
            ->whereIn('activity_id', $activityIds)
            ->select(
                'activity_id',
                DB::raw('COALESCE(SUM(ceiling),0) as ceiling'),
                DB::raw('COALESCE(SUM(committed),0) as committed'),
                DB::raw('COALESCE(SUM(realized),0) as realized'),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');
        $claimsAgg = DB::table('financial_claims')
            ->whereIn('activity_id', $activityIds)
            ->select(
                'activity_id',
                DB::raw('count(*) as claims_count'),
                DB::raw("sum(case when status not in ('paid','returned') then 1 else 0 end) as pending_claims_count"),
                DB::raw('COALESCE(SUM(net_amount),0) as claims_total'),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');

        $committeesByActivity = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->whereIn('activity_committees.activity_id', $activityIds)
            ->orderBy('activity_committees.position')
            ->orderBy('users.name')
            ->get(['activity_committees.activity_id', 'activity_committees.position', 'users.id', 'users.name', 'users.email'])
            ->groupBy('activity_id');
        $taskCounts = DB::table('task_definitions')
            ->whereIn('activity_id', $activityIds)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $documentReviewCounts = DB::table('activity_documents')
            ->whereIn('activity_id', $activityIds)
            ->where(fn ($q) => $q->whereNull('review_status')->orWhere('review_status', '!=', 'approved'))
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $unsignedMinuteCounts = DB::table('activity_minutes')
            ->whereIn('activity_id', $activityIds)
            ->whereNull('signed_at')
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');

        $activities = $activities->map(function ($activity) use ($position, $sessionsByActivity, $applicantCounts, $selectedCounts, $graduationAgg, $nominativeStatus, $letterCounts, $budgetAgg, $claimsAgg, $committeesByActivity, $taskCounts, $documentReviewCounts, $unsignedMinuteCounts) {
            $activity->position = $position;
            $activity->stage = $this->activityStage((string) $activity->status, $activity->starts_at, $activity->ends_at);
            $activity->sessions = $sessionsByActivity->get($activity->id, collect())->values();
            $activity->applicants_count = (int) ($applicantCounts[$activity->id] ?? 0);
            $activity->selected_count = (int) ($selectedCounts[$activity->id] ?? 0);
            $activity->passed_count = (int) ($graduationAgg[$activity->id]->passed ?? 0);
            $activity->failed_count = (int) ($graduationAgg[$activity->id]->failed ?? 0);
            $activity->nominative_status = $nominativeStatus[$activity->id] ?? null;
            $activity->letters_count = (int) ($letterCounts[$activity->id] ?? 0);

            $b = $budgetAgg[$activity->id] ?? null;
            $c = $claimsAgg[$activity->id] ?? null;
            $activity->budget_ceiling = (float) ($b->ceiling ?? 0);
            $activity->budget_committed = (float) ($b->committed ?? 0);
            $activity->budget_realized = (float) ($b->realized ?? 0);
            $activity->budget_remaining = $activity->budget_ceiling - $activity->budget_committed - $activity->budget_realized;
            $activity->absorption_pct = $activity->budget_ceiling > 0
                ? round(($activity->budget_committed + $activity->budget_realized) / $activity->budget_ceiling * 100, 2)
                : 0;
            $activity->claims_count = (int) ($c->claims_count ?? 0);
            $activity->pending_claims_count = (int) ($c->pending_claims_count ?? 0);
            $activity->claims_total = (float) ($c->claims_total ?? 0);
            $activity->tasks_count = (int) ($taskCounts[$activity->id] ?? 0);
            $activity->pending_document_reviews = (int) ($documentReviewCounts[$activity->id] ?? 0);
            $activity->unsigned_minutes = (int) ($unsignedMinuteCounts[$activity->id] ?? 0);
            $activity->committees = $committeesByActivity->get($activity->id, collect())
                ->map(function ($row) {
                    $positionKey = strtolower((string) $row->position);

                    return [
                        'position' => $positionKey,
                        'position_label' => PanitiaPosition::label($positionKey),
                        'name' => (string) $row->name,
                        'email' => (string) $row->email,
                    ];
                })
                ->values()
                ->all();

            return $activity;
        });

        $transportClaims = [];
        if ($position === 'keuangan' && $activityIds !== []) {
            $transportClaims = DB::table('financial_claims')
                ->join('activities', 'activities.id', '=', 'financial_claims.activity_id')
                ->leftJoin('users', 'users.id', '=', 'financial_claims.user_id')
                ->whereIn('financial_claims.activity_id', $activityIds)
                ->whereNotNull('financial_claims.routes')
                ->get([
                    'financial_claims.id as claim_id',
                    'financial_claims.activity_id',
                    'activities.title as activity_title',
                    'users.name as claimant_name',
                    'financial_claims.routes',
                    'financial_claims.status',
                ])
                ->flatMap(function ($claim) {
                    $routes = is_array($claim->routes) ? $claim->routes : json_decode($claim->routes, true);

                    if (! is_array($routes)) {
                        return [];
                    }

                    return collect($routes)
                        ->filter(fn ($route) => is_array($route) && filled($route['from'] ?? null) && filled($route['to'] ?? null))
                        ->map(fn ($route) => [
                            'claim_id' => (int) $claim->claim_id,
                            'activity_id' => (int) $claim->activity_id,
                            'activity_title' => $claim->activity_title,
                            'claimant_name' => $claim->claimant_name,
                            'from' => $route['from'],
                            'to' => $route['to'],
                            'amount' => (float) ($route['amount'] ?? 0),
                            'status' => $claim->status,
                        ]);
                })
                ->values()
                ->all();
        }

        $firstId = $activities->first()->id ?? null;
        $pendingApplications = DB::table('applications')
            ->whereIn('activity_id', $activityIds)
            ->whereIn('status', ['submitted', 'under_review', 'needs_revision'])
            ->count();
        $pendingAttendance = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->whereIn('class_sessions.activity_id', $activityIds)
            ->where(fn ($q) => $q->whereNull('attendance_records.validation_status')->orWhere('attendance_records.validation_status', 'pending'))
            ->count();
        $pendingProposals = DB::table('selection_proposals')
            ->whereIn('activity_id', $activityIds)
            ->whereIn('status', ['pending_approval', 'pending_finance_check', 'returned'])
            ->count();
        $unfinalizedGraduations = $activities->filter(fn ($a) => $a->graduation_finalized_at === null)->count();
        $pendingFinalReports = $activities->filter(fn ($a) => in_array($a->final_report_status, ['submitted', 'revision'], true))->count();
        $draftClaims = DB::table('financial_claims')
            ->whereIn('activity_id', $activityIds)
            ->where('status', 'draft')
            ->count();
        $verifiedClaims = DB::table('financial_claims')
            ->whereIn('activity_id', $activityIds)
            ->where('status', 'verified')
            ->count();
        $pendingCommitments = DB::table('selection_proposals')
            ->whereIn('activity_id', $activityIds)
            ->where('status', 'pending_finance_check')
            ->count();

        $pendingDocumentReviews = (int) $activities->sum('pending_document_reviews');
        $unsignedMinutes = (int) $activities->sum('unsigned_minutes');
        $documentReviewActivityId = $activities->first(fn ($a) => $a->pending_document_reviews > 0)?->id;
        $unsignedMinuteActivityId = $activities->first(fn ($a) => $a->unsigned_minutes > 0)?->id;

        $actions = [];
        if ($position === 'keuangan') {
            if ($draftClaims > 0 && $firstId) {
                $actions[] = ['key' => 'claims', 'label' => 'Klaim perlu diverifikasi', 'count' => $draftClaims, 'href' => '/kegiatan/'.$firstId.'/keuangan#klaim'];
            }
            if ($verifiedClaims > 0 && $firstId) {
                $actions[] = ['key' => 'claims-paid', 'label' => 'Klaim menunggu pembayaran', 'count' => $verifiedClaims, 'href' => '/kegiatan/'.$firstId.'/keuangan#klaim'];
            }
            if ($pendingCommitments > 0) {
                $actions[] = ['key' => 'commitments', 'label' => 'Usulan menunggu cek komitmen', 'count' => $pendingCommitments, 'href' => '/nominatif'];
            }
        } else {
            if ($position === 'pj' && $unfinalizedGraduations > 0 && $firstId) {
                $actions[] = ['key' => 'graduation', 'label' => 'Kelulusan belum difinalkan', 'count' => $unfinalizedGraduations, 'href' => '/kegiatan/'.$firstId.'/kelulusan'];
            }
            if ($position === 'pj' && $pendingFinalReports > 0 && $firstId) {
                $actions[] = ['key' => 'final-report', 'label' => 'Laporan akhir menunggu tinjauan', 'count' => $pendingFinalReports, 'href' => '/kegiatan/'.$firstId.'/kelulusan'];
            }
            if ($position === 'pj' && $documentReviewActivityId !== null) {
                $actions[] = ['key' => 'documents', 'label' => 'Dokumen kegiatan perlu ditinjau', 'count' => $pendingDocumentReviews, 'href' => '/kegiatan/'.$documentReviewActivityId.'/operasional'];
            }
            if ($position === 'pj' && $unsignedMinuteActivityId !== null) {
                $actions[] = ['key' => 'minutes', 'label' => 'Notula/berita acara belum disahkan', 'count' => $unsignedMinutes, 'href' => '/kegiatan/'.$unsignedMinuteActivityId.'/operasional'];
            }
            if (in_array($position, ['ketua', 'anggota'], true) && $pendingApplications > 0 && $firstId) {
                $actions[] = ['key' => 'applications', 'label' => 'Verifikasi pendaftar', 'count' => $pendingApplications, 'href' => '/panitia/kegiatan/'.$firstId.'/pendaftar'];
            }
            if (in_array($position, ['ketua', 'anggota'], true) && $pendingAttendance > 0 && $firstId) {
                $actions[] = ['key' => 'attendance', 'label' => 'Validasi presensi tertunda', 'count' => $pendingAttendance, 'href' => '/kegiatan/'.$firstId.'/presensi/rekap'];
            }
            if ($position === 'ketua' && $pendingProposals > 0) {
                $actions[] = ['key' => 'proposals', 'label' => 'Usulan seleksi menunggu pimpinan', 'count' => $pendingProposals, 'href' => '/panitia/'.$position.'#kegiatan'];
            }
        }

        $stats = match ($position) {
            'keuangan' => [
                'total_ceiling' => (float) $activities->sum('budget_ceiling'),
                'total_committed' => (float) $activities->sum('budget_committed'),
                'total_realized' => (float) $activities->sum('budget_realized'),
                'pending_claims' => (int) $activities->sum('pending_claims_count'),
                'pending_commitments' => $pendingCommitments,
                'unverified_recipients' => DB::table('financial_profiles')->where('verification_status', 'unverified')->count(),
            ],
            'pj' => [
                'assigned_activities' => $activities->count(),
                'total_applicants' => $activities->sum('applicants_count'),
                'passed' => $activities->sum('passed_count'),
                'unfinalized_graduations' => $unfinalizedGraduations,
                'pending_document_reviews' => $pendingDocumentReviews,
                'unsigned_minutes' => $unsignedMinutes,
            ],
            'ketua' => [
                'assigned_activities' => $activities->count(),
                'total_applicants' => $activities->sum('applicants_count'),
                'active_sessions' => $activities->sum(fn ($a) => count($a->sessions)),
                'tasks' => (int) $activities->sum('tasks_count'),
            ],
            default => [
                'assigned_activities' => $activities->count(),
                'total_applicants' => $activities->sum('applicants_count'),
                'active_sessions' => $activities->sum(fn ($a) => count($a->sessions)),
                'pending_applications' => $pendingApplications,
                'pending_attendance' => $pendingAttendance,
                'tasks' => (int) $activities->sum('tasks_count'),
            ],
        };

        $queue = [];
        if ($position === 'keuangan') {
            if ($draftClaims > 0) {
                $queue[] = ['key' => 'claims-draft', 'label' => 'Klaim perlu diverifikasi', 'count' => $draftClaims, 'href' => $firstId ? '/kegiatan/'.$firstId.'/keuangan#klaim' : '/panitia/keuangan'];
            }
            if ($verifiedClaims > 0) {
                $queue[] = ['key' => 'claims-verified', 'label' => 'Klaim menunggu pembayaran', 'count' => $verifiedClaims, 'href' => $firstId ? '/kegiatan/'.$firstId.'/keuangan#klaim' : '/panitia/keuangan'];
            }
            $queue[] = ['key' => 'nominative', 'label' => 'Daftar nominatif', 'count' => 0, 'href' => '/nominatif'];
        }

        $pages = [
            'pj' => 'Panitia/Pj',
            'ketua' => 'Panitia/Ketua',
            'anggota' => 'Panitia/Anggota',
            'keuangan' => 'Panitia/Keuangan',
        ];

        $menuGroups = $position === 'keuangan' ? [
            [
                'title' => 'Anggaran & Tarif',
                'items' => [
                    ['label' => 'Validasi RAB Kegiatan', 'description' => 'Periksa pagu dan usulan anggaran kegiatan.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan" : null],
                    ['label' => 'Master Tarif / SBM', 'description' => 'Uang harian, transport, dan honor.', 'href' => null],
                ],
            ],
            [
                'title' => 'Verifikasi SPJ',
                'items' => [
                    ['label' => 'SPJ Peserta', 'description' => 'Periksa bukti klaim dan dokumen peserta.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan#klaim" : null],
                    ['label' => 'SPJ Narasumber & Panitia', 'description' => 'Periksa SK, NPWP, dan presensi.', 'href' => null],
                ],
            ],
            [
                'title' => 'Pembayaran',
                'items' => [
                    ['label' => 'Hitung & Cetak Nominatif', 'description' => 'Generate nominatif, kuitansi, dan PPh 21.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan/nominatif" : '/nominatif'],
                    ['label' => 'Status Pencairan', 'description' => 'Perbarui status transfer dan bukti SP2D.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan/nominatif" : '/nominatif'],
                ],
            ],
            [
                'title' => 'Laporan & Arsip',
                'items' => [
                    ['label' => 'Ekspor Data SAKTI', 'description' => 'Unduh data nominatif dalam CSV.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan/nominatif/export-sakti" : null],
                    ['label' => 'Arsip SPJ Digital', 'description' => 'Unduh bundle SPJ kegiatan dalam ZIP.', 'href' => $firstId ? "/kegiatan/{$firstId}/keuangan/spj/bundel" : null],
                ],
            ],
        ] : [];

        if ($section !== null) {
            $resolved = self::PANITIA_SECTIONS[$position][$section] ?? null;
            abort_if($resolved === null, 404);
            $component = $resolved['component'];
            $sectionTitle = $resolved['title'];
        } else {
            $component = $pages[$position];
            $sectionTitle = null;
        }

        if ($focusActivity !== null) {
            $component = 'Panitia/Ketua/KegiatanDetail';
        }

        $positionsPayload = array_map(fn ($p) => [
            'key' => $p,
            'label' => PanitiaPosition::label($p),
            'href' => PanitiaPosition::path($p),
        ], $positions);

        $selectedActivityId = null;
        if ($section !== null && $activities->isNotEmpty()) {
            $requested = $request->query('kegiatan');
            if (is_string($requested) && $requested !== '') {
                $selected = ctype_digit($requested)
                    ? $activities->first(fn ($a) => (int) $a->id === (int) $requested)
                    : null;
                abort_if($selected === null, 403, 'Kegiatan tidak termasuk penugasan posisi ini.');
                $selectedActivityId = (int) $selected->id;
            } else {
                $selectedActivityId = (int) $activities->first()->id;
            }
        }

        if ($section !== null) {
            $request->attributes->set('panitiaContext', [
                'position' => $position,
                'positionLabel' => PanitiaPosition::label($position),
                'section' => $section,
                'sectionTitle' => $sectionTitle ?? '',
                'positions' => $positionsPayload,
                'activities' => $activities->map(fn ($a) => [
                    'id' => (int) $a->id,
                    'title' => (string) $a->title,
                    'starts_at' => $a->starts_at,
                ])->values()->all(),
                'selectedActivityId' => $selectedActivityId,
            ]);
        }

        if ($section !== null && $selectedActivityId !== null) {
            $content = self::PANITIA_CONTENT[$position][$section] ?? null;
            if ($content !== null) {
                $activityModel = Activity::query()->findOrFail($selectedActivityId);

                return $this->panitiaContent($request, $content, $activityModel);
            }
        }

        $displayActivities = $section !== null && $selectedActivityId !== null
            ? $activities->filter(fn ($a) => (int) $a->id === $selectedActivityId)->values()
            : $activities;

        $pjDocuments = [];
        if ($position === 'pj' && $section === 'arsip') {
            $pjDocuments = DB::table('activity_documents')
                ->whereIn('activity_id', $activityIds)
                ->orderByDesc('id')
                ->get(['id', 'activity_id', 'category', 'title', 'original_name', 'review_status'])
                ->all();
        }

        $evaluation = [];
        if ($position === 'pj' && $section === 'evaluasi') {
            $evaluation = DB::table('assessments')
                ->leftJoin('survey_completions', 'survey_completions.assessment_id', '=', 'assessments.id')
                ->whereIn('assessments.activity_id', $activityIds)
                ->where('assessments.type', 'survey')
                ->groupBy('assessments.activity_id', 'assessments.id', 'assessments.title')
                ->get([
                    'assessments.activity_id', 'assessments.id', 'assessments.title',
                    DB::raw('count(survey_completions.id) as responses_count'),
                ])
                ->all();
        }

        return Inertia::render($component, [
            'position' => $position,
            'positionLabel' => PanitiaPosition::label($position),
            'section' => $section,
            'sectionTitle' => $sectionTitle,
            'positions' => $positionsPayload,
            'stats' => $stats,
            'actions' => $actions,
            'queue' => $queue,
            'transportClaims' => $transportClaims,
            'menuGroups' => $menuGroups,
            'isReadOnly' => false,
            'activities' => $displayActivities,
            'documents' => $pjDocuments,
            'evaluations' => $evaluation,
            'charts' => $position === 'ketua' ? [
                'applicantsByActivity' => [
                    'labels' => $displayActivities->map(fn ($a) => mb_strimwidth((string) $a->title, 0, 22, '…'))->values()->all(),
                    'values' => $displayActivities->map(fn ($a) => (int) $a->applicants_count)->values()->all(),
                ],
            ] : null,
        ]);
    }

    private function activityStage(string $status, ?string $startsAt, ?string $endsAt): string
    {
        $today = now()->toDateString();
        $start = $startsAt ? substr($startsAt, 0, 10) : null;
        $end = $endsAt ? substr($endsAt, 0, 10) : null;

        if (in_array($status, ['completed', 'archived'], true) || ($status !== 'draft' && $end && $end < $today)) {
            return 'done';
        }

        if ($status === 'ongoing' || ($status !== 'draft' && $start && $end && $start <= $today && $end >= $today)) {
            return 'ongoing';
        }

        return 'upcoming';
    }

    private function panitiaContent(Request $request, string $content, Activity $activity): Response
    {
        return match ($content) {
            'participants' => app(ParticipantController::class)->index($request, $activity),
            'finance' => app(FinanceController::class)->index($activity->id, app(FinanceFoundationService::class)),
            'tasks' => app(TaskDefinitionController::class)->index($activity),
            'operations' => app(ActivitySupportController::class)->index($request, $activity),
            default => abort(404),
        };
    }

    public function pimpinan(Request $request): Response
    {
        $user = $request->user();
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($user), 403);

        $data = $this->pimpinanReportData($request);

        return Inertia::render('Pimpinan/Dashboard', [
            'stats' => $data['stats'],
            'macro' => $this->pimpinanMacro((int) now()->year),
            'pendingActivities' => $data['pendingActivities'],
            'pendingSelections' => $data['pendingSelections'],
            'pendingEndorsements' => $this->pendingEndorsements(),
            'pendingTte' => $this->pimpinanPendingTte(),
            'pendingDocumentReviews' => $this->pimpinanPendingDocumentReviews(),
            'regionBreakdown' => $data['regionBreakdown'],
            'levelBreakdown' => $data['levelBreakdown'],
            'rtlStats' => $data['rtlStats'],
        ]);
    }

    public function pimpinanPersetujuan(Request $request): Response
    {
        $user = $request->user();
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($user), 403);

        $data = $this->pimpinanReportData($request);

        return Inertia::render('Pimpinan/Persetujuan', [
            'stats' => $data['stats'],
            'pendingActivities' => $data['pendingActivities'],
            'pendingSelections' => $data['pendingSelections'],
            'pendingEndorsements' => $this->pendingEndorsements(),
            'pendingTte' => $this->pimpinanPendingTte(),
            'tteDocuments' => $this->pimpinanPendingTteDocuments(),
            'tteModes' => app()->environment(['local', 'testing']) ? ['fake', 'bsre'] : ['bsre'],
            'pendingDocumentReviews' => $this->pimpinanPendingDocumentReviews(),
        ]);
    }

    public function pimpinanMonitoring(Request $request): Response
    {
        $user = $request->user();
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($user), 403);

        $filters = [
            'work_team' => trim((string) $request->query('work_team', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $statusLabels = [
            'approved' => 'Disetujui',
            'open' => 'Akan Datang',
            'ongoing' => 'Sedang Berjalan',
            'completed' => 'Selesai',
            'archived' => 'Diarsipkan',
        ];

        $rows = DB::table('activities')
            ->whereNotIn('status', ['draft', 'pending_approval'])
            ->when($filters['work_team'] !== '', fn ($q) => $q->where('work_team', $filters['work_team']))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get();

        $ids = $rows->pluck('id')->all();

        $ketua = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->whereIn('activity_id', $ids)
            ->where('position', 'ketua')
            ->select('activity_id', 'users.name')
            ->orderBy('users.name')
            ->get()
            ->groupBy('activity_id')
            ->map(fn ($group) => $group->pluck('name')->unique()->implode(', '));

        $applicants = DB::table('applications')
            ->whereIn('activity_id', $ids)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $selected = DB::table('applications')
            ->whereIn('activity_id', $ids)
            ->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');

        $attendance = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->whereIn('class_sessions.activity_id', $ids)
            ->select(
                'class_sessions.activity_id',
                DB::raw('count(*) as total'),
                DB::raw("sum(case when attendance_records.validation_status = 'validated' then 1 else 0 end) as validated"),
            )
            ->groupBy('class_sessions.activity_id')
            ->get()
            ->keyBy('activity_id');

        $pendingTte = DB::table('tte_documents')
            ->whereIn('activity_id', $ids)
            ->where('tte_status', 'pending_tte')
            ->select('activity_id', 'doc_type', DB::raw('count(*) as total'))
            ->groupBy('activity_id', 'doc_type')
            ->get()
            ->groupBy('activity_id');

        $activities = $rows->map(function ($a) use ($ketua, $applicants, $selected, $attendance, $pendingTte, $statusLabels) {
            $att = $attendance[$a->id] ?? null;
            $attendancePct = $att && (int) $att->total > 0 ? round(((int) $att->validated / (int) $att->total) * 100, 1) : null;

            $tteRows = $pendingTte->get($a->id, collect());
            $tteTotal = (int) $tteRows->sum('total');
            $tteSk = (int) $tteRows->where('doc_type', 'sk_panitia')->sum('total');
            $tteCertificate = (int) $tteRows->where('doc_type', 'sertifikat')->sum('total');

            $progressLabel = match (true) {
                $a->final_report_status === 'internally_approved' && ! $a->final_report_approved_at => 'Menunggu Validasi Laporan Akhir',
                $a->final_report_approved_at && ! $a->spj_approved_at => 'Menunggu Pengesahan SPJ',
                $tteCertificate > 0 => "Menunggu Pengesahan Sertifikat ({$tteCertificate})",
                $tteTotal > 0 && $tteSk > 0 => "Menunggu TTE SK ({$tteSk})",
                $tteTotal > 0 => "Menunggu TTE Surat ({$tteTotal})",
                in_array($a->status, ['open', 'ongoing'], true) => $attendancePct !== null ? "Berjalan · Kehadiran {$attendancePct}%" : 'Sedang Berjalan',
                in_array($a->status, ['completed', 'archived'], true) => 'Selesai',
                default => $statusLabels[$a->status] ?? ucfirst((string) $a->status),
            };

            return [
                'id' => (int) $a->id,
                'code' => $a->code,
                'title' => $a->title,
                'status' => $a->status,
                'status_label' => $statusLabels[$a->status] ?? ucfirst((string) $a->status),
                'work_team' => $a->work_team ?: '-',
                'ketua' => $ketua->get($a->id, '-') ?: '-',
                'starts_at' => $a->starts_at,
                'ends_at' => $a->ends_at,
                'quota' => (int) $a->quota,
                'applicants' => (int) ($applicants[$a->id] ?? 0),
                'selected' => (int) ($selected[$a->id] ?? 0),
                'attendance_pct' => $attendancePct,
                'progress_label' => $progressLabel,
            ];
        })->values();

        return Inertia::render('Pimpinan/Monitoring', [
            'filters' => $filters,
            'filterOptions' => [
                'work_teams' => DB::table('activities')
                    ->whereNotNull('work_team')
                    ->where('work_team', '!=', '')
                    ->distinct()
                    ->orderBy('work_team')
                    ->pluck('work_team')
                    ->values(),
                'statuses' => $statusLabels,
            ],
            'activities' => $activities,
        ]);
    }

    public function pimpinanMonitoringDetail(Request $request, Activity $activity, string $section): JsonResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);

        return response()->json(match ($section) {
            'progres' => $this->monitoringProgres($activity),
            'sertifikat' => $this->monitoringTte($activity, true),
            'tata-naskah' => $this->monitoringTte($activity, false),
            'laporan-akhir' => $this->monitoringFinalReport($activity),
            'spj' => $this->monitoringSpj($activity),
            'beban-staf' => $this->monitoringWorkload($activity),
            default => abort(404),
        });
    }

    /** @return array<string, mixed> */
    private function monitoringProgres(Activity $activity): array
    {
        $ketua = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_id', $activity->id)
            ->where('position', 'ketua')
            ->orderBy('users.name')
            ->pluck('users.name')
            ->unique()
            ->implode(', ');

        $applicants = DB::table('applications')->where('activity_id', $activity->id)->count();
        $selected = DB::table('applications')
            ->where('activity_id', $activity->id)
            ->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->count();

        $attendance = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->where('class_sessions.activity_id', $activity->id)
            ->select(
                DB::raw('count(*) as total'),
                DB::raw("sum(case when attendance_records.validation_status = 'validated' then 1 else 0 end) as validated"),
            )
            ->first();
        $attendanceTotal = (int) ($attendance->total ?? 0);
        $attendanceValidated = (int) ($attendance->validated ?? 0);

        $sessionsTotal = DB::table('class_sessions')->where('activity_id', $activity->id)->count();
        $sessionsDone = DB::table('class_sessions')
            ->where('activity_id', $activity->id)
            ->where('ends_at', '<', now())
            ->count();

        $documentsPending = DB::table('activity_documents')
            ->where('activity_id', $activity->id)
            ->where(fn ($q) => $q->whereNull('review_status')->orWhere('review_status', '!=', 'approved'))
            ->count();

        $tte = DB::table('tte_documents')
            ->where('activity_id', $activity->id)
            ->where('tte_status', 'pending_tte')
            ->select('doc_type', DB::raw('count(*) as total'))
            ->groupBy('doc_type')
            ->get();

        $statusLabels = [
            'approved' => 'Disetujui',
            'open' => 'Akan Datang',
            'ongoing' => 'Sedang Berjalan',
            'completed' => 'Selesai',
            'archived' => 'Diarsipkan',
        ];

        return [
            'code' => $activity->code,
            'status_label' => $statusLabels[$activity->status] ?? ucfirst((string) $activity->status),
            'starts_at' => $activity->starts_at,
            'ends_at' => $activity->ends_at,
            'work_team' => $activity->work_team ?: '-',
            'ketua' => $ketua ?: '-',
            'quota' => (int) $activity->quota,
            'applicants' => $applicants,
            'selected' => $selected,
            'attendance' => [
                'total' => $attendanceTotal,
                'validated' => $attendanceValidated,
                'pct' => $attendanceTotal > 0 ? round(($attendanceValidated / $attendanceTotal) * 100, 1) : null,
            ],
            'sessions' => ['total' => $sessionsTotal, 'done' => $sessionsDone],
            'documents_pending' => $documentsPending,
            'tte_pending' => [
                'total' => (int) $tte->sum('total'),
                'certificate' => (int) $tte->where('doc_type', 'sertifikat')->sum('total'),
            ],
            'final_report_status' => $activity->final_report_status,
            'final_report_status_label' => $this->finalReportStatusLabel($activity->final_report_status),
            'spj_approved_at' => $activity->spj_approved_at,
        ];
    }

    /** @return array<string, mixed> */
    private function monitoringTte(Activity $activity, bool $certificateOnly): array
    {
        $labels = [
            'sertifikat' => 'Sertifikat',
            'surat_pemanggilan' => 'Surat Pemanggilan',
            'surat_tugas' => 'Surat Tugas',
            'surat_undangan' => 'Surat Undangan',
            'sk_panitia' => 'SK Panitia',
            'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber',
        ];

        $documents = DB::table('tte_documents')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.activity_id', $activity->id)
            ->where('tte_documents.tte_status', 'pending_tte')
            ->when($certificateOnly, fn ($q) => $q->where('doc_type', 'sertifikat'))
            ->when(! $certificateOnly, fn ($q) => $q->where('doc_type', '!=', 'sertifikat'))
            ->orderByDesc('tte_documents.id')
            ->get([
                'tte_documents.id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.render_status',
                'users.name as recipient_name',
            ])
            ->map(fn ($d) => [
                'id' => (int) $d->id,
                'doc_type' => (string) $d->doc_type,
                'doc_type_label' => $labels[$d->doc_type] ?? ucfirst(str_replace('_', ' ', (string) $d->doc_type)),
                'document_number' => (string) $d->document_number,
                'recipient_name' => $d->recipient_name,
                'render_status' => $d->render_status,
            ])
            ->values();

        return [
            'documents' => $documents,
            'type_labels' => $labels,
            'modes' => app()->environment(['local', 'testing']) ? ['fake', 'bsre'] : ['bsre'],
        ];
    }

    /** @return array<string, mixed> */
    private function monitoringFinalReport(Activity $activity): array
    {
        return [
            'status' => $activity->final_report_status,
            'status_label' => $this->finalReportStatusLabel($activity->final_report_status),
            'submitted_at' => $activity->final_report_submitted_at,
            'internal_approved_at' => $activity->final_report_internal_approved_at,
            'internal_note' => $activity->final_report_internal_note,
            'approved_at' => $activity->final_report_approved_at,
            'note' => $activity->final_report_note,
            'has_file' => filled($activity->final_report_path),
            'can_approve' => $activity->final_report_status === 'internally_approved'
                && $activity->final_report_approved_at === null,
        ];
    }

    /** @return array<string, mixed> */
    private function monitoringSpj(Activity $activity): array
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        $items = $list
            ? DB::table('nominative_items')
                ->where('list_id', $list->id)
                ->selectRaw('count(*) as total')
                ->selectRaw("sum(case when status = 'paid' then 1 else 0 end) as paid")
                ->first()
            : null;

        $documents = DB::table('activity_documents')
            ->where('activity_id', $activity->id)
            ->where('category', 'spj')
            ->orderByDesc('id')
            ->get(['id', 'title', 'review_status', 'review_note', 'created_at'])
            ->map(fn ($d) => [
                'id' => (int) $d->id,
                'title' => (string) $d->title,
                'review_status' => $d->review_status,
                'review_note' => $d->review_note,
                'created_at' => $d->created_at,
            ])
            ->values();

        return [
            'spj_approved_at' => $activity->spj_approved_at,
            'nominative' => $list ? [
                'status' => (string) $list->status,
                'total_gross' => (float) $list->total_gross,
                'total_net' => (float) $list->total_net,
                'paid_at' => $list->paid_at,
                'items_total' => (int) ($items->total ?? 0),
                'items_paid' => (int) ($items->paid ?? 0),
            ] : null,
            'documents' => $documents,
            'can_approve' => $activity->spj_approved_at === null && $list !== null && $list->status === 'paid',
        ];
    }

    /** @return array<string, mixed> */
    private function monitoringWorkload(Activity $activity): array
    {
        $members = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_committees.activity_id', $activity->id)
            ->get(['users.id', 'users.name', 'activity_committees.position']);

        $workload = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->leftJoin('activities', 'activities.id', '=', 'activity_committees.activity_id')
            ->whereIn('activity_committees.user_id', $members->pluck('id')->unique()->values()->all())
            ->select(
                'users.id',
                DB::raw('count(*) as total'),
                DB::raw("sum(case when activity_committees.position = 'ketua' then 1 else 0 end) as ketua"),
                DB::raw("sum(case when activity_committees.position = 'pj' then 1 else 0 end) as pj"),
                DB::raw("sum(case when activity_committees.position = 'anggota' then 1 else 0 end) as anggota"),
                DB::raw("sum(case when activity_committees.position = 'keuangan' then 1 else 0 end) as keuangan"),
                DB::raw("sum(case when activities.status in ('completed', 'archived') then 1 else 0 end) as selesai"),
                DB::raw("sum(case when activities.status in ('open', 'ongoing') then 1 else 0 end) as berjalan"),
            )
            ->groupBy('users.id')
            ->get()
            ->keyBy('id');

        $positionLabels = [
            'ketua' => 'Ketua Panitia',
            'pj' => 'Penanggung Jawab',
            'anggota' => 'Anggota',
            'keuangan' => 'Keuangan',
        ];

        return [
            'members' => $members->map(function ($member) use ($workload, $positionLabels) {
                $row = $workload->get($member->id);

                return [
                    'user_id' => (string) $member->id,
                    'name' => (string) $member->name,
                    'position' => (string) $member->position,
                    'position_label' => $positionLabels[$member->position] ?? ucfirst((string) $member->position),
                    'total' => (int) ($row->total ?? 0),
                    'ketua' => (int) ($row->ketua ?? 0),
                    'pj' => (int) ($row->pj ?? 0),
                    'anggota' => (int) ($row->anggota ?? 0),
                    'keuangan' => (int) ($row->keuangan ?? 0),
                    'selesai' => (int) ($row->selesai ?? 0),
                    'berjalan' => (int) ($row->berjalan ?? 0),
                ];
            })->values()->all(),
        ];
    }

    private function finalReportStatusLabel(?string $status): string
    {
        return match ($status) {
            'submitted' => 'Menunggu persetujuan internal PJ',
            'internally_approved' => 'Menunggu pengesahan Pimpinan',
            'approved' => 'Disahkan',
            default => 'Belum diajukan',
        };
    }

    public function pimpinanArsip(Request $request): Response
    {
        $user = $request->user();
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($user), 403);

        $rows = DB::table('activities')
            ->whereIn('status', ['completed', 'archived'])
            ->orderByDesc('ends_at')
            ->limit(100)
            ->get();

        $ids = $rows->pluck('id')->all();

        $committees = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->whereIn('activity_id', $ids)
            ->orderBy('users.name')
            ->get(['activity_id', 'position', 'users.name'])
            ->groupBy('activity_id');

        $ketua = $committees->map(
            fn ($group) => $group->where('position', 'ketua')->pluck('name')->unique()->implode(', ')
        );

        $statusLabels = ['completed' => 'Selesai', 'archived' => 'Diarsipkan'];

        $completedActivities = $rows->map(fn ($a) => [
            'id' => (int) $a->id,
            'code' => $a->code,
            'title' => $a->title,
            'status' => $a->status,
            'status_label' => $statusLabels[$a->status] ?? ucfirst((string) $a->status),
            'work_team' => $a->work_team ?: '-',
            'ketua' => $ketua->get($a->id, '-') ?: '-',
            'starts_at' => $a->starts_at,
            'ends_at' => $a->ends_at,
            'archived_at' => $a->archived_at,
            'final_report_approved' => $a->final_report_approved_at !== null,
            'spj_approved' => $a->spj_approved_at !== null,
            'panitia' => ($committees->get($a->id) ?? collect())
                ->map(fn ($row) => [
                    'name' => (string) $row->name,
                    'position_label' => PanitiaPosition::label(strtolower((string) $row->position)),
                ])
                ->values()
                ->all(),
        ])->values();

        $bundles = DB::table('archive_bundles')
            ->join('activities', 'activities.id', '=', 'archive_bundles.activity_id')
            ->orderByDesc('archive_bundles.id')
            ->get([
                'archive_bundles.id',
                'archive_bundles.document_number',
                'archive_bundles.archive_number',
                'archive_bundles.classification_code',
                'archive_bundles.verification_status',
                'archive_bundles.verification_note',
                'archive_bundles.archived_at',
                'activities.code as activity_code',
                'activities.title as activity_title',
            ]);

        return Inertia::render('Pimpinan/Arsip', [
            'completedActivities' => $completedActivities,
            'bundles' => $bundles,
            'filterOptions' => [
                'regions' => DB::table('activities')->whereNotNull('region')->distinct()->orderBy('region')->pluck('region')->values(),
                'levels' => DB::table('activities')->whereNotNull('level')->distinct()->orderBy('level')->pluck('level')->values(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function pimpinanMacro(int $year): array
    {
        $activityIds = DB::table('activities')->where('fiscal_year', $year)->pluck('id')->all();

        $trainedByRegion = DB::table('graduation_results')
            ->join('applications', 'applications.id', '=', 'graduation_results.application_id')
            ->join('application_profiles', 'application_profiles.application_id', '=', 'applications.id')
            ->whereIn('applications.activity_id', $activityIds)
            ->where('graduation_results.result', 'passed')
            ->whereNotNull('application_profiles.region')
            ->select('application_profiles.region', DB::raw('count(*) as total'))
            ->groupBy('application_profiles.region')
            ->orderByDesc('total')
            ->get();

        $budget = DB::table('budget_lines')
            ->selectRaw('COALESCE(SUM(ceiling), 0) as ceiling, COALESCE(SUM(committed), 0) as committed, COALESCE(SUM(realized), 0) as realized')
            ->first();

        $ceiling = (float) ($budget->ceiling ?? 0);
        $realized = (float) ($budget->realized ?? 0);

        $finalApproved = DB::table('activities')
            ->where('fiscal_year', $year)
            ->whereNotNull('final_report_approved_at')
            ->count();
        $spjApproved = DB::table('activities')
            ->where('fiscal_year', $year)
            ->whereNotNull('spj_approved_at')
            ->count();

        return [
            'year' => $year,
            'planned' => DB::table('activities')->where('fiscal_year', $year)->whereIn('status', ['draft', 'pending_approval', 'approved'])->count(),
            'ongoing' => DB::table('activities')->where('fiscal_year', $year)->whereIn('status', ['open', 'ongoing'])->count(),
            'done' => DB::table('activities')->where('fiscal_year', $year)->whereIn('status', ['completed', 'archived'])->count(),
            'trained_total' => (int) $trainedByRegion->sum('total'),
            'trained_by_region' => $trainedByRegion->map(fn ($row) => ['region' => (string) $row->region, 'total' => (int) $row->total])->values(),
            'budget_ceiling' => $ceiling,
            'budget_committed' => (float) ($budget->committed ?? 0),
            'budget_realized' => $realized,
            'absorption_pct' => $ceiling > 0 ? round($realized / $ceiling * 100, 1) : null,
            'final_report_approved' => $finalApproved,
            'spj_approved' => $spjApproved,
            'spj_pct' => $finalApproved > 0 ? round($spjApproved / $finalApproved * 100, 1) : null,
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function pimpinanPendingTte(): Collection
    {
        $labels = [
            'sertifikat' => 'Sertifikat',
            'surat_pemanggilan' => 'Surat Pemanggilan',
            'surat_tugas' => 'Surat Tugas',
            'surat_undangan' => 'Surat Undangan',
            'sk_panitia' => 'SK Panitia',
            'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber',
        ];

        return DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->where('tte_documents.tte_status', 'pending_tte')
            ->select(
                'tte_documents.activity_id',
                'activities.title as activity_title',
                'tte_documents.doc_type',
                DB::raw('count(*) as total'),
            )
            ->groupBy('tte_documents.activity_id', 'activities.title', 'tte_documents.doc_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'activity_id' => (int) $row->activity_id,
                'activity_title' => (string) $row->activity_title,
                'doc_type' => (string) $row->doc_type,
                'doc_type_label' => $labels[$row->doc_type] ?? ucfirst(str_replace('_', ' ', (string) $row->doc_type)),
                'is_certificate' => $row->doc_type === 'sertifikat',
                'total' => (int) $row->total,
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function pimpinanPendingTteDocuments(): Collection
    {
        $labels = [
            'sertifikat' => 'Sertifikat',
            'surat_pemanggilan' => 'Surat Pemanggilan',
            'surat_tugas' => 'Surat Tugas',
            'surat_undangan' => 'Surat Undangan',
            'sk_panitia' => 'SK Panitia',
            'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber',
        ];

        return DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.tte_status', 'pending_tte')
            ->orderByDesc('tte_documents.id')
            ->get([
                'tte_documents.id',
                'tte_documents.activity_id',
                'activities.title as activity_title',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.render_status',
                'users.name as recipient_name',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'activity_id' => (int) $row->activity_id,
                'activity_title' => (string) $row->activity_title,
                'doc_type' => (string) $row->doc_type,
                'doc_type_label' => $labels[$row->doc_type] ?? ucfirst(str_replace('_', ' ', (string) $row->doc_type)),
                'is_certificate' => $row->doc_type === 'sertifikat',
                'document_number' => (string) $row->document_number,
                'recipient_name' => $row->recipient_name,
                'render_status' => $row->render_status,
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function pimpinanPendingDocumentReviews(): Collection
    {
        return DB::table('activity_documents')
            ->join('activities', 'activities.id', '=', 'activity_documents.activity_id')
            ->where(fn ($q) => $q->whereNull('activity_documents.review_status')
                ->orWhere('activity_documents.review_status', '!=', 'approved'))
            ->select(
                'activity_documents.activity_id',
                'activities.title as activity_title',
                DB::raw('count(*) as total'),
            )
            ->groupBy('activity_documents.activity_id', 'activities.title')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'activity_id' => (int) $row->activity_id,
                'activity_title' => (string) $row->activity_title,
                'total' => (int) $row->total,
            ]);
    }

    public function pimpinanLaporan(Request $request): Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);

        $data = $this->pimpinanReportData($request);

        return Inertia::render('Pimpinan/Laporan', [
            'filters' => $data['filters'],
            'filterOptions' => $data['filterOptions'],
            'stats' => $data['stats'],
            'activityReports' => $data['activityReports'],
        ]);
    }

    public function pimpinanLaporanPreview(Request $request): JsonResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);

        $data = $this->pimpinanReportData($request);

        return response()->json([
            'stats' => $data['stats'],
            'activityReports' => $data['activityReports'],
        ]);
    }

    /** @return Collection<int, object> */
    private function pendingEndorsements(): Collection
    {
        return DB::table('activities')
            ->where(function ($q) {
                $q->where(fn ($inner) => $inner->where('final_report_status', 'internally_approved')->whereNull('final_report_approved_at'))
                    ->orWhere(fn ($inner) => $inner->whereNotNull('final_report_approved_at')
                        ->whereNull('spj_approved_at')
                        ->whereExists(fn ($nom) => $nom->select(DB::raw(1))
                            ->from('nominative_lists')
                            ->whereColumn('nominative_lists.activity_id', 'activities.id')
                            ->where('nominative_lists.status', 'paid')));
            })
            ->latest('starts_at')
            ->get(['id', 'title', 'final_report_path', 'final_report_status', 'final_report_approved_at', 'spj_approved_at']);
    }

    /** @return array<string, mixed> */
    private function pimpinanReportData(Request $request): array
    {
        $filters = [
            'region' => trim((string) $request->query('region', '')),
            'level' => trim((string) $request->query('level', '')),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
        ];

        $activityQuery = DB::table('activities')
            ->when($filters['region'] !== '', fn ($q) => $q->where('region', $filters['region']))
            ->when($filters['level'] !== '', fn ($q) => $q->where('level', $filters['level']))
            ->when($filters['date_from'] !== '', fn ($q) => $q->whereDate('starts_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn ($q) => $q->whereDate('starts_at', '<=', $filters['date_to']));

        $activityIds = (clone $activityQuery)->pluck('id')->all();

        $pendingSelections = DB::table('selection_proposals')
            ->join('activities', 'activities.id', '=', 'selection_proposals.activity_id')
            ->whereIn('selection_proposals.status', ['pending_approval', 'pending_finance_check', 'returned'])
            ->select(
                'selection_proposals.id',
                'selection_proposals.activity_id',
                'selection_proposals.status',
                'selection_proposals.note',
                'selection_proposals.created_at',
                'activities.title as activity_title',
            )
            ->latest('selection_proposals.id')
            ->get()
            ->map(function ($prop) {
                $prop->selected_count = DB::table('selection_items')->where('proposal_id', $prop->id)->where('list_type', 'selected')->count();
                $prop->waitlisted_count = DB::table('selection_items')->where('proposal_id', $prop->id)->where('list_type', 'waitlisted')->count();

                return $prop;
            });

        $profileQuery = DB::table('application_profiles')
            ->join('applications', 'applications.id', '=', 'application_profiles.application_id')
            ->whereIn('applications.activity_id', $activityIds)
            ->when($filters['region'] !== '', fn ($q) => $q->where('application_profiles.region', $filters['region']))
            ->when($filters['level'] !== '', fn ($q) => $q->where('application_profiles.level', $filters['level']));

        $regionBreakdown = (clone $profileQuery)
            ->whereNotNull('application_profiles.region')
            ->select('application_profiles.region', DB::raw('count(*) as total'))
            ->groupBy('application_profiles.region')
            ->orderByDesc('total')
            ->get();

        $levelBreakdown = (clone $profileQuery)
            ->whereNotNull('application_profiles.level')
            ->select('application_profiles.level as level', DB::raw('count(*) as total'))
            ->groupBy('application_profiles.level')
            ->orderByDesc('total')
            ->get();

        $rtlStats = collect($this->rtlCompliance->globalStats())->map(fn ($row) => (object) [
            'status' => $row['status'],
            'label' => $row['label'],
            'total' => $row['total'],
        ])->filter(fn ($row) => $row->total > 0)->values();

        $activities = $activityQuery->latest('starts_at')->limit(100)->get();
        $filteredIds = $activities->pluck('id')->all();

        $appCounts = DB::table('applications')
            ->whereIn('activity_id', $filteredIds)
            ->select('activity_id', DB::raw('count(*) as total'))
            ->groupBy('activity_id')
            ->pluck('total', 'activity_id');
        $gradAgg = DB::table('graduation_results')
            ->whereIn('activity_id', $filteredIds)
            ->select(
                'activity_id',
                DB::raw("sum(case when result = 'passed' then 1 else 0 end) as passed"),
                DB::raw('avg(attendance_pct) as avg_attendance'),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');
        $budgetAgg = DB::table('budget_lines')
            ->whereIn('activity_id', $filteredIds)
            ->select(
                'activity_id',
                DB::raw('COALESCE(SUM(ceiling),0) as ceiling'),
                DB::raw('COALESCE(SUM(committed),0) as committed'),
                DB::raw('COALESCE(SUM(realized),0) as realized'),
            )
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id');
        $budgetStats = DB::table('budget_lines')
            ->whereIn('activity_id', $activityIds)
            ->selectRaw('COALESCE(SUM(ceiling),0) as ceiling, COALESCE(SUM(committed),0) as committed, COALESCE(SUM(realized),0) as realized')
            ->first();

        $activityReports = $activities->map(function ($a) use ($appCounts, $gradAgg, $budgetAgg) {
            $b = $budgetAgg[$a->id] ?? null;
            $g = $gradAgg[$a->id] ?? null;

            return [
                'id' => $a->id,
                'title' => $a->title,
                'region' => $a->region,
                'level' => $a->level,
                'status' => $a->status,
                'starts_at' => $a->starts_at,
                'ends_at' => $a->ends_at,
                'participants' => (int) ($appCounts[$a->id] ?? 0),
                'passed' => (int) ($g->passed ?? 0),
                'avg_attendance' => $g && $g->avg_attendance !== null ? round((float) $g->avg_attendance, 2) : null,
                'budget_ceiling' => (float) ($b->ceiling ?? 0),
                'budget_committed' => (float) ($b->committed ?? 0),
                'budget_realized' => (float) ($b->realized ?? 0),
            ];
        })->values();

        $stats = [
            'total_activities' => count($activityIds),
            'pending_approval' => DB::table('activities')->where('approval_status', 'pending_approval')->count(),
            'pending_selections' => $pendingSelections->count(),
            'total_participants' => array_sum(array_map('intval', $appCounts->all())),
            'passed_participants' => (int) $gradAgg->sum('passed'),
            'budget_ceiling' => (float) ($budgetStats->ceiling ?? 0),
            'budget_committed' => (float) ($budgetStats->committed ?? 0),
            'budget_realized' => (float) ($budgetStats->realized ?? 0),
            'claims_paid' => (float) DB::table('financial_claims')->whereIn('activity_id', $activityIds)->where('status', 'paid')->sum('net_amount'),
            'avg_attendance' => $gradAgg->whereNotNull('avg_attendance')->count() > 0
                ? round((float) $gradAgg->avg('avg_attendance'), 2)
                : null,
        ];

        return [
            'filters' => $filters,
            'filterOptions' => [
                'regions' => DB::table('activities')->whereNotNull('region')->distinct()->orderBy('region')->pluck('region')->values(),
                'levels' => DB::table('activities')->whereNotNull('level')->distinct()->orderBy('level')->pluck('level')->values(),
            ],
            'stats' => $stats,
            'pendingActivities' => DB::table('activities')->where('approval_status', 'pending_approval')->latest()->get(),
            'pendingSelections' => $pendingSelections,
            'regionBreakdown' => $regionBreakdown,
            'levelBreakdown' => $levelBreakdown,
            'rtlStats' => $rtlStats,
            'activityReports' => $activityReports,
        ];
    }

    public function exportPimpinanReport(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);
        $data = $this->pimpinanReportData($request);

        $csv = "kegiatan,wilayah,jenjang,status,mulai,selesai,pendaftar,lulus,rata_presensi,pagu,komitmen,realisasi\n";
        foreach ($data['activityReports'] as $row) {
            $csv .= '"'.str_replace('"', '""', (string) $row['title']).'",'
                .'"'.str_replace('"', '""', (string) ($row['region'] ?? '')).'",'
                .'"'.str_replace('"', '""', (string) ($row['level'] ?? '')).'",'
                .'"'.$row['status'].'",'
                .'"'.substr((string) $row['starts_at'], 0, 10).'",'
                .'"'.substr((string) $row['ends_at'], 0, 10).'",'
                .$row['participants'].','.$row['passed'].','
                .($row['avg_attendance'] ?? '').','
                .$row['budget_ceiling'].','.$row['budget_committed'].','.$row['budget_realized']."\n";
        }

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'event' => 'pimpinan.report_exported',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['format' => 'csv', 'filters' => $data['filters']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="laporan-pimpinan.csv"',
        ]);
    }

    public function exportPimpinanPdf(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);
        $data = $this->pimpinanReportData($request);
        $s = $data['stats'];

        $rows = '';
        foreach ($data['activityReports'] as $row) {
            $rows .= '<tr>'
                .'<td>'.e($row['title']).'</td>'
                .'<td>'.e((string) ($row['region'] ?? '-')).'</td>'
                .'<td>'.e((string) ($row['level'] ?? '-')).'</td>'
                .'<td>'.e((string) $row['status']).'</td>'
                .'<td style="text-align:right">'.$row['participants'].'</td>'
                .'<td style="text-align:right">'.$row['passed'].'</td>'
                .'<td style="text-align:right">'.e((string) ($row['avg_attendance'] ?? '-')).'</td>'
                .'<td style="text-align:right">'.number_format($row['budget_ceiling'], 0, ',', '.').'</td>'
                .'<td style="text-align:right">'.number_format($row['budget_realized'], 0, ',', '.').'</td>'
                .'</tr>';
        }

        $html = '<h2>Laporan Pimpinan BGTK</h2>'
            .'<p>Kegiatan: '.$s['total_activities'].' · Pendaftar: '.$s['total_participants'].' · Lulus: '.$s['passed_participants'].'</p>'
            .'<p>Pagu: '.number_format($s['budget_ceiling'], 0, ',', '.').' · Komitmen: '.number_format($s['budget_committed'], 0, ',', '.').' · Realisasi cair: '.number_format($s['claims_paid'], 0, ',', '.').'</p>'
            .'<table border="1" cellspacing="0" cellpadding="4" style="width:100%;border-collapse:collapse;font-size:11px">'
            .'<thead><tr><th>Kegiatan</th><th>Wilayah</th><th>Jenjang</th><th>Status</th><th>Pendaftar</th><th>Lulus</th><th>Presensi</th><th>Pagu</th><th>Realisasi</th></tr></thead>'
            .'<tbody>'.$rows.'</tbody></table>';

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'event' => 'pimpinan.report_exported',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['format' => 'pdf', 'filters' => $data['filters']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="laporan-pimpinan.pdf"',
        ]);
    }
}
