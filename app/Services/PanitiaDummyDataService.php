<?php

namespace App\Services;

use App\Http\Controllers\FinanceController;
use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\GraduationResult;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data contoh per posisi panitia untuk lingkungan pengembangan. Setiap posisi
 * mendapat pekerjaan yang masih menunggu tindakannya; data yang sudah ada
 * tidak ditimpa.
 */
class PanitiaDummyDataService
{
    private const NOTE = FinanceDummyDataService::NOTE;

    private const QUEUE_SIZE = 3;

    public function __construct(
        private readonly FinanceDummyDataService $finance,
        private readonly FinalScoreService $scores,
        private readonly GraduationRecommendationService $recommendation,
        private readonly OfficialDocumentService $letters,
        private readonly ArchiveService $archive,
    ) {}

    public static function fillable(Activity $activity, string $position): bool
    {
        if ($position === 'keuangan') {
            return FinanceDummyDataService::fillable($activity);
        }

        return FinanceDummyDataService::available()
            && ! in_array($activity->status, ['completed', 'archived'], true)
            && $activity->graduation_finalized_at === null;
    }

    public function fill(Request $request, Activity $activity, User $actor, string $position): void
    {
        if ($position === 'anggota') {
            [$sessions, $participants] = $this->finance->prepareLearning($activity, $actor);
            $this->fillApplicants($activity, ParticipantStatus::SUBMITTED);
            if ($this->fillPendingAttendance($activity, $sessions, $participants)) {
                $this->refreshNominative($request, $activity, $actor);
            }
        } else {
            $this->fillFinance($request, $activity, $actor, $position === 'keuangan');
        }

        if ($position !== 'anggota') {
            $this->fillLetters($activity);
        }
        if ($position === 'keuangan') {
            return;
        }

        $this->fillScores($activity, $actor);
        $this->fillFieldRecords($activity, $actor);

        if ($position === 'ketua') {
            $this->fillApplicants($activity, ParticipantStatus::VALID);
        }
        if ($position === 'pj') {
            $this->fillDecisions($activity);
            $this->fillFinalReport($activity);
        }
    }

    private function fillFinance(Request $request, Activity $activity, User $actor, bool $planningApproved): void
    {
        if (! FinanceDummyDataService::fillable($activity)) {
            // Nominatif sudah dibayar: keuangan dibiarkan apa adanya.
            $this->finance->prepareLearning($activity, $actor);

            return;
        }

        $this->finance->prepare($activity, $actor, $planningApproved);
        $isNew = ! DB::table('nominative_lists')->where('activity_id', $activity->id)->exists();
        if ($isNew) {
            app(FinanceController::class)->buildNominative($request, (int) $activity->id);
        }
        $this->finance->prepareDisbursement($activity, $actor, $isNew);
    }

    /** Pendaftar yang menunggu tindakan; akun dummy dibuat bila akun peserta habis. */
    private function fillApplicants(Activity $activity, string $status): void
    {
        if ($activity->participants_locked_at !== null
            || Application::where('activity_id', $activity->id)->where('status', $status)->exists()) {
            return;
        }

        $users = User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('role', 'peserta'))
            ->whereNotIn('id', DB::table('applications')->where('activity_id', $activity->id)->select('user_id'))
            ->whereNotIn('id', DB::table('activity_committees')->where('activity_id', $activity->id)->select('user_id'))
            ->orderBy('name')
            ->limit(self::QUEUE_SIZE)
            ->get();

        while ($users->count() < self::QUEUE_SIZE) {
            $users->push($this->createDummyAccount());
        }

        $valid = $status === ParticipantStatus::VALID;

        foreach ($users as $user) {
            $application = $this->finance->createApplication($activity, $user, $status);
            foreach (['Surat Tugas', 'Pakta Integritas'] as $type) {
                DB::table('application_documents')->insert([
                    'application_id' => $application->id,
                    'type' => $type,
                    'status' => $valid ? 'valid' : 'uploaded',
                    'verification_status' => $valid ? 'valid' : 'pending',
                    'verified_at' => $valid ? now() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ] + $this->finance->participantDocument($activity, $application, $type));
            }
        }
    }

    private function createDummyAccount(): User
    {
        $number = User::where('email', 'like', 'dummy.peserta%@sipk.test')->count() + 1;
        while (User::where('email', "dummy.peserta{$number}@sipk.test")->exists()) {
            $number++;
        }

        $user = new User;
        $user->forceFill([
            'name' => "Peserta Dummy {$number}",
            'email' => "dummy.peserta{$number}@sipk.test",
            'email_verified_at' => now(),
            'password' => Str::random(40),
            'is_active' => true,
        ])->save();
        $user->roles()->create(['role' => 'peserta']);

        return $user;
    }

    /**
     * Satu sesi singkat dengan presensi yang belum divalidasi. JP-nya kecil agar
     * persentase kehadiran tetap di atas batas kelulusan.
     *
     * @param  Collection<int, ClassSession>  $sessions
     * @param  Collection<int, Application>  $participants
     */
    private function fillPendingAttendance(Activity $activity, Collection $sessions, Collection $participants): bool
    {
        $title = FinanceDummyDataService::PENDING_SESSION;
        $hasPending = DB::table('attendance_records')
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->where('validation_status', 'pending')
            ->exists();
        if ($hasPending || $sessions->contains('title', $title)) {
            return false;
        }

        $first = $sessions->first();
        $session = ClassSession::create([
            'activity_id' => $activity->id,
            'activity_class_id' => $first?->activity_class_id,
            'facilitator_id' => $first?->facilitator_id,
            'title' => $title,
            'starts_at' => $activity->starts_at->copy()->setTime(19, 0),
            'ends_at' => $activity->starts_at->copy()->setTime(19, 45),
            'total_jp' => 1,
            'qr_secret_encrypted' => Str::random(40),
        ]);

        foreach ($participants as $application) {
            DB::table('class_session_participants')->insert(['class_session_id' => $session->id, 'user_id' => $application->user_id, 'application_id' => $application->id, 'status' => 'active_participant', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('attendance_records')->insert([
                'class_session_id' => $session->id,
                'user_id' => $application->user_id,
                'checked_in_at' => $session->starts_at,
                'status' => 'present',
                'validation_status' => 'pending',
                'source' => 'qr',
                'method' => 'qr',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return true;
    }

    /** JP bertambah: nominatif dummy dihitung ulang agar honor tetap sesuai. */
    private function refreshNominative(Request $request, Activity $activity, User $actor): void
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        if ($list && $list->status !== 'paid' && $list->note === self::NOTE) {
            app(FinanceController::class)->buildNominative($request, (int) $activity->id);
            if ($list->payment_reference === 'SP2D-DUMMY-'.$activity->id) {
                // Bukti transfer dummy ikut disusun ulang sesuai total baru.
                DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => null, 'payment_proof_path' => null]);
            }
            $this->finance->prepareDisbursement($activity, $actor, true);
        }
    }

    /** Pre-test, post-test, tugas, dan survei untuk peserta yang belum bernilai. */
    private function fillScores(Activity $activity, User $actor): void
    {
        $participants = Application::where('activity_id', $activity->id)->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)->orderBy('id')->get()
            ->filter(fn (Application $application) => $this->scores->calculate($application->user_id, (int) $activity->id) === null)
            ->values();

        if ($participants->isNotEmpty()) {
            $preTest = $this->assessment($activity, 'pre_test', 'Pre-test', $actor);
            $postTest = $this->assessment($activity, 'post_test', 'Post-test', $actor);
            $taskId = DB::table('task_definitions')->where('activity_id', $activity->id)->value('id')
                ?? DB::table('task_definitions')->insertGetId([
                    'activity_id' => $activity->id,
                    'created_by' => $actor->id,
                    'title' => 'Tugas Dummy',
                    'instructions' => self::NOTE,
                    'due_at' => now()->subDay(),
                    'status' => 'published',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            foreach ($participants as $index => $application) {
                // Peserta terakhir sengaja di bawah batas agar ada contoh tidak lulus.
                $base = $participants->count() > 1 && $index === $participants->count() - 1 ? 50 : 78 + $index % 15;
                $common = [
                    'user_id' => $application->user_id,
                    'activity_id' => $activity->id,
                    'application_id' => $application->id,
                    'started_at' => now()->subDays(2),
                    'submitted_at' => now()->subDays(2),
                    'graded_at' => now()->subDay(),
                    'graded_by' => $actor->id,
                    'finalized_at' => now()->subDay(),
                    'status' => 'graded',
                ];
                EvaluationTask::create($common + ['assessment_id' => $preTest, 'evaluation_type' => 'assessment', 'score' => $base - 8]);
                EvaluationTask::create($common + ['assessment_id' => $postTest, 'evaluation_type' => 'assessment', 'score' => $base + 4]);
                EvaluationTask::create($common + ['task_definition_id' => $taskId, 'evaluation_type' => 'task', 'task_type' => 'task', 'title' => 'Tugas Dummy', 'score' => $base + 2, 'feedback' => self::NOTE]);
            }
        }

        $this->fillSurvey($activity, $actor);
    }

    private function fillSurvey(Activity $activity, User $actor): void
    {
        if (DB::table('assessments')->where('activity_id', $activity->id)->where('type', 'survey')->exists()) {
            return;
        }

        $surveyId = $this->assessment($activity, 'survey', 'Survei Kepuasan', $actor);
        $questionId = DB::table('assessment_questions')->where('assessment_id', $surveyId)->value('id');
        $userIds = DB::table('applications')->where('activity_id', $activity->id)->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)->pluck('user_id');

        foreach ($userIds as $index => $userId) {
            DB::table('survey_completions')->insert(['assessment_id' => $surveyId, 'activity_id' => $activity->id, 'user_id' => $userId, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('survey_responses')->insert(['assessment_id' => $surveyId, 'activity_id' => $activity->id, 'question_id' => $questionId, 'scale_value' => 4 + $index % 2, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function assessment(Activity $activity, string $type, string $label, User $actor): int
    {
        $existing = DB::table('assessments')->where('activity_id', $activity->id)->where('type', $type)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        $id = (int) DB::table('assessments')->insertGetId([
            'activity_id' => $activity->id,
            'type' => $type,
            'title' => $label.' Dummy',
            'opens_at' => now()->subDays(3),
            'closes_at' => now()->subDay(),
            'duration_minutes' => 30,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $isSurvey = $type === 'survey';
        DB::table('assessment_questions')->insert([
            'assessment_id' => $id,
            'type' => $isSurvey ? 'scale' : 'essay',
            'prompt' => $isSurvey ? 'Seberapa puas Anda dengan kegiatan ini? (dummy)' : 'Jelaskan materi utama kegiatan ini. (dummy)',
            'options' => $isSurvey ? json_encode(['1', '2', '3', '4', '5']) : null,
            'weight' => 100,
            'position' => 1,
            'created_by' => $actor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** Dokumentasi menunggu tinjauan, notula menunggu pengesahan, dan logistik. */
    private function fillFieldRecords(Activity $activity, User $actor): void
    {
        $stamp = ['created_at' => now(), 'updated_at' => now()];

        if (! DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', 'dokumentasi')->exists()) {
            DB::table('activity_documents')->insert([
                'activity_id' => $activity->id,
                'category' => 'dokumentasi',
                'title' => 'Dokumentasi Dummy',
                'notes' => self::NOTE,
                'review_status' => 'pending',
                'original_name' => 'dokumentasi-dummy.pdf',
                'uploaded_by' => $actor->id,
            ] + $stamp + $this->finance->storeDocument($activity, 'dokumentasi-dummy', 'Dokumentasi Kegiatan', $this->finance->table(
                DB::table('class_sessions')->where('activity_id', $activity->id)->orderBy('starts_at')->pluck('starts_at', 'title')
                    ->map(fn ($startsAt) => Carbon::parse($startsAt)->translatedFormat('l, d F Y H:i'))->all(),
            )));
        }

        if (! DB::table('activity_minutes')->where('activity_id', $activity->id)->exists()) {
            $sessionId = DB::table('class_sessions')->where('activity_id', $activity->id)->orderBy('starts_at')->value('id');
            foreach (['notula' => 'Notula Dummy', 'berita_acara' => 'Berita Acara Dummy'] as $type => $title) {
                DB::table('activity_minutes')->insert([
                    'activity_id' => $activity->id,
                    'class_session_id' => $type === 'notula' ? $sessionId : null,
                    'type' => $type,
                    'title' => $title,
                    'content' => self::NOTE.' Kegiatan berjalan sesuai jadwal.',
                    'created_by' => $actor->id,
                ] + $stamp);
            }
        }

        if (! DB::table('activity_logistics')->where('activity_id', $activity->id)->exists()) {
            foreach ([['ruangan', 'Ruang kelas (dummy)', 1, 'ruang', true], ['konsumsi', 'Konsumsi peserta (dummy)', max(1, (int) $activity->quota), 'kotak', false]] as [$category, $name, $quantity, $unit, $ready]) {
                DB::table('activity_logistics')->insert([
                    'activity_id' => $activity->id,
                    'category' => $category,
                    'item_name' => $name,
                    'quantity' => $quantity,
                    'unit' => $unit,
                    'notes' => self::NOTE,
                    'is_ready' => $ready,
                    'created_by' => $actor->id,
                ] + $stamp);
            }
        }
    }

    /** Keputusan Ketua mengikuti rekomendasi sistem, sehingga PJ tinggal memfinalkan. */
    private function fillDecisions(Activity $activity): void
    {
        $ketuaId = $this->committeeId($activity, 'ketua');
        if ($ketuaId === null) {
            return;
        }

        $applications = Application::where('activity_id', $activity->id)
            ->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)
            ->whereNotIn('id', GraduationResult::where('activity_id', $activity->id)->select('application_id'))
            ->get();

        foreach ($applications as $application) {
            $eval = $this->recommendation->evaluateParticipant($activity, $application);
            GraduationResult::create([
                'activity_id' => $activity->id,
                'application_id' => $application->id,
                'attendance_pct' => $eval['attendance_pct'],
                'pre_test_score' => $eval['pre_test_score'],
                'post_test_score' => $eval['post_test_score'] ?? 0,
                'task_average' => $eval['task_average'] ?? 0,
                'pre_test_weight' => $eval['weights']['pretest'],
                'post_test_weight' => $eval['weights']['posttest'],
                'task_weight' => $eval['weights']['task'],
                'final_score' => $eval['final_score'] ?? 0,
                'system_recommendation' => $eval['system_recommendation'],
                'recommendation_reasons' => $eval['recommendation_reasons'],
                'result' => $eval['system_recommendation'],
                'is_override' => false,
                'reason' => $eval['recommendation_reasons'] !== [] ? implode(' ', $eval['recommendation_reasons']) : null,
                'min_attendance_snapshot' => $eval['min_attendance'],
                'passing_score_snapshot' => $eval['passing_score'],
                'decided_by' => $ketuaId,
                'decided_at' => now(),
                'locked' => false,
                'previous_application_status' => $application->status,
            ]);
        }
    }

    private function fillFinalReport(Activity $activity): void
    {
        if ($activity->final_report_path !== null || $activity->final_report_status !== 'draft') {
            return;
        }

        $activity->update([
            'final_report_path' => $this->archive->generateFinalReport($activity),
            'final_report_status' => 'submitted',
            'final_report_submitted_at' => now(),
        ]);
    }

    private function fillLetters(Activity $activity): void
    {
        $ketuaId = $this->committeeId($activity, 'ketua');
        if ($ketuaId === null || DB::table('tte_documents')->where('activity_id', $activity->id)->where('doc_type', '!=', 'sertifikat')->exists()) {
            return;
        }

        $create = fn (string $type, string $userId, string $subject, ?int $applicationId = null) => $this->letters->create(
            $activity, $type, $userId, ['subject' => $subject, 'notes' => self::NOTE], $applicationId,
        );

        $create('sk_panitia', $ketuaId, 'SK Panitia');
        foreach (DB::table('activity_committees')->where('activity_id', $activity->id)->orderBy('id')->pluck('user_id')->unique() as $userId) {
            $create('surat_tugas', (string) $userId, 'Surat Tugas Panitia');
        }
        foreach (ClassSession::where('activity_id', $activity->id)->whereNotNull('facilitator_id')->distinct()->pluck('facilitator_id') as $userId) {
            $create('surat_permohonan_narasumber', (string) $userId, 'Permohonan Narasumber');
            $create('surat_undangan', (string) $userId, 'Undangan Narasumber');
            $create('surat_tugas', (string) $userId, 'Surat Tugas Fasilitator');
        }
        foreach (Application::where('activity_id', $activity->id)->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->orderBy('id')->get() as $application) {
            $create('surat_pemanggilan', (string) $application->user_id, 'Pemanggilan Peserta', (int) $application->id);
        }
    }

    private function committeeId(Activity $activity, string $position): ?string
    {
        $id = DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', $position)->value('user_id');

        return $id === null ? null : (string) $id;
    }
}
