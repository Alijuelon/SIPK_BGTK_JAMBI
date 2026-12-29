<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Services\AssessmentGradingService;
use App\Services\AttendancePercentageService;
use App\Services\FinalScoreService;
use App\Support\CommitteeAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FacilitatorDashboardController extends Controller
{
    /** @return Collection<int, ClassSession> */
    private function assignedSessions(User $user): Collection
    {
        return ClassSession::query()
            ->where(function ($q) use ($user) {
                $q->where('facilitator_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'class_sessions.id')
                            ->where('sf.user_id', $user->id);
                    });
            })
            ->with(['activity:id,title,status,starts_at,ends_at,mode', 'activityClass:id,name'])
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Kartu kelas/kegiatan dikelompokkan per kegiatan + kelas dari sesi yang diampu.
     *
     * @return array<int, array<string, mixed>>
     */
    private function cards(User $user, bool $archived): array
    {
        $sessions = $this->assignedSessions($user)->filter(function (ClassSession $session) use ($archived) {
            $isArchived = in_array($session->activity?->status, ['completed', 'archived'], true);

            return $archived ? $isArchived : ! $isArchived;
        });

        $recaps = DB::table('facilitator_recap_submissions')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn ($row) => $row->activity_id.'|'.($row->activity_class_id ?? 0));

        return $sessions
            ->groupBy(fn (ClassSession $session) => $session->activity_id.'|'.($session->activity_class_id ?? 0))
            ->map(function (Collection $group) use ($recaps) {
                $first = $group->first();
                $activity = $first->activity;
                $activityId = (int) $first->activity_id;
                $classId = $first->activity_class_id !== null ? (int) $first->activity_class_id : null;
                $sessionIds = $group->pluck('id')->all();
                $chronological = $group->sortBy('starts_at')->values();
                $lastSession = $chronological->last();

                $nextSession = $group->first(fn (ClassSession $s) => $s->starts_at?->isFuture())
                    ?? $chronological->last();

                $participants = $classId
                    ? DB::table('activity_class_members')->where('activity_class_id', $classId)->count()
                    : DB::table('class_session_participants')
                        ->whereIn('class_session_id', $sessionIds)
                        ->distinct('user_id')
                        ->count('user_id');

                $materials = LearningMaterial::query()
                    ->where(function ($q) use ($sessionIds, $classId) {
                        $q->whereIn('class_session_id', $sessionIds);
                        if ($classId) {
                            $q->orWhere('activity_class_id', $classId);
                        }
                    })
                    ->count();

                $evalQuery = DB::table('evaluations_and_tasks')
                    ->where(function ($q) {
                        $q->whereNull('task_type')->orWhere('task_type', '!=', 'rtl');
                    })
                    ->where(function ($q) use ($activityId, $sessionIds) {
                        $q->where('activity_id', $activityId)
                            ->orWhereIn('class_session_id', $sessionIds);
                    });
                if ($classId) {
                    $memberIds = DB::table('activity_class_members')
                        ->where('activity_class_id', $classId)
                        ->pluck('user_id');
                    $evalQuery->where(function ($q) use ($classId, $memberIds) {
                        $q->where('activity_class_id', $classId)
                            ->orWhere(function ($inner) use ($memberIds) {
                                $inner->whereNull('activity_class_id')->whereIn('user_id', $memberIds);
                            });
                    });
                } else {
                    $participantIds = DB::table('class_session_participants')
                        ->whereIn('class_session_id', $sessionIds)
                        ->pluck('user_id');
                    $evalQuery->whereNull('activity_class_id')->whereIn('user_id', $participantIds);
                }
                $graded = (clone $evalQuery)->where('status', 'graded')->count();
                $pending = (clone $evalQuery)->where('status', 'submitted')->count();
                $totalEval = $graded + $pending;
                $recap = $recaps->get($activityId.'|'.($classId ?? 0));

                return [
                    'key' => $activityId.'-'.($classId ?? '0'),
                    'activity_id' => $activityId,
                    'activity_title' => $activity?->title ?? '-',
                    'activity_status' => $activity?->status,
                    'class_id' => $classId,
                    'class_name' => $first->activityClass?->name ?? 'Tanpa Kelas',
                    'total_jp' => (int) $group->sum('total_jp'),
                    'session_count' => $group->count(),
                    'first_session_id' => $chronological->first()->id,
                    'participants_count' => (int) $participants,
                    'materials_count' => $materials,
                    'graded_count' => $graded,
                    'pending_count' => $pending,
                    'progress_pct' => $totalEval > 0 ? (int) round($graded / $totalEval * 100) : 0,
                    'starts_at' => $chronological->first()->starts_at?->toDateString(),
                    'ends_at' => $lastSession?->ends_at?->toDateString(),
                    'next_session_at' => $nextSession?->starts_at?->toDateTimeString(),
                    'next_session_title' => $nextSession?->title,
                    'recap_submitted_at' => $recap?->submitted_at,
                ];
            })
            ->values()
            ->all();
    }

    public function dashboard(Request $request): Response
    {
        $user = $request->user();
        $sessions = $this->assignedSessions($user);
        $cards = $this->cards($user, false);
        $year = now()->year;
        $sessionIds = $sessions->pluck('id')->all();

        $upcoming = $sessions
            ->filter(fn (ClassSession $s) => $s->ends_at?->isFuture())
            ->sortBy('starts_at')
            ->take(5)
            ->map(fn (ClassSession $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'activity_title' => $s->activity?->title,
                'class_name' => $s->activityClass?->name,
                'starts_at' => $s->starts_at?->toDateTimeString(),
                'ends_at' => $s->ends_at?->toDateTimeString(),
                'total_jp' => (int) $s->total_jp,
            ])
            ->values()
            ->all();

        $pendingGradings = (int) collect($cards)->sum('pending_count');
        $pendingRtl = DB::table('evaluations_and_tasks')
            ->where('task_type', 'rtl')
            ->where('status', 'submitted')
            ->whereIn('class_session_id', $sessionIds ?: [0])
            ->count();
        $unsubmittedRecaps = collect($cards)->whereNull('recap_submitted_at')->count();

        $actions = [];
        if ($pendingGradings > 0) {
            $pendingCard = collect($cards)->first(fn ($card) => $card['pending_count'] > 0);
            $actions[] = [
                'label' => $pendingGradings.' tugas menunggu dinilai',
                'detail' => 'Periksa jawaban peserta dan beri umpan balik.',
                'href' => $pendingCard
                    ? '/fasilitator/kegiatan/'.$pendingCard['activity_id'].'/penilaian'
                    : '/fasilitator/kelas',
                'tone' => 'amber',
            ];
        }
        if ($unsubmittedRecaps > 0) {
            $actions[] = [
                'label' => $unsubmittedRecaps.' kelas belum mengirim rekap nilai',
                'detail' => 'Periksa nilai lalu ajukan rekap ke Ketua Panitia.',
                'href' => '/fasilitator/kelas',
                'tone' => 'blue',
            ];
        }
        if ($pendingRtl > 0) {
            $actions[] = [
                'label' => $pendingRtl.' laporan RTL menunggu review',
                'detail' => 'Beri nilai atau minta revisi tindak lanjut peserta.',
                'href' => '/fasilitator/rtl',
                'tone' => 'amber',
            ];
        }

        return Inertia::render('Facilitator/Dashboard', [
            'stats' => [
                'jp_year' => (int) $sessions
                    ->filter(fn (ClassSession $s) => $s->starts_at?->year === $year)
                    ->sum('total_jp'),
                'year' => $year,
                'active_classes' => count($cards),
                'pending_gradings' => $pendingGradings,
                'pending_rtl' => $pendingRtl,
            ],
            'upcoming_sessions' => $upcoming,
            'actions' => $actions,
        ]);
    }

    public function classes(Request $request): Response
    {
        return Inertia::render('Facilitator/Classes', [
            'cards' => $this->cards($request->user(), false),
        ]);
    }

    public function history(Request $request): Response
    {
        $user = $request->user();
        $letters = DB::table('tte_documents')
            ->where('user_id', $user->id)
            ->where('tte_status', 'signed')
            ->where('doc_type', '!=', 'sertifikat')
            ->orderByRaw("CASE WHEN doc_type = 'surat_tugas' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get(['id', 'activity_id', 'doc_type', 'document_number', 'signed_at', 'sinde_number'])
            ->map(fn ($doc) => [
                'id' => (int) $doc->id,
                'activity_id' => (int) $doc->activity_id,
                'doc_type' => $doc->doc_type,
                'document_number' => $doc->document_number,
                'signed_at' => $doc->signed_at ? (string) $doc->signed_at : null,
                'sinde_number' => $doc->sinde_number,
            ])
            ->groupBy('activity_id');

        return Inertia::render('Facilitator/History', [
            'cards' => array_map(fn (array $card) => [
                ...$card,
                'letters' => $letters->get($card['activity_id'], collect())->values()->all(),
            ], $this->cards($user, true)),
        ]);
    }

    private const CLASS_MENUS = ['ringkasan', 'kelas', 'materi', 'bank-soal', 'tugas', 'penilaian', 'rekap-nilai', 'rtl'];

    public function show(Request $request, Activity $activity, ?ActivityClass $class = null): Response|JsonResponse
    {
        $payload = $this->detailPayload($request->user(), $activity, $class);

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        $menu = (string) $request->query('menu', 'ringkasan');
        $menu = in_array($menu, self::CLASS_MENUS, true) ? $menu : 'ringkasan';

        $sessions = $this->classSessions($request->user(), $activity, $class);
        $session = $sessions->firstWhere('id', (int) $request->query('session')) ?? $sessions->first();
        abort_if($session === null, 403);

        return Inertia::render('Facilitator/ClassDetail', [
            ...$payload,
            'menu' => $menu,
            'section' => $this->classSection($menu, $request, $activity, $session),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function classSection(string $menu, Request $request, Activity $activity, ClassSession $session): ?array
    {
        return match ($menu) {
            'kelas' => app(LearningScheduleController::class)->payload($activity),
            'materi' => app(FacilitatorController::class)->materialsPayload($session),
            'bank-soal' => app(AssessmentManagementController::class)->payload($activity),
            'tugas' => app(TaskDefinitionController::class)->payload($activity),
            'penilaian' => app(AssessmentGradingController::class)->queuePayload($activity),
            'rekap-nilai' => app(AssessmentGradingController::class)->recapPayload($activity),
            'rtl' => app(RtlController::class)->facilitatorPayload($request, (int) $activity->id),
            default => null,
        };
    }

    /**
     * @return Collection<int, ClassSession>
     */
    private function classSessions(User $user, Activity $activity, ?ActivityClass $class): Collection
    {
        return $this->assignedSessions($user)
            ->where('activity_id', $activity->id)
            ->filter(fn (ClassSession $s) => $class
                ? (int) $s->activity_class_id === (int) $class->id
                : $s->activity_class_id === null)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(User $user, Activity $activity, ?ActivityClass $class): array
    {
        $sessions = $this->classSessions($user, $activity, $class);

        abort_if($sessions->isEmpty(), 403);

        $classId = $class?->id;
        $sessionIds = $sessions->pluck('id')->all();
        $readOnly = in_array($activity->status, ['completed', 'archived'], true);
        $materials = $readOnly
            ? $this->detailMaterials($sessionIds, $classId)
            : collect();

        $sessionRows = $sessions->map(function (ClassSession $s) use ($readOnly, $materials) {
            $sessionMaterials = $readOnly
                ? $materials->filter(fn (array $m) => $m['class_session_id'] === $s->id
                    || ($s->activity_class_id !== null && $m['activity_class_id'] === (int) $s->activity_class_id))
                    ->values()
                    ->all()
                : [];

            return [
                'id' => $s->id,
                'title' => $s->title,
                'starts_at' => $s->starts_at?->toDateTimeString(),
                'ends_at' => $s->ends_at?->toDateTimeString(),
                'total_jp' => (int) $s->total_jp,
                'materials_count' => $readOnly
                    ? count($sessionMaterials)
                    : LearningMaterial::query()
                        ->where('class_session_id', $s->id)
                        ->when($s->activity_class_id, fn ($q) => $q->orWhere('activity_class_id', $s->activity_class_id))
                        ->count(),
                'materials' => $sessionMaterials,
            ];
        })->values()->all();

        $participants = $this->detailParticipants($classId, $sessionIds, $activity->id);
        $participantIds = collect($participants)->pluck('id');

        $evaluations = app(AssessmentGradingService::class)->queue($activity, $user)
            ->filter(function (EvaluationTask $eval) use ($sessionIds, $classId, $participantIds) {
                if (in_array((int) $eval->class_session_id, $sessionIds, true)) {
                    return true;
                }
                if ($eval->activity_class_id !== null) {
                    return $classId !== null && (int) $eval->activity_class_id === (int) $classId;
                }

                return $participantIds->contains((string) $eval->user_id);
            })
            ->map(fn (EvaluationTask $eval) => [
                'id' => $eval->id,
                'participant_name' => $eval->user?->name ?? $eval->user_id,
                'title' => $eval->assessment?->title ?? $eval->taskDefinition?->title ?? 'Evaluasi',
                'status' => $eval->status,
                'score' => $eval->score,
                'feedback' => $readOnly ? $eval->feedback : null,
                'submitted_at' => $eval->submitted_at?->toDateTimeString(),
                'graded_at' => $readOnly ? $eval->graded_at?->toDateTimeString() : null,
            ])
            ->values()
            ->all();

        $recapSubmittedAt = DB::table('facilitator_recap_submissions')
            ->where('activity_id', $activity->id)
            ->where('user_id', $user->id)
            ->when($classId !== null, fn ($q) => $q->where('activity_class_id', $classId), fn ($q) => $q->whereNull('activity_class_id'))
            ->value('submitted_at');

        return [
            'activity' => $activity->only(['id', 'title', 'status', 'starts_at', 'ends_at', 'passing_score', 'minimum_attendance']),
            'class_info' => $class?->only(['id', 'name']),
            'read_only' => $readOnly,
            'sessions' => $sessionRows,
            'participants' => $participants,
            'evaluations' => $evaluations,
            'score_rows' => $readOnly ? $this->detailScoreRows($activity->id, $participants) : [],
            'pending_count' => collect($evaluations)->where('status', 'submitted')->count(),
            'graded_count' => collect($evaluations)->where('status', 'graded')->count(),
            'recap_submitted_at' => $recapSubmittedAt ? (string) $recapSubmittedAt : null,
        ];
    }

    public function summaryPdf(Request $request, Activity $activity, ?ActivityClass $class = null): \Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $data = $this->detailPayload($user, $activity, $class);
        $download = $request->boolean('unduh');
        $dt = fn (?string $value) => $value ? Carbon::parse($value)->format('d-m-Y H:i') : '-';
        $d = fn (?string $value) => $value ? Carbon::parse($value)->format('d-m-Y') : '-';

        $sessionsHtml = '';
        foreach ($data['sessions'] as $index => $session) {
            $sessionsHtml .= '<tr><td>'.($index + 1).'</td><td>'.e($session['title']).'</td>'
                .'<td>'.$dt($session['starts_at']).' s.d. '.$dt($session['ends_at']).'</td>'
                .'<td>'.$session['total_jp'].'</td><td>'.$session['materials_count'].'</td></tr>';
        }

        $participantsHtml = '';
        foreach ($data['participants'] as $index => $participant) {
            $participantsHtml .= '<tr><td>'.($index + 1).'</td><td>'.e($participant['name']).'</td>'
                .'<td>'.e((string) ($participant['status'] ?? '-')).'</td>'
                .'<td>'.round((float) $participant['attendance_pct']).'%</td></tr>';
        }

        $scoreRows = $data['score_rows'] ?: $this->detailScoreRows($activity->id, $data['participants']);
        $scoresHtml = '';
        foreach ($scoreRows as $index => $row) {
            $scoresHtml .= '<tr><td>'.($index + 1).'</td><td>'.e($row['name']).'</td>'
                .'<td>'.round((float) $row['attendance_pct']).'%</td>'
                .'<td>'.($row['pretest'] ?? '-').'</td><td>'.($row['posttest'] ?? '-').'</td>'
                .'<td>'.($row['task_average'] ?? '-').'</td><td>'.($row['final_score'] ?? '-').'</td></tr>';
        }

        $selectedClass = $data['class_info']['name'] ?? 'Tanpa Kelas';

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            .'<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233C}h1{font-size:15px;text-align:center;margin:0 0 2px}.sub{text-align:center;color:#4A5874;margin-bottom:12px}h2{font-size:11px;margin:14px 0 4px}table{width:100%;border-collapse:collapse;margin-top:4px}th,td{border:1px solid #CBD5E1;padding:4px 6px;text-align:left;vertical-align:top}th{background:#EFF6FF}.info td{border:0;padding:2px 6px 2px 0}.info td:first-child{width:150px;color:#4A5874}</style>'
            .'</head><body>'
            .'<h1>DETAIL KELAS FASILITATOR</h1>'
            .'<div class="sub">Dicetak '.now()->format('d-m-Y H:i').' oleh '.e($user->name).'</div>'
            .'<table class="info">'
            .'<tr><td>Kegiatan</td><td><strong>'.e($data['activity']['title']).'</strong></td></tr>'
            .'<tr><td>Kelas</td><td>'.e($selectedClass).'</td></tr>'
            .'<tr><td>Status Kegiatan</td><td>'.e((string) ($data['activity']['status'] ?? '-')).'</td></tr>'
            .'<tr><td>Periode</td><td>'.$d($data['activity']['starts_at'] ?? null).' s.d. '.$d($data['activity']['ends_at'] ?? null).'</td></tr>'
            .'<tr><td>Sesi</td><td>'.count($data['sessions']).' sesi · '.collect($data['sessions'])->sum('total_jp').' JP</td></tr>'
            .'<tr><td>Peserta</td><td>'.count($data['participants']).' orang</td></tr>'
            .'<tr><td>Rekap Nilai</td><td>'.($data['recap_submitted_at'] ? 'Diajukan '.$dt($data['recap_submitted_at']) : 'Belum diajukan').'</td></tr>'
            .'</table>'
            .'<h2>Sesi Pembelajaran</h2>'
            .'<table><thead><tr><th>No</th><th>Sesi</th><th>Waktu</th><th>JP</th><th>Materi</th></tr></thead><tbody>'
            .($sessionsHtml !== '' ? $sessionsHtml : '<tr><td colspan="5">Belum ada sesi.</td></tr>')
            .'</tbody></table>'
            .'<h2>Peserta</h2>'
            .'<table><thead><tr><th>No</th><th>Nama</th><th>Status</th><th>Kehadiran</th></tr></thead><tbody>'
            .($participantsHtml !== '' ? $participantsHtml : '<tr><td colspan="4">Belum ada peserta.</td></tr>')
            .'</tbody></table>'
            .'<h2>Rekap Nilai</h2>'
            .'<table><thead><tr><th>No</th><th>Nama</th><th>Kehadiran</th><th>Pre-Test</th><th>Post-Test</th><th>Tugas</th><th>Nilai Akhir</th></tr></thead><tbody>'
            .($scoresHtml !== '' ? $scoresHtml : '<tr><td colspan="7">Belum ada nilai.</td></tr>')
            .'</tbody></table>'
            .'</body></html>';

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'fasilitator.kelas_pdf_exported',
            'ip_address' => $request->ip(),
            'metadata' => json_encode([
                'activity_id' => $activity->id,
                'activity_class_id' => $class?->id,
                'download' => $download,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline')
                .'; filename="detail-kelas-'.$activity->id.($class ? '-'.$class->id : '').'.pdf"',
        ]);
    }

    /**
     * @param  array<int, int>  $sessionIds
     * @return Collection<int, array<string, mixed>>
     */
    private function detailMaterials(array $sessionIds, ?int $classId): Collection
    {
        return LearningMaterial::query()
            ->where(function ($q) use ($sessionIds, $classId) {
                $q->whereIn('class_session_id', $sessionIds);
                if ($classId !== null) {
                    $q->orWhere('activity_class_id', $classId);
                }
            })
            ->latest()
            ->get(['id', 'class_session_id', 'activity_class_id', 'material_type', 'title', 'description', 'size', 'created_at'])
            ->map(fn (LearningMaterial $m) => [
                'id' => $m->id,
                'class_session_id' => $m->class_session_id !== null ? (int) $m->class_session_id : null,
                'activity_class_id' => $m->activity_class_id !== null ? (int) $m->activity_class_id : null,
                'material_type' => $m->material_type,
                'title' => $m->title,
                'description' => $m->description,
                'size' => (int) $m->size,
                'created_at' => $m->created_at?->toDateTimeString(),
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $participants
     * @return array<int, array<string, mixed>>
     */
    private function detailScoreRows(int $activityId, array $participants): array
    {
        $finalScores = app(FinalScoreService::class);

        return array_map(function (array $participant) use ($activityId, $finalScores) {
            $scores = $finalScores->breakdown($participant['id'], $activityId);

            return [
                'user_id' => $participant['id'],
                'name' => $participant['name'],
                'status' => $participant['status'],
                'attendance_pct' => $participant['attendance_pct'],
                'pretest' => $scores['pretest'],
                'posttest' => $scores['posttest'],
                'task_average' => $scores['task_average'],
                'final_score' => $scores['final_score'],
            ];
        }, $participants);
    }

    /**
     * @param  array<int, int>  $sessionIds
     * @return array<int, array<string, mixed>>
     */
    private function detailParticipants(?int $classId, array $sessionIds, int $activityId): array
    {
        $pct = app(AttendancePercentageService::class);

        if ($classId !== null) {
            $rows = DB::table('activity_class_members as acm')
                ->join('users', 'users.id', '=', 'acm.user_id')
                ->join('applications', 'applications.id', '=', 'acm.application_id')
                ->where('acm.activity_class_id', $classId)
                ->select('users.id', 'users.name', 'applications.status')
                ->orderBy('users.name')
                ->get()
                ->map(fn ($p) => [
                    'id' => (string) $p->id,
                    'name' => $p->name,
                    'status' => $p->status,
                    'attendance_pct' => $pct->forParticipant($classId, (string) $p->id),
                ])
                ->all();
        } else {
            $rows = DB::table('class_session_participants as csp')
                ->join('users', 'users.id', '=', 'csp.user_id')
                ->whereIn('csp.class_session_id', $sessionIds)
                ->select('users.id', 'users.name', 'csp.status')
                ->orderBy('users.name')
                ->get()
                ->unique('id')
                ->values()
                ->map(fn ($p) => [
                    'id' => (string) $p->id,
                    'name' => $p->name,
                    'status' => $p->status,
                    'attendance_pct' => $pct->forParticipantInActivity($activityId, (string) $p->id),
                ])
                ->all();
        }

        $attendance = DB::table('attendance_records')
            ->whereIn('class_session_id', $sessionIds)
            ->orderByDesc('created_at')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        return array_map(function (array $participant) use ($attendance) {
            $record = $attendance->get($participant['id']);
            $participant['attendance_status'] = $record
                ? ($record->validation_status ?: $record->status)
                : null;

            return $participant;
        }, $rows);
    }

    public function submitRecap(Request $request, Activity $activity): RedirectResponse
    {
        abort_if(in_array($activity->status, ['completed', 'archived'], true), 422, 'Kegiatan sudah selesai.');

        $validated = $request->validate([
            'activity_class_id' => ['nullable', 'integer', 'exists:activity_classes,id'],
        ]);
        $user = $request->user();
        $classId = isset($validated['activity_class_id']) ? (int) $validated['activity_class_id'] : null;

        abort_unless(CommitteeAccess::isActivityFacilitator($user, $activity->id), 403);

        if ($classId !== null) {
            abort_unless(
                DB::table('activity_classes')->where('id', $classId)->where('activity_id', $activity->id)->exists(),
                404,
            );
            abort_unless(CommitteeAccess::isClassFacilitator($user, $classId), 403, 'Kelas ini bukan kelas yang Anda ampu.');
        } else {
            abort_if(
                CommitteeAccess::facilitatorClassIds($user, $activity->id) !== [],
                422,
                'Pilih kelas yang akan diajukan rekap nilainya.',
            );
        }

        DB::table('facilitator_recap_submissions')->updateOrInsert(
            [
                'activity_id' => $activity->id,
                'activity_class_id' => $classId,
                'user_id' => $user->id,
            ],
            ['submitted_at' => now(), 'updated_at' => now(), 'created_at' => now()],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rekap nilai kelas dikirim ke Ketua Panitia.']);

        return back()->with('status', 'Rekap nilai kelas dikirim.');
    }
}
