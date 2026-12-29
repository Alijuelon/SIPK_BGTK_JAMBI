<?php

namespace App\Services;

use App\Http\Controllers\FinanceController;
use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\GraduationResult;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Data contoh per posisi panitia untuk lingkungan pengembangan. Setiap posisi
 * mendapat pekerjaan yang masih menunggu tindakannya; data yang sudah ada
 * tidak ditimpa.
 */
class PanitiaDummyDataService
{
    private const NOTE = FinanceDummyDataService::NOTE;

    /** Menu kelas fasilitator yang datanya dapat diisi. */
    public const CLASS_MENUS = [
        'kelas' => 'Kelas & Sesi',
        'materi' => 'Materi',
        'bank-soal' => 'Bank Soal',
        'tugas' => 'Tugas & LK',
        'penilaian' => 'Penilaian',
        'rekap-nilai' => 'Rekap Nilai',
        'rtl' => 'RTL',
    ];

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

    /**
     * Isi satu menu ruang kerja panitia. Menu yang bergantung pada menu lain
     * meminta menu itu diisi dulu, bukan mengisinya diam-diam.
     */
    public function fillMenu(Request $request, Activity $activity, User $actor, string $position, string $menu): void
    {
        match ("{$position}.{$menu}") {
            'pj.persetujuan-awal' => $this->fillPlanning($activity, $actor),
            'pj.monitoring', 'ketua.monitoring-kelas' => $this->fillExecution($activity, $actor),
            'pj.pengesahan' => $this->fillEndorsement($activity),
            'ketua.pengaturan' => $this->fillPlanning($activity, $actor, true),
            'ketua.peserta' => $this->fillApplicants($activity, ParticipantStatus::VALID),
            'ketua.pengesahan' => $this->fillReportDraft($activity),
            'anggota.info' => $this->fillAssignment($activity, $actor),
            'anggota.peserta' => $this->fillApplicants($activity, ParticipantStatus::SUBMITTED),
            'anggota.operasional-kelas' => $this->fillClassOperations($request, $activity, $actor),
            'anggota.nilai' => $this->fillGrades($activity, $actor),
            'keuangan.rab' => $this->finance->fillPlanning($activity, $actor),
            'keuangan.verifikasi-spj' => $this->finance->fillVerification($activity, $actor),
            'keuangan.nominatif' => $this->fillNominative($request, $activity),
            'keuangan.pencairan' => $this->finance->fillDisbursement($activity),
            default => throw new InvalidArgumentException("Menu dummy tidak dikenal: {$position}.{$menu}"),
        };
    }

    /** Isi satu menu pada halaman kelas fasilitator. */
    public function fillClassMenu(Activity $activity, ActivityClass $class, User $actor, string $menu): void
    {
        $members = array_values(DB::table('activity_class_members')->where('activity_class_id', $class->id)->pluck('user_id')
            ->map(fn ($id) => (string) $id)->all());
        if (in_array($menu, ['penilaian', 'rekap-nilai', 'rtl'], true) && $members === []) {
            throw ValidationException::withMessages(['dummy' => 'Kelas ini belum memiliki peserta. Isi menu Kelas & Sesi terlebih dahulu.']);
        }

        match ($menu) {
            'kelas' => $this->finance->prepareLearning($activity, $this->attendanceValidator($activity, $actor)),
            'materi' => $this->fillMaterials($activity, (string) $actor->id, (int) $class->id),
            'bank-soal' => $this->fillQuestionBank($activity, $actor),
            'tugas' => $this->fillTaskDefinition($activity, $actor),
            'penilaian' => $this->fillSubmissions($activity, $members),
            'rekap-nilai' => $this->fillClassScores($activity, $actor, $members),
            'rtl' => $this->fillRtlReports($activity, $class, $members),
            default => throw new InvalidArgumentException("Menu kelas tidak dikenal: {$menu}"),
        };
    }

    /** Rencana, KAK, dan RAB saja; menu Keuangan lain diisi oleh Keuangan. */
    private function fillPlanning(Activity $activity, User $actor, bool $withLetters = false): void
    {
        if (FinanceDummyDataService::fillable($activity)) {
            $this->finance->fillPlanning($activity, $actor, false);
        }
        if ($withLetters) {
            $this->fillLetters($activity);
        }
    }

    /** Kelas, presensi, nilai, survei, dan dokumentasi untuk dipantau. */
    private function fillExecution(Activity $activity, User $actor): void
    {
        $this->finance->prepareLearning($activity, $this->attendanceValidator($activity, $actor));
        $this->fillScores($activity, $actor);
        $this->fillSurvey($activity, $actor);
        $this->fillFieldRecords($activity, $actor);
    }

    private function fillClassOperations(Request $request, Activity $activity, User $actor): void
    {
        [$sessions, $participants] = $this->finance->prepareLearning($activity, $actor);
        if ($this->fillPendingAttendance($activity, $sessions, $participants)) {
            $this->refreshNominative($request, $activity);
        }
        $this->fillMaterials($activity, (string) $actor->id);
        $this->fillFieldRecords($activity, $actor);
    }

    private function fillGrades(Activity $activity, User $actor): void
    {
        $attended = DB::table('attendance_records')->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->where('class_sessions.activity_id', $activity->id)->exists();
        if (! $attended) {
            throw ValidationException::withMessages(['dummy' => 'Kelas dan presensi belum ada. Isi menu Operasional Kelas terlebih dahulu.']);
        }

        $this->fillScores($activity, $actor);
        $this->fillSurvey($activity, $actor);
    }

    /** Pengesahan PJ: keputusan Ketua, laporan akhir yang diajukan, dan surat. */
    private function fillEndorsement(Activity $activity): void
    {
        $this->assertScored($activity, 'Monitoring Pelaksanaan');
        $this->fillDecisions($activity);
        $this->fillFinalReport($activity, true);
        $this->fillLetters($activity);
    }

    /** Laporan akhir disiapkan sebagai draf; kelulusan diputuskan sendiri oleh Ketua. */
    private function fillReportDraft(Activity $activity): void
    {
        $this->assertScored($activity, 'Monitoring Kelas');
        $this->fillFinalReport($activity, false);
    }

    private function assertScored(Activity $activity, string $previousMenu): void
    {
        $participants = Application::where('activity_id', $activity->id)->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)->pluck('user_id');
        if ($participants->isEmpty() || $participants->contains(fn ($userId) => $this->scores->calculate((string) $userId, (int) $activity->id) === null)) {
            throw ValidationException::withMessages(['dummy' => "Nilai peserta belum lengkap. Isi menu {$previousMenu} terlebih dahulu."]);
        }
    }

    /** Nomor surat tugas Anggota dan jadwal sesi yang tampil di Info & Tugas. */
    private function fillAssignment(Activity $activity, User $actor): void
    {
        $this->finance->fillSessions($activity);
        DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $actor->id)->whereNull('nomor_st')
            ->update(['nomor_st' => 'ST-DUMMY/'.$activity->id, 'tgl_st' => today()->toDateString(), 'updated_at' => now()]);
    }

    /** Presensi divalidasi atas nama Anggota, sesuai kewenangannya. */
    private function attendanceValidator(Activity $activity, User $fallback): User
    {
        return User::find($this->committeeId($activity, 'anggota')) ?? $fallback;
    }

    public function fillMaterials(Activity $activity, string $uploaderId, ?int $classId = null): void
    {
        $session = $this->finance->fillSessions($activity)->first(fn (ClassSession $row) => $classId === null || (int) $row->activity_class_id === $classId);
        if (! $session || LearningMaterial::where('class_session_id', $session->id)
            ->when($session->activity_class_id, fn ($q) => $q->orWhere('activity_class_id', $session->activity_class_id))->exists()) {
            return;
        }

        foreach (['materi' => 'Materi Dummy', 'bahan_tayang' => 'Bahan Tayang Dummy'] as $type => $title) {
            $file = $this->finance->storeDocument($activity, "{$type}-{$session->id}", $title, '<p>Ringkasan materi '.e($session->title).'.</p>');
            LearningMaterial::create([
                'class_session_id' => $session->id,
                'activity_class_id' => $session->activity_class_id,
                'uploaded_by' => $uploaderId,
                'material_type' => $type,
                'title' => $title,
                'description' => self::NOTE,
                'path' => $file['path'],
                'mime' => $file['mime'],
                'size' => $file['size'],
            ]);
        }
    }

    public function fillQuestionBank(Activity $activity, User $actor): void
    {
        foreach (['pre_test' => 'Pre-test', 'post_test' => 'Post-test', 'survey' => 'Survei Kepuasan'] as $type => $label) {
            $this->assessment($activity, $type, $label, $actor);
        }
    }

    public function fillTaskDefinition(Activity $activity, User $actor): int
    {
        return (int) (DB::table('task_definitions')->where('activity_id', $activity->id)->value('id')
            ?? DB::table('task_definitions')->insertGetId([
                'activity_id' => $activity->id,
                'created_by' => $actor->id,
                'title' => 'Tugas Dummy',
                'instructions' => self::NOTE,
                'due_at' => now()->addWeek(),
                'status' => 'published',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    /**
     * Jawaban post-test dan tugas yang menunggu dinilai.
     *
     * @param  list<string>  $members
     */
    private function fillSubmissions(Activity $activity, array $members): void
    {
        $postTest = DB::table('assessments')->where('activity_id', $activity->id)->where('type', 'post_test')->value('id');
        $taskId = DB::table('task_definitions')->where('activity_id', $activity->id)->value('id');
        if (! $postTest || ! $taskId) {
            throw ValidationException::withMessages(['dummy' => 'Soal atau tugas belum ada. Isi menu Bank Soal dan Tugas & LK terlebih dahulu.']);
        }

        $applications = Application::with('user')->where('activity_id', $activity->id)->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)->whereIn('user_id', $members)
            ->whereNotIn('user_id', EvaluationTask::where(fn ($q) => $q->where('assessment_id', $postTest)->orWhere('task_definition_id', $taskId))->select('user_id'))
            ->orderBy('id')->limit(self::QUEUE_SIZE)->get();
        $questionId = DB::table('assessment_questions')->where('assessment_id', $postTest)->where('type', 'essay')->value('id');

        foreach ($applications as $application) {
            $common = [
                'user_id' => $application->user_id,
                'activity_id' => $activity->id,
                'application_id' => $application->id,
                'started_at' => now(),
                'submitted_at' => now(),
                'status' => 'submitted',
            ];
            $attempt = EvaluationTask::create($common + ['assessment_id' => $postTest, 'evaluation_type' => 'assessment']);
            if ($questionId) {
                DB::table('evaluation_answers')->insert(['evaluation_id' => $attempt->id, 'question_id' => $questionId, 'answer' => 'Jawaban contoh untuk dinilai.', 'created_at' => now(), 'updated_at' => now()]);
            }
            $task = EvaluationTask::create($common + ['task_definition_id' => $taskId, 'evaluation_type' => 'task', 'task_type' => 'task', 'title' => 'Tugas Dummy']);
            DB::table('task_submissions')->insert(['evaluation_id' => $task->id, 'created_at' => now(), 'updated_at' => now()]
                + $this->finance->storeDocument($activity, 'tugas-'.$task->id, 'Lembar Kerja', $this->finance->table(['Nama' => $application->user?->name, 'Jawaban' => 'Contoh hasil kerja peserta.'])));
        }
    }

    /** @param list<string> $members */
    private function fillClassScores(Activity $activity, User $actor, array $members): void
    {
        $hasWork = EvaluationTask::where('activity_id', $activity->id)->whereIn('user_id', $members)
            ->where(fn ($q) => $q->whereNull('task_type')->orWhere('task_type', '!=', 'rtl'))->exists();
        if (! $hasWork) {
            throw ValidationException::withMessages(['dummy' => 'Belum ada jawaban peserta. Isi menu Penilaian terlebih dahulu.']);
        }

        $this->fillScores($activity, $actor, $members);
    }

    /** @param list<string> $members */
    private function fillRtlReports(Activity $activity, ActivityClass $class, array $members): void
    {
        if (EvaluationTask::where('activity_id', $activity->id)->where('task_type', 'rtl')->whereIn('user_id', $members)->exists()) {
            return;
        }

        Application::where('activity_id', $activity->id)->whereIn('user_id', $members)->orderBy('id')->limit(self::QUEUE_SIZE)->get()
            ->each(fn (Application $application) => EvaluationTask::create([
                'user_id' => $application->user_id,
                'activity_id' => $activity->id,
                'application_id' => $application->id,
                'activity_class_id' => $class->id,
                'evaluation_type' => 'rtl',
                'task_type' => 'rtl',
                'title' => 'RTL Dummy',
                'plan_text' => 'Menerapkan materi pelatihan di kelas.',
                'implementation_text' => 'Dilaksanakan pada dua pertemuan.',
                'result_text' => self::NOTE,
                'status' => 'submitted',
                'revision_count' => 0,
                'started_at' => now(),
                'submitted_at' => now(),
            ]));
    }

    /** Daftar dibiarkan berstatus draf agar verifikasinya dapat dicoba sendiri. */
    private function fillNominative(Request $request, Activity $activity): void
    {
        if (DB::table('nominative_lists')->where('activity_id', $activity->id)->exists()) {
            return;
        }

        $this->finance->assertReadyForNominative($activity);
        app(FinanceController::class)->buildNominative($request, (int) $activity->id)->update(['note' => self::NOTE]);
    }

    /** Pendaftar yang menunggu tindakan; akun dummy dibuat bila akun peserta habis. */
    private function fillApplicants(Activity $activity, string $status): void
    {
        if ($activity->participants_locked_at !== null
            || Application::where('activity_id', $activity->id)->where('status', $status)->exists()) {
            return;
        }
        // Peserta tetap dipilih dulu agar tidak kehabisan akun oleh antrean pendaftar.
        $this->finance->participants($activity);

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
    private function refreshNominative(Request $request, Activity $activity): void
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        if ($list && $list->status !== 'paid' && $list->note === self::NOTE) {
            app(FinanceController::class)->buildNominative($request, (int) $activity->id);
            if ($list->status !== 'verified') {
                return;
            }
            DB::table('nominative_lists')->where('id', $list->id)->update(['status' => 'verified', 'verified_by' => $list->verified_by, 'verified_at' => $list->verified_at]);
            if ($list->payment_reference === FinanceDummyDataService::paymentReference($activity)) {
                // Bukti transfer dummy ikut disusun ulang sesuai total baru.
                DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => null, 'payment_proof_path' => null]);
                $this->finance->fillDisbursement($activity);
            }
        }
    }

    /**
     * Pre-test, post-test, dan tugas untuk peserta yang belum bernilai atau
     * jawabannya masih menunggu dinilai.
     *
     * @param  list<string>|null  $userIds
     */
    public function fillScores(Activity $activity, User $actor, ?array $userIds = null, bool $allowFailure = true): void
    {
        $pending = EvaluationTask::where('activity_id', $activity->id)->where('status', 'submitted')->whereNull('score')
            ->where(fn ($q) => $q->whereNull('task_type')->orWhere('task_type', '!=', 'rtl'))->pluck('user_id');
        $participants = Application::where('activity_id', $activity->id)->where('status', ParticipantStatus::ACTIVE_PARTICIPANT)
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds))
            ->orderBy('id')->get()
            ->filter(fn (Application $application) => $pending->contains($application->user_id)
                || $this->scores->calculate($application->user_id, (int) $activity->id) === null)
            ->values();
        if ($participants->isEmpty()) {
            return;
        }

        $preTest = $this->assessment($activity, 'pre_test', 'Pre-test', $actor);
        $postTest = $this->assessment($activity, 'post_test', 'Post-test', $actor);
        $taskId = $this->fillTaskDefinition($activity, $actor);

        foreach ($participants as $index => $application) {
            // Peserta terakhir sengaja di bawah batas agar ada contoh tidak lulus.
            $base = $allowFailure && $participants->count() > 1 && $index === $participants->count() - 1 ? 50 : 78 + $index % 15;
            $this->score($activity, $application, $actor, ['assessment_id' => $preTest], $base - 8, ['evaluation_type' => 'assessment']);
            $this->score($activity, $application, $actor, ['assessment_id' => $postTest], $base + 4, ['evaluation_type' => 'assessment']);
            $this->score($activity, $application, $actor, ['task_definition_id' => $taskId], $base + 2, ['evaluation_type' => 'task', 'task_type' => 'task', 'title' => 'Tugas Dummy']);
        }
    }

    /**
     * @param  array<string, int>  $source
     * @param  array<string, string>  $attributes
     */
    private function score(Activity $activity, Application $application, User $actor, array $source, int $score, array $attributes): void
    {
        $graded = ['score' => $score, 'status' => 'graded', 'graded_at' => now(), 'graded_by' => $actor->id, 'finalized_at' => now(), 'feedback' => self::NOTE];
        $existing = EvaluationTask::where('user_id', $application->user_id)->where($source)->latest('id')->first();
        if ($existing) {
            if ($existing->score === null && $existing->status === 'submitted') {
                $existing->update($graded);
            }

            return;
        }

        EvaluationTask::create($source + $attributes + $graded + [
            'user_id' => $application->user_id,
            'activity_id' => $activity->id,
            'application_id' => $application->id,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);
    }

    private function fillSurvey(Activity $activity, User $actor): void
    {
        $surveyId = $this->assessment($activity, 'survey', 'Survei Kepuasan', $actor);
        $questionId = DB::table('assessment_questions')->where('assessment_id', $surveyId)->where('type', 'scale')->value('id');
        if (! $questionId || DB::table('survey_completions')->where('assessment_id', $surveyId)->exists()) {
            return;
        }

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
            'closes_at' => now()->addWeek(),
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
    public function fillDecisions(Activity $activity): void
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

    private function fillFinalReport(Activity $activity, bool $submit): void
    {
        if ($activity->final_report_status !== 'draft') {
            return;
        }
        if ($activity->final_report_path === null) {
            $activity->update(['final_report_path' => $this->archive->generateFinalReport($activity)]);
        }
        if ($submit) {
            $activity->update(['final_report_status' => 'submitted', 'final_report_submitted_at' => now()]);
        }
    }

    public function fillLetters(Activity $activity): void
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
