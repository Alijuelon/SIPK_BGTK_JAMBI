<?php

namespace App\Http\Controllers;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminBgtkController extends Controller
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $actor, string $event, array $metadata = [], ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode($metadata),
            'before_values' => $before ? json_encode($before) : null,
            'after_values' => $after ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function monitoring(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $filters = [
            'activity_id' => $request->integer('activity_id') ?: null,
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, ['upcoming', 'ongoing', 'done'], true) ? $status : '',
        ];

        $activities = DB::table('activities')->latest()->get(['id', 'code', 'title', 'status']);

        $summaries = $this->summaries($filters['activity_id'], $filters['q']);
        if ($filters['status'] !== '') {
            $summaries = $summaries
                ->filter(fn ($summary) => $summary['status_category'] === $filters['status'])
                ->values();
        }

        return Inertia::render('AdminBgtk/Monitoring', [
            'filters' => $filters,
            'activities' => $activities,
            'summaries' => $summaries->values(),
        ]);
    }

    public function monitoringActivity(Request $request, int $activity): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->hasRole('admin_bgtk'), 403);
        $summary = $this->summaries($activity)->first();
        abort_unless($summary, 404);

        return response()->json([
            'activity' => $summary,
            'participants' => $this->monitoringRows(['activity_id' => $activity, 'q' => ''])
                ->get()
                ->map(fn ($row) => $this->mapMonitoringRow($row))
                ->values(),
        ]);
    }

    public function monitoringActivityPdf(Request $request, int $activity): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($request->user()->hasRole('admin_bgtk'), 403);
        $summary = $this->summaries($activity)->first();
        abort_unless($summary, 404);

        $participants = $this->monitoringRows(['activity_id' => $activity, 'q' => ''])
            ->get()
            ->map(fn ($row) => $this->mapMonitoringRow($row))
            ->values();

        $statusLabels = ['draft' => 'Draf', 'pending_approval' => 'Menunggu Persetujuan', 'approved' => 'Disetujui', 'open' => 'Dibuka', 'ongoing' => 'Berjalan', 'completed' => 'Selesai', 'archived' => 'Diarsipkan', 'returned' => 'Dikembalikan'];
        $resultLabels = ['passed' => 'Lulus', 'failed' => 'Tidak Lulus'];
        $statusLabel = $statusLabels[$summary['status']] ?? $summary['status'];
        $period = e(($summary['starts_at'] ?? '-').' s.d. '.($summary['ends_at'] ?? '-'));
        $registration = e(($summary['registration_opens_at'] ?? '-').' s.d. '.($summary['registration_closes_at'] ?? '-'));
        $avg = fn ($value) => $value !== null ? number_format((float) $value, 2, ',', '.') : '-';

        $rows = '';
        foreach ($participants as $index => $row) {
            $rows .= '<tr>'
                .'<td>'.($index + 1).'</td>'
                .'<td>'.e($row['name']).'<br><span style="font-size:9px;color:#4A5874">'.e($row['email']).'</span></td>'
                .'<td>'.e($row['school'] ?? '-').'<br><span style="font-size:9px;color:#4A5874">'.e($row['region'] ?? '-').'</span></td>'
                .'<td>'.e($statusLabels[$row['status']] ?? ($row['status'] ?? '-')).'</td>'
                .'<td>'.($row['profile_complete'] ? 'Lengkap' : 'Belum lengkap').'</td>'
                .'<td style="text-align:right">'.$row['documents_count'].'</td>'
                .'<td style="text-align:right">'.($row['attendance_pct'] !== null ? e((string) $row['attendance_pct']).'%' : '-').'</td>'
                .'<td style="text-align:right">'.($row['final_score'] !== null ? e((string) $row['final_score']) : '-').'</td>'
                .'<td>'.e($resultLabels[$row['graduation_result']] ?? ($row['graduation_result'] ?? '-')).'</td>'
                .'</tr>';
        }

        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            .'<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233C}h1{font-size:15px;text-align:center;margin:0 0 2px}.sub{text-align:center;color:#4A5874;margin-bottom:12px}h2{font-size:11px;margin:14px 0 4px}table{width:100%;border-collapse:collapse;margin-top:4px}th,td{border:1px solid #CBD5E1;padding:4px 6px;text-align:left;vertical-align:top}th{background:#EFF6FF}.info td{border:0;padding:2px 6px 2px 0}.info td:first-child{width:150px;color:#4A5874}</style>'
            .'</head><body>'
            .'<h1>RINGKASAN MONITORING KEGIATAN</h1>'
            .'<div class="sub">Status: '.e($summary['status_category_label']).'. Dicetak '.now()->format('d-m-Y H:i').'</div>'
            .'<table class="info">'
            .'<tr><td>Judul Kegiatan</td><td><strong>'.e($summary['title']).'</strong></td></tr>'
            .'<tr><td>Kode</td><td>'.e($summary['code'] ?? '-').'</td></tr>'
            .'<tr><td>Jenis / Moda</td><td>'.e($summary['type'] ?? '-').' / '.e($summary['mode'] ?? '-').'</td></tr>'
            .'<tr><td>Status Kegiatan</td><td>'.e($statusLabel).'</td></tr>'
            .'<tr><td>Pelaksanaan</td><td>'.$period.'</td></tr>'
            .'<tr><td>Pendaftaran</td><td>'.$registration.'</td></tr>'
            .'<tr><td>Lokasi</td><td>'.e($summary['location'] ?? '-').'</td></tr>'
            .'<tr><td>Sasaran</td><td>'.e(($summary['level'] ?? '-').' · '.($summary['region'] ?? '-').' · '.($summary['gtk_type'] ?? '-')).'</td></tr>'
            .'<tr><td>Kuota / Min. Kehadiran</td><td>'.$summary['quota'].' peserta / '.$summary['minimum_attendance'].'%</td></tr>'
            .'<tr><td>Nilai Kelulusan</td><td>'.$summary['passing_score'].'</td></tr>'
            .'</table>'
            .'<h2>Ringkasan Data</h2>'
            .'<table>'
            .'<tr><th>Pendaftar</th><th>Terpilih</th><th>Presensi Tervalidasi</th><th>Profil Belum Lengkap</th><th>Berkas</th><th>Kelulusan</th><th>Rata-rata Akhir</th><th>Pre / Post</th></tr>'
            .'<tr><td>'.$summary['applications'].'</td><td>'.$summary['selected'].'</td><td>'.$summary['attendance_validated'].'/'.$summary['attendance_total'].'</td><td>'.$summary['incomplete_profiles'].'</td><td>'.$summary['documents'].'</td><td>'.$summary['graduation_passed'].'/'.$summary['graduation_decided'].' lulus</td><td>'.$avg($summary['avg_final']).'</td><td>'.$avg($summary['avg_pre_test']).' / '.$avg($summary['avg_post_test']).'</td></tr>'
            .'</table>'
            .'<h2>Daftar Peserta ('.count($participants).')</h2>'
            .($participants->isNotEmpty()
                ? '<table><thead><tr><th>No</th><th>Nama</th><th>Sekolah / Wilayah</th><th>Status</th><th>Data</th><th>Berkas</th><th>Kehadiran</th><th>Nilai Akhir</th><th>Kelulusan</th></tr></thead><tbody>'.$rows.'</tbody></table>'
                : '<p>Belum ada peserta.</p>')
            .'</body></html>';

        $this->audit($request->user(), 'monitoring.pdf_exported', ['activity_id' => $summary['id']]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="monitoring-kegiatan-'.$summary['id'].'.pdf"',
        ]);
    }

    public function exportMonitoring(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($request->user()->hasRole('admin_bgtk'), 403);
        $filters = [
            'activity_id' => $request->integer('activity_id') ?: null,
            'q' => trim((string) $request->query('q', '')),
        ];

        $csv = "activity,participant,email,status,school,region,profile_complete,documents,attendance_pct,final_score,graduation_result\n";
        foreach ($this->monitoringRows($filters)->get() as $row) {
            $complete = ($row->nik_encrypted && $row->account_encrypted) ? 'ya' : 'tidak';
            $csv .= '"'.str_replace('"', '""', (string) $row->activity_title).'","'
                .str_replace('"', '""', (string) $row->user_name).'","'
                .$row->email.'","'.$row->status.'","'
                .str_replace('"', '""', (string) ($row->profile_school ?? '')).'","'
                .str_replace('"', '""', (string) ($row->profile_region ?? '')).'",'
                .$complete.','.(int) $row->documents_count.','
                .($row->attendance_pct ?? '').','.($row->final_score ?? '').','
                .($row->graduation_result ?? '')."\n";
        }

        $this->audit($request->user(), 'monitoring.exported', $filters);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="monitoring-bgtk.csv"',
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function summaries(?int $activityId, string $q = ''): Collection
    {
        return DB::table('activities')
            ->when($activityId, fn ($query) => $query->where('id', $activityId))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.$q.'%';
                $query->where(fn ($inner) => $inner->where('title', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->latest()
            ->get(['id', 'code', 'title', 'type', 'mode', 'location', 'level', 'region', 'gtk_type', 'starts_at', 'ends_at', 'registration_opens_at', 'registration_closes_at', 'quota', 'minimum_attendance', 'passing_score', 'status', 'approval_status'])
            ->map(function ($activity) {
                $applications = DB::table('applications')->where('activity_id', $activity->id);
                $totalApplications = (clone $applications)->count();
                $selected = (clone $applications)->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->count();

                $attendance = DB::table('attendance_records')
                    ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
                    ->where('class_sessions.activity_id', $activity->id)
                    ->selectRaw("count(*) as total, sum(case when attendance_records.validation_status = 'validated' then 1 else 0 end) as validated")
                    ->first();

                $incompleteProfiles = DB::table('applications')
                    ->leftJoin('application_profiles', 'application_profiles.application_id', '=', 'applications.id')
                    ->where('applications.activity_id', $activity->id)
                    ->where(fn ($q) => $q->whereNull('application_profiles.id')->orWhereNull('application_profiles.nik_encrypted')->orWhereNull('application_profiles.account_encrypted'))
                    ->count();

                $docs = DB::table('application_documents')
                    ->join('applications', 'applications.id', '=', 'application_documents.application_id')
                    ->where('applications.activity_id', $activity->id)
                    ->count();

                $grad = DB::table('graduation_results')->where('activity_id', $activity->id)
                    ->selectRaw("count(*) as decided, sum(case when result = 'passed' then 1 else 0 end) as passed, avg(final_score) as avg_final")
                    ->first();

                $preAvg = DB::table('evaluations_and_tasks')
                    ->join('assessments', 'assessments.id', '=', 'evaluations_and_tasks.assessment_id')
                    ->where('assessments.activity_id', $activity->id)
                    ->where('assessments.type', 'pre_test')
                    ->avg('evaluations_and_tasks.score');
                $postAvg = DB::table('evaluations_and_tasks')
                    ->join('assessments', 'assessments.id', '=', 'evaluations_and_tasks.assessment_id')
                    ->where('assessments.activity_id', $activity->id)
                    ->where('assessments.type', 'post_test')
                    ->avg('evaluations_and_tasks.score');

                $category = $this->statusCategory($activity->status, $activity->starts_at, $activity->ends_at);

                return [
                    'id' => $activity->id,
                    'code' => $activity->code,
                    'title' => $activity->title,
                    'type' => $activity->type,
                    'mode' => $activity->mode,
                    'location' => $activity->location,
                    'level' => $activity->level,
                    'region' => $activity->region,
                    'gtk_type' => $activity->gtk_type,
                    'starts_at' => $activity->starts_at,
                    'ends_at' => $activity->ends_at,
                    'registration_opens_at' => $activity->registration_opens_at,
                    'registration_closes_at' => $activity->registration_closes_at,
                    'quota' => $activity->quota,
                    'minimum_attendance' => $activity->minimum_attendance,
                    'passing_score' => $activity->passing_score,
                    'status' => $activity->status,
                    'approval_status' => $activity->approval_status,
                    'status_category' => $category,
                    'status_category_label' => ['upcoming' => 'Belum Berjalan', 'ongoing' => 'Sedang Berjalan', 'done' => 'Selesai'][$category],
                    'applications' => $totalApplications,
                    'selected' => $selected,
                    'attendance_total' => (int) ($attendance->total ?? 0),
                    'attendance_validated' => (int) ($attendance->validated ?? 0),
                    'incomplete_profiles' => $incompleteProfiles,
                    'documents' => $docs,
                    'graduation_decided' => (int) ($grad->decided ?? 0),
                    'graduation_passed' => (int) ($grad->passed ?? 0),
                    'avg_final' => $grad->avg_final !== null ? round((float) $grad->avg_final, 2) : null,
                    'avg_pre_test' => $preAvg !== null ? round((float) $preAvg, 2) : null,
                    'avg_post_test' => $postAvg !== null ? round((float) $postAvg, 2) : null,
                ];
            });
    }

    private function statusCategory(string $status, ?string $startsAt, ?string $endsAt): string
    {
        $today = now()->toDateString();

        if (in_array($status, ['completed', 'archived'], true) || ($status !== 'draft' && $endsAt && $endsAt < $today)) {
            return 'done';
        }

        if ($status === 'ongoing' || ($status !== 'draft' && $startsAt && $endsAt && $startsAt <= $today && $endsAt >= $today)) {
            return 'ongoing';
        }

        return 'upcoming';
    }

    /**
     * @param  object  $row
     * @return array<string, mixed>
     */
    private function mapMonitoringRow(object $row): array
    {
        return [
            'application_id' => $row->application_id,
            'name' => $row->user_name,
            'email' => $row->email,
            'activity_title' => $row->activity_title,
            'status' => $row->status,
            'school' => $row->profile_school,
            'region' => $row->profile_region,
            'profile_complete' => (bool) ($row->nik_encrypted && $row->account_encrypted),
            'documents_count' => (int) $row->documents_count,
            'attendance_pct' => $row->attendance_pct !== null ? (float) $row->attendance_pct : null,
            'final_score' => $row->final_score !== null ? (float) $row->final_score : null,
            'graduation_result' => $row->graduation_result,
        ];
    }

    /**
     * @param  array{activity_id: int|null, q: string}  $filters
     * @return Builder
     */
    private function monitoringRows(array $filters)
    {
        $docCounts = DB::table('application_documents')
            ->select('application_id', DB::raw('count(*) as total'))
            ->groupBy('application_id');

        return DB::table('applications')
            ->join('users', 'users.id', '=', 'applications.user_id')
            ->join('activities', 'activities.id', '=', 'applications.activity_id')
            ->leftJoin('application_profiles', 'application_profiles.application_id', '=', 'applications.id')
            ->leftJoin('graduation_results', 'graduation_results.application_id', '=', 'applications.id')
            ->leftJoinSub($docCounts, 'doc_counts', fn ($join) => $join->on('doc_counts.application_id', '=', 'applications.id'))
            ->when($filters['activity_id'], fn ($q) => $q->where('applications.activity_id', $filters['activity_id']))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $q->where(fn ($inner) => $inner->where('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('application_profiles.school', 'like', $like));
            })
            ->select(
                'applications.id as application_id',
                'users.name as user_name',
                'users.email',
                'applications.status',
                'activities.title as activity_title',
                'application_profiles.school as profile_school',
                'application_profiles.region as profile_region',
                'application_profiles.nik_encrypted',
                'application_profiles.account_encrypted',
                'graduation_results.attendance_pct',
                'graduation_results.final_score',
                'graduation_results.result as graduation_result',
                DB::raw('COALESCE(doc_counts.total, 0) as documents_count'),
            )
            ->orderBy('users.name');
    }
}
