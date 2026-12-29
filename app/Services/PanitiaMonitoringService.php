<?php

namespace App\Services;

use App\Models\Activity;
use App\Support\ParticipantStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PanitiaMonitoringService
{
    private const ACCEPTED = [
        ParticipantStatus::SELECTED,
        ParticipantStatus::CONFIRMED,
        ParticipantStatus::ACTIVE_PARTICIPANT,
        'passed',
        'failed',
    ];

    /**
     * Ringkasan pelaksanaan untuk pemantauan PJ (hanya baca).
     *
     * @return array<string, mixed>
     */
    public function summary(Activity $activity): array
    {
        return [
            'activity' => $activity->only(['id', 'title', 'status', 'quota']),
            'participants' => $this->participants($activity),
            'attendance' => $this->dailyAttendance($activity),
            'spj' => $this->spjProgress($activity),
            'surveys' => $this->surveys($activity),
        ];
    }

    /**
     * Pekerjaan yang menunggu Anggota panitia pada kegiatan ini.
     *
     * @return list<array{label: string, count: int, menu: string, section: string}>
     */
    public function memberTasks(Activity $activity): array
    {
        $unplaced = DB::table('applications')
            ->where('applications.activity_id', $activity->id)
            ->whereIn('applications.status', [ParticipantStatus::SELECTED, ParticipantStatus::CONFIRMED, ParticipantStatus::ACTIVE_PARTICIPANT])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('activity_class_members')
                ->whereColumn('activity_class_members.application_id', 'applications.id'))
            ->count();

        $certificates = $activity->graduation_finalized_at === null ? 0 : DB::table('applications')
            ->where('applications.activity_id', $activity->id)
            ->where('applications.status', 'passed')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('tte_documents')
                ->whereColumn('tte_documents.application_id', 'applications.id')
                ->where('tte_documents.doc_type', 'sertifikat'))
            ->count();

        return [
            [
                'label' => 'Pendaftar menunggu verifikasi berkas',
                'count' => DB::table('applications')
                    ->where('activity_id', $activity->id)
                    ->whereIn('status', [ParticipantStatus::SUBMITTED, ParticipantStatus::UNDER_REVIEW])
                    ->count(),
                'menu' => 'peserta',
                'section' => 'peserta',
            ],
            ['label' => 'Peserta belum ditempatkan di kelas', 'count' => $unplaced, 'menu' => 'operasional-kelas', 'section' => 'pembelajaran'],
            [
                'label' => 'Presensi menunggu validasi',
                'count' => DB::table('attendance_records')
                    ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
                    ->where('class_sessions.activity_id', $activity->id)
                    ->where(fn ($query) => $query->whereNull('attendance_records.validation_status')
                        ->orWhere('attendance_records.validation_status', 'pending'))
                    ->count(),
                'menu' => 'operasional-kelas',
                'section' => 'presensi',
            ],
            ['label' => 'E-sertifikat siap diterbitkan', 'count' => $certificates, 'menu' => 'nilai', 'section' => 'kelulusan'],
        ];
    }

    /** @return array<string, int> */
    private function participants(Activity $activity): array
    {
        $counts = DB::table('applications')
            ->where('activity_id', $activity->id)
            ->where('status', '!=', 'draft')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'quota' => (int) $activity->quota,
            'applicants' => (int) $counts->sum(),
            'verified' => (int) ($counts[ParticipantStatus::VALID] ?? 0),
            'accepted' => (int) $counts->only(self::ACCEPTED)->sum(),
            'waitlisted' => (int) ($counts[ParticipantStatus::WAITLISTED] ?? 0),
        ];
    }

    /**
     * Persentase hadir tervalidasi per hari, hanya untuk sesi yang sudah mulai.
     *
     * @return list<array{date: string, enrolled: int, validated: int, pending: int, percentage: float}>
     */
    private function dailyAttendance(Activity $activity): array
    {
        $sessions = DB::table('class_sessions')
            ->where('activity_id', $activity->id)
            ->where('starts_at', '<=', now())
            ->orderBy('starts_at')
            ->get(['id', 'starts_at']);
        $ids = $sessions->pluck('id');

        $enrolled = DB::table('class_session_participants')
            ->whereIn('class_session_id', $ids)
            ->selectRaw('class_session_id, COUNT(*) as total')
            ->groupBy('class_session_id')
            ->pluck('total', 'class_session_id');
        $records = DB::table('attendance_records')
            ->whereIn('class_session_id', $ids)
            ->selectRaw("class_session_id, SUM(CASE WHEN validation_status = 'validated' THEN 1 ELSE 0 END) as validated, SUM(CASE WHEN validation_status IS NULL OR validation_status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->groupBy('class_session_id')
            ->get()
            ->keyBy('class_session_id');

        $days = [];
        foreach ($sessions->groupBy(fn ($session) => Carbon::parse($session->starts_at)->toDateString()) as $date => $daySessions) {
            $total = (int) $daySessions->sum(fn ($session) => (int) ($enrolled[$session->id] ?? 0));
            $validated = (int) $daySessions->sum(fn ($session) => (int) ($records[$session->id]->validated ?? 0));
            $days[] = [
                'date' => (string) $date,
                'enrolled' => $total,
                'validated' => $validated,
                'pending' => (int) $daySessions->sum(fn ($session) => (int) ($records[$session->id]->pending ?? 0)),
                'percentage' => $total > 0 ? round(min(100, $validated / $total * 100), 1) : 0.0,
            ];
        }

        return $days;
    }

    /** @return array<string, mixed> */
    private function spjProgress(Activity $activity): array
    {
        $documents = DB::table('application_documents')
            ->join('applications', 'applications.id', '=', 'application_documents.application_id')
            ->where('applications.activity_id', $activity->id)
            ->whereIn('applications.status', self::ACCEPTED);
        $claims = DB::table('financial_claims')->where('activity_id', $activity->id);
        $nominative = DB::table('nominative_lists')->where('activity_id', $activity->id)->value('status');

        return [
            'documents_total' => (clone $documents)->count(),
            'documents_verified' => (clone $documents)->where('application_documents.verification_status', 'valid')->count(),
            'claims_total' => (clone $claims)->count(),
            'claims_paid' => (clone $claims)->where('status', 'paid')->count(),
            'steps' => [
                ['label' => 'Pagu tervalidasi', 'done' => $activity->budget_validated_at !== null],
                ['label' => 'Nominatif dibuat', 'done' => $nominative !== null],
                ['label' => 'Nominatif diverifikasi', 'done' => in_array($nominative, ['verified', 'paid'], true)],
                ['label' => 'Pembayaran cair', 'done' => $nominative === 'paid'],
                ['label' => 'SPJ disahkan', 'done' => $activity->spj_approved_at !== null],
            ],
        ];
    }

    /** @return list<array{id: int, title: string, responses: int, average: float|null}> */
    private function surveys(Activity $activity): array
    {
        $averages = DB::table('survey_responses')
            ->where('activity_id', $activity->id)
            ->whereNotNull('scale_value')
            ->selectRaw('assessment_id, AVG(scale_value) as average')
            ->groupBy('assessment_id')
            ->pluck('average', 'assessment_id');

        return array_values(DB::table('assessments')
            ->leftJoin('survey_completions', 'survey_completions.assessment_id', '=', 'assessments.id')
            ->where('assessments.activity_id', $activity->id)
            ->where('assessments.type', 'survey')
            ->groupBy('assessments.id', 'assessments.title')
            ->orderBy('assessments.id')
            ->get(['assessments.id', 'assessments.title', DB::raw('COUNT(survey_completions.id) as responses')])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'responses' => (int) $row->responses,
                'average' => isset($averages[$row->id]) ? round((float) $averages[$row->id], 2) : null,
            ])
            ->all());
    }
}
