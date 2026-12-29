<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\FinancialProfile;
use App\Models\GraduationResult;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Services\ArchiveService;
use App\Services\OfficialDocumentService;
use App\Services\TteSigningService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Membuat 1 kegiatan berstatus selesai (completed) yang lengkap datanya:
 * panitia 4 posisi, peserta, kelas/sesi, presensi tervalidasi, penilaian,
 * kelulusan final, sertifikat TTE, RTL, anggaran/klaim/nominatif/SPJ, notula
 * dan berita acara, logistik, RAB, dokumen kegiatan (KAK/TOR/RAB/dokumentasi/
 * SPJ), laporan akhir, serta seluruh jenis surat resmi sesuai template yang
 * ada di document_templates (pemanggilan, tugas, undangan, SK panitia,
 * permohonan narasumber, dan sertifikat).
 *
 * Hanya berjalan di local/testing. Memerlukan akun hasil ManualFlowSeeder.
 * Idempoten: bila kegiatan dengan kode ini sudah ada, seeder dilewati.
 */
class CompletedActivitySeeder extends Seeder
{
    public const ACTIVITY_CODE = 'KEG-2026-100';

    private const ACTIVITY_TITLE = 'Pelatihan Pengelolaan Kelas dan Asesmen';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $users = $this->resolveUsers();

        if (Activity::where('code', self::ACTIVITY_CODE)->exists()) {
            return;
        }

        DB::transaction(function () use ($users): void {
            $activity = $this->createActivity($users);
            $this->createCommittees($users, $activity);
            $this->createSupportContent($users, $activity);

            [$class, $sessions, $taskDefinition, $classTaskId, $assessments] = $this->createLearningContent($users, $activity);
            $participants = $this->createParticipants($users, $activity, $class, $sessions, $taskDefinition, $classTaskId, $assessments);
            $this->createFinance($users, $activity, $participants);
            $this->createMinutes($users, $activity, $sessions);
            $this->createOfficialDocuments($users, $activity, $participants);
            $this->finalize($users, $activity);
        });

        Auth::logout();
    }

    /**
     * @return array<string, User>
     */
    private function resolveUsers(): array
    {
        $emails = [
            'admin.bgtk@sipk.test',
            'pimpinan@sipk.test',
            'panitia.pj@sipk.test',
            'panitia.ketua@sipk.test',
            'panitia.anggota@sipk.test',
            'panitia.keuangan@sipk.test',
            'fasilitator@sipk.test',
            'peserta@sipk.test',
        ];

        $users = User::whereIn('email', $emails)->get()->keyBy('email');

        if (! $users->has('admin.bgtk@sipk.test')) {
            $admin = $this->firstUserWithRole('admin_bgtk');
            if ($admin) {
                $users->put('admin.bgtk@sipk.test', $admin);
            }
        }

        if (! $users->has('pimpinan@sipk.test')) {
            $pimpinan = $this->firstUserWithRole('pimpinan') ?? $users->get('admin.bgtk@sipk.test');
            if ($pimpinan) {
                $users->put('pimpinan@sipk.test', $pimpinan);
            }
        }

        if (! $users->has('fasilitator@sipk.test')) {
            $fasilitator = $this->firstUserWithRole('fasilitator');
            if ($fasilitator) {
                $users->put('fasilitator@sipk.test', $fasilitator);
            }
        }

        if (! $users->has('peserta@sipk.test')) {
            $peserta = $this->firstUserWithRole('peserta');
            if ($peserta) {
                $users->put('peserta@sipk.test', $peserta);
            }
        }

        $committeeByPosition = DB::table('activity_committees')
            ->orderByDesc('activity_id')
            ->get(['position', 'user_id'])
            ->unique('position')
            ->pluck('user_id', 'position');

        $panitiaUsers = User::query()
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('user_roles')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('role', 'panitia');
            })
            ->orderBy('email')
            ->get()
            ->values();

        $positions = ['pj', 'ketua', 'anggota', 'keuangan'];
        foreach ($positions as $index => $position) {
            $key = 'panitia.'.$position.'@sipk.test';
            if ($users->has($key)) {
                continue;
            }

            $userId = $committeeByPosition[$position] ?? null;
            $user = $userId ? User::find($userId) : $panitiaUsers->get($index);
            if ($user && $user->hasRole('panitia')) {
                $users->put($key, $user);
            }
        }

        $missing = array_values(array_diff($emails, $users->keys()->all()));

        if ($missing !== []) {
            throw new RuntimeException(
                'CompletedActivitySeeder memerlukan akun hasil ManualFlowSeeder atau akun local dengan peran terkait. Akun belum ada: '.implode(', ', $missing)
            );
        }

        return $users->all();
    }

    private function firstUserWithRole(string $role): ?User
    {
        return User::query()
            ->whereExists(function ($query) use ($role) {
                $query->selectRaw('1')
                    ->from('user_roles')
                    ->whereColumn('user_roles.user_id', 'users.id')
                    ->where('role', $role);
            })
            ->orderBy('email')
            ->first();
    }

    /**
     * @param  array<string, User>  $users
     */
    private function createActivity(array $users): Activity
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $pimpinan = $users['pimpinan@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];
        $keuangan = $users['panitia.keuangan@sipk.test'];
        $year = (int) now()->format('Y');
        $start = now()->subDays(20)->startOfDay();
        $end = now()->subDays(18)->startOfDay();

        $activity = new Activity;
        $activity->fill([
            'code' => self::ACTIVITY_CODE,
            'title' => self::ACTIVITY_TITLE,
            'type' => 'Pelatihan',
            'mode' => 'Luring',
            'description' => 'Pelatihan peningkatan kompetensi guru dalam pengelolaan kelas dan asesmen formatif yang telah selesai dilaksanakan.',
            'location' => 'Aula BGTK Bandung',
            'work_team' => 'Tim Kerja GTK',
            'level' => 'SD',
            'region' => 'Kota Bandung',
            'gtk_type' => 'Guru Kelas',
            'fiscal_year' => $year,
            'mak_code' => 'MAK-SEED-'.$year,
            'sinde_reference' => 'SINDE-SEED-'.$year,
            'registration_mode' => 'public',
            'starts_at' => $start->toDateString(),
            'ends_at' => $end->toDateString(),
            'rtl_due_date' => now()->subDays(2)->toDateString(),
            'registration_opens_at' => now()->subDays(35)->toDateString(),
            'registration_closes_at' => now()->subDays(22)->toDateString(),
            'claim_opens_at' => now()->subDays(25)->startOfDay(),
            'claim_closes_at' => now()->subDays(5)->endOfDay(),
            'quota' => 30,
            'minimum_attendance' => 80,
            'passing_score' => 70,
            'post_test_weight' => 40,
            'task_weight' => 40,
            'status' => 'completed',
            'approval_status' => 'approved',
            'submitted_at' => now()->subDays(34),
            'approved_at' => now()->subDays(33),
            'approved_by' => $pimpinan->id,
            'budget_validated_at' => now()->subDays(34),
            'budget_validated_by' => $keuangan->id,
            'participants_locked_at' => now()->subDays(22),
            'participants_locked_by' => $ketua->id,
            'graduation_finalized_at' => now()->subDays(11),
            'graduation_finalized_by' => $ketua->id,
            'forwarded_to_finance_at' => now()->subDays(11),
            'forwarded_to_finance_by' => $ketua->id,
            'completed_at' => now()->subDays(2),
            'completed_by' => $ketua->id,
            'targets' => [[
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
            ]],
            'requirements' => [[
                'name' => 'Surat Tugas',
                'required' => true,
                'notes' => 'Wajib surat tugas kepala sekolah.',
            ]],
            'required_documents' => ['Surat Tugas'],
            'created_by' => $admin->id,
        ]);
        $activity->save();

        $this->addHistory($activity, $admin->id, 'submitted', 'Kegiatan diajukan untuk persetujuan Pimpinan.', now()->subDays(34));
        $this->addHistory($activity, $keuangan->id, 'budget_validated', 'Pagu anggaran tervalidasi.', now()->subDays(34));
        $this->addHistory($activity, $pimpinan->id, 'approved', 'Kegiatan disetujui dan dibuka untuk pendaftaran.', now()->subDays(33));
        $this->addHistory($activity, $ketua->id, 'participants_locked', 'Daftar peserta dikunci.', now()->subDays(22));

        return $activity;
    }

    private function addHistory(Activity $activity, ?string $actorId, string $action, ?string $note, mixed $at = null): void
    {
        DB::table('activity_approval_histories')->insert([
            'activity_id' => $activity->id,
            'actor_id' => $actorId,
            'action' => $action,
            'note' => $note,
            'acted_as_plh' => false,
            'created_at' => $at ?? now(),
            'updated_at' => $at ?? now(),
        ]);
    }

    /**
     * @param  array<string, User>  $users
     */
    private function createCommittees(array $users, Activity $activity): void
    {
        $members = [
            [$users['panitia.pj@sipk.test'], 'pj'],
            [$users['panitia.ketua@sipk.test'], 'ketua'],
            [$users['panitia.anggota@sipk.test'], 'anggota'],
            [$users['panitia.keuangan@sipk.test'], 'keuangan'],
        ];

        foreach ($members as [$user, $position]) {
            DB::table('activity_committees')->updateOrInsert(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                ['position' => $position, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    /**
     * Dokumen kegiatan (KAK/TOR/RAB/dokumentasi/SPJ), RAB, dan logistik.
     *
     * @param  array<string, User>  $users
     */
    private function createSupportContent(array $users, Activity $activity): void
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];
        $anggota = $users['panitia.anggota@sipk.test'];
        $keuangan = $users['panitia.keuangan@sipk.test'];

        $documents = [
            ['kak', 'KAK '.self::ACTIVITY_TITLE, 'KAK-'.self::ACTIVITY_CODE.'.pdf', $ketua, 'Kerangka Acuan Kerja kegiatan.'],
            ['tor', 'TOR '.self::ACTIVITY_TITLE, 'TOR-'.self::ACTIVITY_CODE.'.pdf', $ketua, 'Term of Reference kegiatan.'],
            ['rab', 'RAB '.self::ACTIVITY_TITLE, 'RAB-'.self::ACTIVITY_CODE.'.pdf', $keuangan, 'Rencana Anggaran Biaya kegiatan.'],
            ['dokumentasi', 'Dokumentasi Kegiatan', 'DOKUMENTASI-'.self::ACTIVITY_CODE.'.pdf', $anggota, 'Dokumentasi pelaksanaan kegiatan.'],
            ['spj', 'SPJ '.self::ACTIVITY_TITLE, 'SPJ-'.self::ACTIVITY_CODE.'.pdf', $keuangan, 'Surat Pertanggungjawaban kegiatan.'],
        ];

        foreach ($documents as [$category, $title, $fileName, $uploader, $notes]) {
            $path = 'activity-documents/'.$activity->id.'/'.$category.'.pdf';
            $meta = $this->storePdf($path, $this->simpleHtml($title, $notes.' Kegiatan: '.self::ACTIVITY_TITLE.'.'));

            DB::table('activity_documents')->updateOrInsert(
                ['activity_id' => $activity->id, 'category' => $category],
                [
                    'title' => $title,
                    'notes' => $notes,
                    'review_status' => 'approved',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDays(4),
                    'review_note' => 'Dokumen lengkap dan sesuai.',
                    'path' => $path,
                    'original_name' => $fileName,
                    'mime' => 'application/pdf',
                    'size' => $meta['size'],
                    'sha256' => $meta['sha256'],
                    'uploaded_by' => $uploader->id,
                    'created_at' => now()->subDays(5),
                    'updated_at' => now()->subDays(4),
                ],
            );
        }

        foreach ([
            ['Sewa Aula dan Perlengkapan', 1, 'paket', 3000000, 'Termasuk sound system dan proyektor.'],
            ['Konsumsi Peserta dan Panitia', 8, 'orang', 75000, 'Makan siang dan snack selama kegiatan.'],
            ['Honorarium Narasumber', 12, 'JP', 150000, 'Narasumber kegiatan.'],
            ['Penggandaan Modul Pelatihan', 30, 'eksemplar', 35000, 'Modul pembelajaran peserta.'],
        ] as [$description, $volume, $unit, $unitPrice, $notes]) {
            DB::table('activity_rab_items')->updateOrInsert(
                ['activity_id' => $activity->id, 'description' => $description],
                [
                    'volume' => $volume,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'total' => $volume * $unitPrice,
                    'notes' => $notes,
                    'created_by' => $keuangan->id,
                    'created_at' => now()->subDays(30),
                    'updated_at' => now()->subDays(30),
                ],
            );
        }

        foreach ([
            ['ruangan', 'Aula BGTK Bandung', 1, 'ruang', 'Sudah dipesan dan siap digunakan.', true],
            ['konsumsi', 'Snack peserta', 8, 'kotak', 'Dikirim pada hari kegiatan.', true],
        ] as [$category, $itemName, $quantity, $unit, $notes, $ready]) {
            DB::table('activity_logistics')->updateOrInsert(
                ['activity_id' => $activity->id, 'item_name' => $itemName],
                [
                    'category' => $category,
                    'quantity' => $quantity,
                    'unit' => $unit,
                    'notes' => $notes,
                    'is_ready' => $ready,
                    'created_by' => $anggota->id,
                    'created_at' => now()->subDays(21),
                    'updated_at' => now()->subDays(19),
                ],
            );
        }
    }

    /**
     * @return array{size: int, sha256: string}
     */
    private function storePdf(string $path, string $html): array
    {
        $pdf = Pdf::loadHTML($html)->output();
        Storage::disk('private')->put($path, $pdf);

        return ['size' => strlen($pdf), 'sha256' => hash('sha256', $pdf)];
    }

    private function simpleHtml(string $title, string $body): string
    {
        $safeTitle = e($title);
        $safeBody = e($body);

        return "<!doctype html><html lang=\"id\"><head><meta charset=\"utf-8\"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#17233C}h1{font-size:16px;color:#1D4ED8}</style></head><body><h1>{$safeTitle}</h1><p>{$safeBody}</p><p>Balai Guru dan Tenaga Kependidikan (BGTK)</p></body></html>";
    }

    /**
     * @param  array<string, User>  $users
     * @return array{0: ActivityClass, 1: array<int, ClassSession>, 2: TaskDefinition, 3: int, 4: array<string, Assessment>}
     */
    private function createLearningContent(array $users, Activity $activity): array
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];
        $fasilitator = $users['fasilitator@sipk.test'];

        $class = ActivityClass::firstOrCreate([
            'activity_id' => $activity->id,
            'name' => 'Kelas A',
        ]);

        $sessions = [];
        $schedule = [
            ['Sesi 1: Pengelolaan Kelas yang Efektif', now()->subDays(20)->setTime(8, 0), now()->subDays(20)->setTime(12, 0)],
            ['Sesi 2: Asesmen Formatif dalam Pembelajaran', now()->subDays(19)->setTime(8, 0), now()->subDays(19)->setTime(12, 0)],
            ['Sesi 3: Refleksi dan Rencana Tindak Lanjut', now()->subDays(18)->setTime(8, 0), now()->subDays(18)->setTime(12, 0)],
        ];

        foreach ($schedule as $index => [$title, $startsAt, $endsAt]) {
            $session = ClassSession::firstOrCreate(
                ['activity_id' => $activity->id, 'title' => $title],
                [
                    'activity_class_id' => $class->id,
                    'facilitator_id' => $fasilitator->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'total_jp' => 4,
                    'meeting_url' => null,
                    'qr_interval_seconds' => 30,
                    'qr_open_before_minutes' => 15,
                    'qr_open_after_minutes' => 15,
                    'qr_secret_encrypted' => 'sipk-completed-session-secret-'.($index + 1),
                    'min_attendance_pct' => 80,
                ],
            );

            DB::table('session_facilitators')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $fasilitator->id],
                ['updated_at' => now(), 'created_at' => now()],
            );

            $sessions[] = $session;
        }

        $classTaskId = (int) DB::table('class_tasks')->insertGetId([
            'class_session_id' => $sessions[0]->id,
            'title' => 'Rancangan Modul Pengelolaan Kelas',
            'instructions' => 'Unggah rancangan modul pengelolaan kelas dan asesmen dalam format PDF.',
            'due_at' => now()->subDays(18)->setTime(23, 59),
            'created_at' => now()->subDays(20),
            'updated_at' => now()->subDays(20),
        ]);

        $taskDefinition = TaskDefinition::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => 'Rancangan Modul Pengelolaan Kelas'],
            [
                'activity_class_id' => $class->id,
                'created_by' => $ketua->id,
                'instructions' => 'Unggah rancangan modul pengelolaan kelas dan asesmen dalam format PDF. Sertakan tujuan, langkah kegiatan, dan instrumen asesmen.',
                'due_at' => now()->subDays(18)->setTime(23, 59),
                'grading_due_at' => now()->subDays(16)->setTime(23, 59),
                'allowed_mimes' => ['pdf', 'doc', 'docx'],
                'max_size_kb' => 10240,
                'status' => 'published',
            ],
        );

        DB::table('activity_score_settings')->updateOrInsert(
            ['activity_id' => $activity->id],
            [
                'pre_test_weight' => 20,
                'post_test_weight' => 40,
                'task_weight' => 40,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $preTest = $this->ensureAssessment($activity, 'pre_test', 'Pre-Test Pengelolaan Kelas dan Asesmen', 2);
        $postTest = $this->ensureAssessment($activity, 'post_test', 'Post-Test Pengelolaan Kelas dan Asesmen', 2);
        $survey = $this->ensureAssessment($activity, 'survey', 'Survei Kepuasan Peserta', 1);

        $this->ensureMultipleChoice($preTest, 1, 'Tujuan utama pengelolaan kelas yang efektif adalah...', [
            ['label' => 'Menciptakan lingkungan belajar yang kondusif dan bermakna', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Memastikan kelas selalu sepi', 'value' => 'B', 'is_correct' => false],
            ['label' => 'Mengurangi interaksi peserta didik', 'value' => 'C', 'is_correct' => false],
        ], 60, $admin);
        $this->ensureEssay($preTest, 2, 'Jelaskan singkat tantangan utama dalam pengelolaan kelas.', 40, $admin);

        $this->ensureMultipleChoice($postTest, 1, 'Asesmen formatif berfungsi untuk...', [
            ['label' => 'Memantau kemajuan belajar dan memberi umpan balik', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Menentukan peringkat akhir saja', 'value' => 'B', 'is_correct' => false],
            ['label' => 'Menggantikan seluruh pembelajaran', 'value' => 'C', 'is_correct' => false],
        ], 60, $admin);
        $this->ensureEssay($postTest, 2, 'Rancang satu strategi pengelolaan kelas yang dapat Anda terapkan (uraikan singkat).', 40, $admin);

        $this->ensureScale($survey, 1, 'Kualitas materi pelatihan', 50, $admin);
        $this->ensureScale($survey, 2, 'Keterampilan fasilitator dalam memandu sesi', 50, $admin);

        return [
            $class,
            $sessions,
            $taskDefinition,
            $classTaskId,
            ['pre_test' => $preTest, 'post_test' => $postTest, 'survey' => $survey],
        ];
    }

    private function ensureAssessment(Activity $activity, string $type, string $title, int $maxAttempts): Assessment
    {
        $assessment = Assessment::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => $title],
            [
                'type' => $type,
                'opens_at' => now()->subDays(21),
                'closes_at' => now()->subDays(12),
                'duration_minutes' => 30,
                'status' => 'published',
            ],
        );

        DB::table('assessment_settings')->updateOrInsert(
            ['assessment_id' => $assessment->id],
            [
                'max_attempts' => $maxAttempts,
                'duration_minutes' => 30,
                'opens_at' => $assessment->opens_at,
                'closes_at' => $assessment->closes_at,
                'show_explanations' => true,
                'auto_submit' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return $assessment;
    }

    /**
     * @param  array<int, array{label: string, value: string, is_correct: bool}>  $options
     */
    private function ensureMultipleChoice(Assessment $assessment, int $position, string $prompt, array $options, float $weight, User $actor): void
    {
        $questionId = DB::table('assessment_questions')
            ->where('assessment_id', $assessment->id)
            ->where('position', $position)
            ->value('id');

        if (! $questionId) {
            $questionId = DB::table('assessment_questions')->insertGetId([
                'assessment_id' => $assessment->id,
                'type' => 'multiple_choice',
                'allow_multiple' => false,
                'prompt' => $prompt,
                'options' => json_encode(array_column($options, 'label')),
                'answer_key' => json_encode(array_column(array_filter($options, fn ($o) => $o['is_correct']), 'value')),
                'weight' => $weight,
                'position' => $position,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($options as $idx => $option) {
            DB::table('question_options')->updateOrInsert(
                ['question_id' => $questionId, 'value' => $option['value']],
                [
                    'label' => $option['label'],
                    'position' => $idx + 1,
                    'is_correct' => $option['is_correct'],
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function ensureEssay(Assessment $assessment, int $position, string $prompt, float $weight, User $actor): void
    {
        DB::table('assessment_questions')->updateOrInsert(
            ['assessment_id' => $assessment->id, 'position' => $position],
            [
                'type' => 'essay',
                'prompt' => $prompt,
                'weight' => $weight,
                'created_by' => $actor->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function ensureScale(Assessment $assessment, int $position, string $prompt, float $weight, User $actor): void
    {
        DB::table('assessment_questions')->updateOrInsert(
            ['assessment_id' => $assessment->id, 'position' => $position],
            [
                'type' => 'scale',
                'prompt' => $prompt,
                'options' => json_encode(['1', '2', '3', '4', '5']),
                'weight' => $weight,
                'created_by' => $actor->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<int, ClassSession>  $sessions
     * @param  array<string, Assessment>  $assessments
     * @return array<int, array{user: User, application: Application}>
     */
    private function createParticipants(
        array $users,
        Activity $activity,
        ActivityClass $class,
        array $sessions,
        TaskDefinition $taskDefinition,
        int $classTaskId,
        array $assessments,
    ): array {
        $ketua = $users['panitia.ketua@sipk.test'];
        $anggota = $users['panitia.anggota@sipk.test'];
        $keuangan = $users['panitia.keuangan@sipk.test'];
        $fasilitator = $users['fasilitator@sipk.test'];

        $manualParticipant = User::where('email', 'peserta@sipk.test')->first();
        $participantUsers = $manualParticipant
            ? collect([$manualParticipant])
            : User::query()
                ->whereExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('user_roles')
                        ->whereColumn('user_roles.user_id', 'users.id')
                        ->where('role', 'peserta');
                })
                ->orderBy('email')
                ->get();

        if ($participantUsers->isEmpty()) {
            throw new RuntimeException('CompletedActivitySeeder memerlukan minimal satu akun peserta.');
        }

        $preTest = $assessments['pre_test'];
        $postTest = $assessments['post_test'];
        $survey = $assessments['survey'];

        $result = [];

        foreach ($participantUsers as $index => $user) {
            $app = Application::updateOrCreate(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                [
                    'status' => 'passed',
                    'revision_note' => null,
                    'status_notes' => 'Peserta dinyatakan lulus kegiatan.',
                    'submitted_at' => now()->subDays(32),
                    'locked_at' => now()->subDays(22),
                    'registration_code' => 'REG-'.$activity->id.'-PASSED-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                ],
            );

            $this->ensureParticipantProfile($user, $app, $anggota);
            $this->ensureFinancialProfile($user, 'valid', $keuangan);

            DB::table('activity_class_members')->updateOrInsert(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                [
                    'activity_class_id' => $class->id,
                    'application_id' => $app->id,
                    'updated_at' => now(),
                    'created_at' => now()->subDays(22),
                ],
            );

            foreach ($sessions as $session) {
                DB::table('class_session_participants')->updateOrInsert(
                    ['class_session_id' => $session->id, 'user_id' => $user->id],
                    [
                        'application_id' => $app->id,
                        'status' => 'active_participant',
                        'checked_in_at' => $session->starts_at,
                        'updated_at' => now(),
                        'created_at' => $session->starts_at,
                    ],
                );

                DB::table('attendance_records')->updateOrInsert(
                    ['class_session_id' => $session->id, 'user_id' => $user->id],
                    [
                        'checked_in_at' => $session->starts_at,
                        'validated_at' => $session->starts_at->copy()->addMinutes(15),
                        'validated_by' => $fasilitator->id,
                        'status' => 'present',
                        'validation_status' => 'validated',
                        'source' => 'qr',
                        'method' => 'qr',
                        'created_at' => $session->starts_at,
                        'updated_at' => $session->starts_at->copy()->addMinutes(15),
                    ],
                );

                DB::table('session_attendees')->updateOrInsert(
                    ['class_session_id' => $session->id, 'user_id' => $user->id, 'attendee_type' => 'peserta'],
                    [
                        'status' => 'present',
                        'note' => null,
                        'recorded_by' => $ketua->id,
                        'recorded_at' => $session->starts_at,
                        'created_at' => $session->starts_at,
                        'updated_at' => $session->starts_at,
                    ],
                );
            }

            $preScore = 80 + $index;
            $postScore = 86 + $index;
            $taskScore = 88 + $index;
            $finalScore = round(($preScore * 20 + $postScore * 40 + $taskScore * 40) / 100, 2);

            EvaluationTask::updateOrCreate(
                ['assessment_id' => $preTest->id, 'user_id' => $user->id],
                [
                    'activity_id' => $activity->id,
                    'application_id' => $app->id,
                    'activity_class_id' => $class->id,
                    'class_session_id' => $sessions[0]->id,
                    'evaluation_type' => 'assessment',
                    'attempt_number' => 1,
                    'status' => 'graded',
                    'score' => $preScore,
                    'started_at' => now()->subDays(20)->setTime(7, 30),
                    'submitted_at' => now()->subDays(20)->setTime(8, 15),
                    'graded_at' => now()->subDays(20)->setTime(9, 0),
                    'graded_by' => $fasilitator->id,
                    'finalized_at' => now()->subDays(20)->setTime(9, 0),
                    'created_at' => now()->subDays(20),
                    'updated_at' => now()->subDays(20),
                ],
            );

            EvaluationTask::updateOrCreate(
                ['assessment_id' => $postTest->id, 'user_id' => $user->id],
                [
                    'activity_id' => $activity->id,
                    'application_id' => $app->id,
                    'activity_class_id' => $class->id,
                    'class_session_id' => $sessions[2]->id,
                    'evaluation_type' => 'assessment',
                    'attempt_number' => 1,
                    'status' => 'graded',
                    'score' => $postScore,
                    'started_at' => now()->subDays(18)->setTime(11, 0),
                    'submitted_at' => now()->subDays(18)->setTime(11, 30),
                    'graded_at' => now()->subDays(18)->setTime(12, 0),
                    'graded_by' => $fasilitator->id,
                    'finalized_at' => now()->subDays(18)->setTime(12, 0),
                    'created_at' => now()->subDays(18),
                    'updated_at' => now()->subDays(18),
                ],
            );

            EvaluationTask::updateOrCreate(
                ['user_id' => $user->id, 'task_definition_id' => $taskDefinition->id, 'task_id' => $classTaskId],
                [
                    'activity_id' => $activity->id,
                    'application_id' => $app->id,
                    'activity_class_id' => $class->id,
                    'class_session_id' => $sessions[0]->id,
                    'evaluation_type' => 'task',
                    'task_type' => 'task',
                    'title' => 'Rancangan Modul Pengelolaan Kelas',
                    'attempt_number' => 1,
                    'status' => 'graded',
                    'score' => $taskScore,
                    'feedback' => 'Rancangan modul lengkap dan relevan.',
                    'started_at' => now()->subDays(19)->setTime(13, 0),
                    'submitted_at' => now()->subDays(18)->setTime(20, 0),
                    'graded_at' => now()->subDays(16)->setTime(10, 0),
                    'graded_by' => $fasilitator->id,
                    'finalized_at' => now()->subDays(16)->setTime(10, 0),
                    'created_at' => now()->subDays(19),
                    'updated_at' => now()->subDays(16),
                ],
            );

            DB::table('survey_completions')->updateOrInsert(
                ['assessment_id' => $survey->id, 'user_id' => $user->id],
                [
                    'activity_id' => $activity->id,
                    'completed_at' => now()->subDays(15)->setTime(9, 0),
                    'created_at' => now()->subDays(15),
                    'updated_at' => now()->subDays(15),
                ],
            );

            $reasons = [];
            $snapshot = [
                'captured_at' => now()->subDays(12)->toIso8601String(),
                'attendance_pct' => 100,
                'pre_test_score' => $preScore,
                'post_test_score' => $postScore,
                'task_average' => $taskScore,
                'final_score' => $finalScore,
                'weights' => ['pretest' => 20, 'posttest' => 40, 'task' => 40],
                'minimum_attendance' => 80,
                'passing_score' => 70,
                'system_recommendation' => 'passed',
                'recommendation_reasons' => $reasons,
                'decided_result' => 'passed',
                'is_override' => false,
                'override_reason' => null,
            ];

            GraduationResult::updateOrInsert(
                ['application_id' => $app->id],
                [
                    'activity_id' => $activity->id,
                    'attendance_pct' => 100,
                    'pre_test_score' => $preScore,
                    'post_test_score' => $postScore,
                    'task_average' => $taskScore,
                    'pre_test_weight' => 20,
                    'post_test_weight' => 40,
                    'task_weight' => 40,
                    'final_score' => $finalScore,
                    'result' => 'passed',
                    'reason' => 'Memenuhi batas kehadiran dan nilai akhir.',
                    'decided_by' => $ketua->id,
                    'decided_at' => now()->subDays(12),
                    'finalized_at' => now()->subDays(11),
                    'finalized_by' => $ketua->id,
                    'locked' => true,
                    'previous_application_status' => 'active_participant',
                    'system_recommendation' => 'passed',
                    'recommendation_reasons' => json_encode($reasons),
                    'is_override' => false,
                    'override_reason' => null,
                    'min_attendance_snapshot' => 80,
                    'passing_score_snapshot' => 70,
                    'calculation_snapshot' => json_encode($snapshot),
                    'created_at' => now()->subDays(12),
                    'updated_at' => now()->subDays(11),
                ],
            );

            $result[] = ['user' => $user, 'application' => $app->fresh()];
        }

        return $result;
    }

    private function ensureParticipantProfile(User $user, Application $application, User $verifier): void
    {
        $nik = '32730101'.str_pad((string) (abs(crc32($user->email)) % 100000000), 8, '0', STR_PAD_LEFT);
        $account = '1234'.str_pad((string) (abs(crc32($user->email)) % 100000000), 8, '0', STR_PAD_LEFT);
        $npwp = '09'.str_pad((string) (abs(crc32($user->email.'-npwp')) % 10000000000000), 13, '0', STR_PAD_LEFT);

        DB::table('application_profiles')->updateOrInsert(
            ['application_id' => $application->id],
            [
                'name' => $user->name,
                'nik_encrypted' => Crypt::encryptString($nik),
                'nik_hash' => hash('sha256', $nik),
                'asn_status' => 'PNS',
                'grade' => 'III/b',
                'school' => 'SDN 01 Bandung',
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'account_encrypted' => Crypt::encryptString($account),
                'account_masked' => FinancialProfile::mask($account),
                'tax_id_encrypted' => Crypt::encryptString($npwp),
                'tax_id_masked' => FinancialProfile::mask($npwp),
                'updated_at' => now(),
                'created_at' => now()->subDays(32),
            ],
        );

        if (! DB::table('gtk_profiles')->where('user_id', $user->id)->exists()) {
            DB::table('gtk_profiles')->insert([
                'user_id' => $user->id,
                'name' => $user->name,
                'nuptk' => 'NUPTK'.str_pad((string) (abs(crc32($user->email)) % 100000000), 12, '0', STR_PAD_LEFT),
                'nip' => null,
                'employment_status' => 'PNS',
                'rank_grade' => 'III/b',
                'school_id' => DB::table('schools')->where('code', 'SDN-01-BDG')->value('id'),
                'code' => 'GTK-'.strtoupper(substr(hash('sha256', $user->email), 0, 10)),
                'status' => 'active',
                'valid_from' => now()->subYear()->toDateString(),
                'valid_until' => now()->addYear()->toDateString(),
                'nik_encrypted' => Crypt::encryptString($nik),
                'updated_at' => now(),
                'created_at' => now()->subDays(32),
            ]);
        }

        $docPath = 'applications/'.$application->id.'/surat-tugas.pdf';
        $meta = $this->storePdf($docPath, $this->simpleHtml(
            'Surat Tugas Peserta',
            'Surat tugas untuk '.$user->name.' mengikuti '.self::ACTIVITY_TITLE.'.'
        ));

        DB::table('application_documents')->updateOrInsert(
            ['application_id' => $application->id, 'type' => 'Surat Tugas'],
            [
                'path' => $docPath,
                'mime' => 'application/pdf',
                'size' => $meta['size'],
                'sha256' => $meta['sha256'],
                'status' => 'verified',
                'verification_status' => 'valid',
                'review_note' => 'Surat tugas valid.',
                'verified_by' => $verifier->id,
                'verified_at' => now()->subDays(22),
                'updated_at' => now()->subDays(22),
                'created_at' => now()->subDays(32),
            ],
        );
    }

    private function ensureFinancialProfile(User $user, string $verificationStatus, User $verifier, string $recipientType = 'peserta'): void
    {
        $account = '1234'.str_pad((string) (abs(crc32($user->email)) % 100000000), 8, '0', STR_PAD_LEFT);
        $npwp = '09'.str_pad((string) (abs(crc32($user->email.'-npwp')) % 10000000000000), 13, '0', STR_PAD_LEFT);

        if (! DB::table('financial_profiles')->where('user_id', $user->id)->exists()) {
            DB::table('financial_profiles')->insert([
                'user_id' => $user->id,
                'recipient_type' => $recipientType,
                'recipient_tax_status' => 'non_asn_npwp',
                'bank_name' => 'Bank Jabar Banten',
                'account_number_encrypted' => Crypt::encryptString($account),
                'account_number_masked' => FinancialProfile::mask($account),
                'account_holder' => $user->name,
                'npwp_encrypted' => Crypt::encryptString($npwp),
                'npwp_masked' => FinancialProfile::mask($npwp),
                'verification_status' => $verificationStatus,
                'verification_note' => $verificationStatus === 'valid' ? 'Data rekening dan NPWP valid.' : null,
                'verified_by' => $verificationStatus === 'valid' ? $verifier->id : null,
                'verified_at' => $verificationStatus === 'valid' ? now()->subDays(23) : null,
                'updated_by' => $verifier->id,
                'updated_at' => now()->subDays(23),
                'created_at' => now()->subDays(23),
            ]);
        }
    }

    /**
     * Anggaran, komitmen, klaim peserta, dan daftar nominatif yang sudah dibayar.
     *
     * @param  array<string, User>  $users
     * @param  array<int, array{user: User, application: Application}>  $participants
     */
    private function createFinance(array $users, Activity $activity, array $participants): void
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];
        $keuangan = $users['panitia.keuangan@sipk.test'];
        $fasilitator = $users['fasilitator@sipk.test'];

        $this->ensureFinancialProfile($fasilitator, 'valid', $keuangan, 'fasilitator');

        $budgetLines = [
            ['524111', 'Belanja Perjalanan Dinas Peserta', 'transport', 20000000, 1735000],
            ['524113', 'Belanja Uang Harian', 'uang_harian', 15000000, 1800000],
            ['CONTOH-AKOMODASI', 'Belanja Akomodasi Peserta (contoh lokal)', 'akomodasi', 5000000, 1800000],
            ['524119', 'Belanja Honorarium Narasumber', 'honor_fasilitator', 10000000, 1800000],
        ];

        $lineIds = [];
        foreach ($budgetLines as [$accountCode, $description, $component, $ceiling, $realized]) {
            DB::table('budget_lines')->updateOrInsert(
                ['activity_id' => $activity->id, 'account_code' => $accountCode],
                [
                    'description' => $description,
                    'account_name' => $description,
                    'component_type' => $component,
                    'ceiling' => $ceiling,
                    'committed' => 0,
                    'realized' => $realized,
                    'locked' => true,
                    'created_by' => $admin->id,
                    'updated_by' => $keuangan->id,
                    'updated_at' => now()->subDays(5),
                    'created_at' => now()->subDays(34),
                ],
            );
            $lineIds[$component] = (int) DB::table('budget_lines')
                ->where('activity_id', $activity->id)
                ->where('account_code', $accountCode)
                ->value('id');
        }

        DB::table('budget_commitments')->updateOrInsert(
            [
                'activity_id' => $activity->id,
                'budget_line_id' => $lineIds['uang_harian'],
                'component_type' => 'uang_harian',
            ],
            [
                'amount' => 1800000,
                'status' => 'committed',
                'calculation_breakdown' => json_encode(['peserta' => count($participants), 'hari' => 3]),
                'note' => 'Komitmen uang harian peserta yang telah ditetapkan.',
                'committed_by' => $keuangan->id,
                'committed_at' => now()->subDays(22),
                'created_at' => now()->subDays(22),
                'updated_at' => now()->subDays(22),
            ],
        );

        $proofPath = 'finance/payment-proofs/'.$activity->id.'/nominatif.pdf';
        $proofMeta = $this->storePdf($proofPath, $this->simpleHtml(
            'Bukti Pembayaran Daftar Nominatif',
            'Bukti pembayaran nominatif kegiatan '.self::ACTIVITY_TITLE.'. Referensi: SP2D-SEED-001.'
        ));

        $claimProofPath = 'finance/payment-proofs/'.$activity->id.'/klaim-1.pdf';
        $claimProofMeta = $this->storePdf($claimProofPath, $this->simpleHtml(
            'Bukti Pembayaran Klaim Transport',
            'Bukti transfer klaim transport peserta kegiatan '.self::ACTIVITY_TITLE.'.'
        ));

        $claimant = $participants[0]['user'];
        $claimId = (int) DB::table('financial_claims')->insertGetId([
            'activity_id' => $activity->id,
            'user_id' => $claimant->id,
            'amount' => 750000,
            'gross_amount' => 750000,
            'tax_amount' => 15000,
            'net_amount' => 735000,
            'status' => 'paid',
            'note' => 'Klaim transport darat peserta.',
            'revision_note' => null,
            'reviewed_by' => $keuangan->id,
            'locked_at' => now()->subDays(5),
            'routes' => json_encode([['from' => 'Kabupaten Bandung', 'to' => 'Kota Bandung']]),
            'receipts' => json_encode([['amount' => 750000, 'note' => 'Tiket transport']]),
            'payment_proof_path' => $claimProofPath,
            'payment_proof_name' => 'bukti-transfer-klaim.pdf',
            'payment_reference' => 'TRF-SEED-001',
            'created_at' => now()->subDays(9),
            'updated_at' => now()->subDays(5),
        ]);

        DB::table('financial_claim_receipts')->insert([
            'claim_id' => $claimId,
            'route_index' => 0,
            'route_from' => 'Kabupaten Bandung',
            'route_to' => 'Kota Bandung',
            'amount' => 750000,
            'path' => $claimProofPath,
            'original_name' => 'bukti-transfer-klaim.pdf',
            'mime' => 'application/pdf',
            'size' => $claimProofMeta['size'],
            'verification_status' => 'valid',
            'verification_note' => 'Bukti sesuai.',
            'verified_by' => $keuangan->id,
            'verified_at' => now()->subDays(8),
            'created_at' => now()->subDays(9),
            'updated_at' => now()->subDays(8),
        ]);

        foreach ([
            ['draft', 'verified', 'Klaim diverifikasi oleh Panitia Keuangan.'],
            ['verified', 'paid', 'Klaim dibayarkan dan bukti transfer tersedia.'],
        ] as $i => [$from, $to, $note]) {
            DB::table('financial_claim_histories')->insert([
                'claim_id' => $claimId,
                'actor_id' => $keuangan->id,
                'from_status' => $from,
                'to_status' => $to,
                'note' => $note,
                'before_values' => json_encode(['status' => $from]),
                'created_at' => now()->subDays(8 - $i * 3),
                'updated_at' => now()->subDays(8 - $i * 3),
            ]);
        }

        $rates = [];
        foreach (['uang_harian' => 150000, 'transport' => 250000, 'akomodasi' => 450000, 'honor_fasilitator' => 150000] as $component => $defaultRate) {
            $rateRow = DB::table('tariff_rates')
                ->where('component_type', $component)
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('region_scope', 'Kota Bandung')->orWhere('region_scope', 'Nasional'))
                ->orderByRaw('region_scope = ? DESC', ['Kota Bandung'])
                ->orderByDesc('id')
                ->first();

            $rates[$component] = [
                'id' => $rateRow?->id,
                'unit' => $rateRow?->unit ?? 'unit',
                'amount' => (float) ($rateRow?->amount ?? $defaultRate),
            ];
        }

        $days = max(1, $activity->starts_at->diffInDays($activity->ends_at) + 1);
        $items = [];
        $totalGross = 0.0;
        $totalTax = 0.0;
        $totalNet = 0.0;

        foreach ($participants as $participant) {
            $components = [
                [
                    'component_type' => 'uang_harian',
                    'quantity' => $days,
                    'unit' => $rates['uang_harian']['unit'],
                    'tariff_rate_id' => $rates['uang_harian']['id'],
                    'unit_rate' => $rates['uang_harian']['amount'],
                    'subtotal' => $days * $rates['uang_harian']['amount'],
                ],
                [
                    'component_type' => 'transport',
                    'quantity' => 1,
                    'unit' => $rates['transport']['unit'],
                    'tariff_rate_id' => $rates['transport']['id'],
                    'unit_rate' => $rates['transport']['amount'],
                    'subtotal' => $rates['transport']['amount'],
                ],
                [
                    'component_type' => 'akomodasi',
                    'quantity' => 1,
                    'unit' => $rates['akomodasi']['unit'],
                    'tariff_rate_id' => $rates['akomodasi']['id'],
                    'unit_rate' => $rates['akomodasi']['amount'],
                    'subtotal' => $rates['akomodasi']['amount'],
                ],
            ];
            $gross = array_sum(array_column($components, 'subtotal'));
            $tax = round($gross * 0.02, 2);
            $net = round($gross - $tax, 2);
            $totalGross += $gross;
            $totalTax += $tax;
            $totalNet += $net;

            $items[] = [
                'user_id' => $participant['user']->id,
                'application_id' => $participant['application']->id,
                'recipient_type' => 'peserta',
                'name' => $participant['user']->name,
                'components' => json_encode($components),
                'tax_pct' => 2.0,
                'gross_amount' => $gross,
                'tax_amount' => $tax,
                'net_amount' => $net,
                'status' => 'paid',
                'paid_at' => now()->subDays(5),
                'created_at' => now()->subDays(7),
                'updated_at' => now()->subDays(5),
            ];
        }

        $facilitatorJp = (float) DB::table('class_sessions')->where('activity_id', $activity->id)->sum('total_jp');
        $facilitatorGross = round($facilitatorJp * $rates['honor_fasilitator']['amount'], 2);
        $facilitatorTax = round($facilitatorGross * 0.02, 2);
        $facilitatorNet = round($facilitatorGross - $facilitatorTax, 2);
        $totalGross += $facilitatorGross;
        $totalTax += $facilitatorTax;
        $totalNet += $facilitatorNet;

        $items[] = [
            'user_id' => $fasilitator->id,
            'application_id' => null,
            'recipient_type' => 'fasilitator',
            'name' => $fasilitator->name,
            'components' => json_encode([[
                'component_type' => 'honor_fasilitator',
                'quantity' => $facilitatorJp,
                'unit' => $rates['honor_fasilitator']['unit'],
                'tariff_rate_id' => $rates['honor_fasilitator']['id'],
                'unit_rate' => $rates['honor_fasilitator']['amount'],
                'subtotal' => $facilitatorGross,
            ]]),
            'tax_pct' => 2.0,
            'gross_amount' => $facilitatorGross,
            'tax_amount' => $facilitatorTax,
            'net_amount' => $facilitatorNet,
            'status' => 'paid',
            'paid_at' => now()->subDays(5),
            'created_at' => now()->subDays(7),
            'updated_at' => now()->subDays(5),
        ];

        $listId = (int) DB::table('nominative_lists')->insertGetId([
            'activity_id' => $activity->id,
            'budget_line_id' => $lineIds['uang_harian'],
            'status' => 'paid',
            'total_gross' => $totalGross,
            'total_tax' => $totalTax,
            'total_net' => $totalNet,
            'note' => 'Daftar nominatif peserta dan honorarium narasumber.',
            'warnings' => json_encode([]),
            'calculation_snapshot' => json_encode([
                'generated_at' => now()->subDays(7)->toIso8601String(),
                'fiscal_year' => $activity->fiscal_year,
                'mak_code' => $activity->mak_code,
                'participant_count' => count($participants),
                'tax_note' => 'Tarif pajak 2% sesuai aturan aktif.',
                'warnings' => [],
            ]),
            'created_by' => $keuangan->id,
            'verified_by' => $keuangan->id,
            'verified_at' => now()->subDays(7),
            'paid_by' => $keuangan->id,
            'paid_at' => now()->subDays(5),
            'locked_at' => now()->subDays(5),
            'payment_proof_path' => $proofPath,
            'payment_proof_name' => 'bukti-pembayaran-nominatif.pdf',
            'payment_reference' => 'SP2D-SEED-001',
            'created_at' => now()->subDays(7),
            'updated_at' => now()->subDays(5),
        ]);

        foreach ($items as $item) {
            $item['list_id'] = $listId;
            DB::table('nominative_items')->insert($item);
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<int, ClassSession>  $sessions
     */
    private function createMinutes(array $users, Activity $activity, array $sessions): void
    {
        $ketua = $users['panitia.ketua@sipk.test'];
        $pj = $users['panitia.pj@sipk.test'];
        $anggota = $users['panitia.anggota@sipk.test'];

        $minutes = [
            [
                'class_session_id' => $sessions[0]->id,
                'type' => 'notula',
                'title' => 'Notula Sesi 1: Pengelolaan Kelas yang Efektif',
                'content' => 'Sesi membahas prinsip pengelolaan kelas, kesepakatan kelas, dan strategi pencegahan gangguan belajar.',
                'signed_at' => now()->subDays(20)->setTime(12, 30),
                'created_by' => $ketua->id,
                'created_at' => now()->subDays(20)->setTime(12, 15),
            ],
            [
                'class_session_id' => $sessions[1]->id,
                'type' => 'notula',
                'title' => 'Notula Sesi 2: Asesmen Formatif dalam Pembelajaran',
                'content' => 'Sesi membahas teknik asesmen formatif, umpan balik, dan pemanfaatan hasil asesmen untuk perbaikan pembelajaran.',
                'signed_at' => now()->subDays(19)->setTime(12, 30),
                'created_by' => $ketua->id,
                'created_at' => now()->subDays(19)->setTime(12, 15),
            ],
            [
                'class_session_id' => null,
                'type' => 'berita_acara',
                'title' => 'Berita Acara Pelaksanaan Kegiatan',
                'content' => 'Kegiatan '.self::ACTIVITY_TITLE.' dilaksanakan pada '.$activity->starts_at->format('d-m-Y').' s.d. '.$activity->ends_at->format('d-m-Y').' di '.$activity->location.' dan berjalan lancar.',
                'signed_at' => now()->subDays(17)->setTime(14, 0),
                'created_by' => $ketua->id,
                'created_at' => now()->subDays(17)->setTime(13, 30),
            ],
        ];

        foreach ($minutes as $minute) {
            DB::table('activity_minutes')->insert(array_merge($minute, [
                'activity_id' => $activity->id,
                'signed_by' => $pj->id,
                'file_path' => null,
                'original_name' => null,
                'mime' => null,
                'size' => 0,
                'sha256' => null,
                'updated_at' => $minute['signed_at'],
            ]));
        }

        foreach ($sessions as $session) {
            foreach ([
                [$ketua, 'panitia'],
                [$anggota, 'panitia'],
                [$users['fasilitator@sipk.test'], 'narasumber'],
            ] as [$attendee, $type]) {
                DB::table('session_attendees')->updateOrInsert(
                    ['class_session_id' => $session->id, 'user_id' => $attendee->id, 'attendee_type' => $type],
                    [
                        'status' => 'present',
                        'note' => null,
                        'recorded_by' => $ketua->id,
                        'recorded_at' => $session->starts_at,
                        'created_at' => $session->starts_at,
                        'updated_at' => $session->starts_at,
                    ],
                );
            }
        }
    }

    /**
     * Surat resmi (semua template) dan sertifikat peserta yang sudah ditandatangani
     * secara elektronik serta didistribusikan, lalu RTL peserta.
     *
     * @param  array<string, User>  $users
     * @param  array<int, array{user: User, application: Application}>  $participants
     */
    private function createOfficialDocuments(array $users, Activity $activity, array $participants): void
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $pimpinan = $users['pimpinan@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];
        $fasilitator = $users['fasilitator@sipk.test'];
        $service = app(OfficialDocumentService::class);
        $signing = app(TteSigningService::class);

        $first = $participants[0];

        $letters = [
            [
                'type' => 'surat_pemanggilan',
                'user_id' => $first['user']->id,
                'application_id' => $first['application']->id,
                'values' => [
                    'subject' => 'Surat Pemanggilan Peserta',
                    'notes' => 'Peserta wajib hadir tepat waktu dan membawa surat tugas kepala sekolah.',
                ],
            ],
            [
                'type' => 'surat_tugas',
                'user_id' => $ketua->id,
                'application_id' => null,
                'values' => [
                    'subject' => 'Surat Tugas Panitia',
                    'notes' => 'Surat tugas sebagai Ketua Panitia kegiatan.',
                ],
            ],
            [
                'type' => 'surat_undangan',
                'user_id' => $fasilitator->id,
                'application_id' => null,
                'values' => [
                    'subject' => 'Surat Undangan Narasumber',
                    'notes' => 'Undangan menghadiri dan memandu kegiatan sebagai narasumber.',
                ],
            ],
            [
                'type' => 'sk_panitia',
                'user_id' => $ketua->id,
                'application_id' => null,
                'values' => [
                    'subject' => 'SK Panitia Kegiatan',
                    'notes' => 'Keputusan penetapan Ketua Panitia kegiatan.',
                ],
            ],
            [
                'type' => 'surat_permohonan_narasumber',
                'user_id' => $fasilitator->id,
                'application_id' => null,
                'values' => [
                    'subject' => 'Permohonan Narasumber',
                    'notes' => 'Mohon kesediaan menjadi narasumber pada kegiatan.',
                ],
            ],
        ];
        foreach ([
            ['pj', 'Panitia Penanggung Jawab'],
            ['anggota', 'Panitia Anggota'],
            ['keuangan', 'Panitia Keuangan'],
        ] as [$position, $label]) {
            $letters[] = [
                'type' => 'surat_tugas',
                'user_id' => $users['panitia.'.$position.'@sipk.test']->id,
                'application_id' => null,
                'values' => [
                    'subject' => 'Surat Tugas '.$label,
                    'notes' => 'Surat tugas untuk '.$label.' pada kegiatan.',
                ],
            ];
        }

        foreach ($letters as $letter) {
            Auth::login($ketua);
            $doc = $service->create(
                $activity,
                $letter['type'],
                $letter['user_id'],
                $letter['values'],
                $letter['application_id'],
            );
            $id = (int) $doc->id;

            DB::table('tte_documents')->where('id', $id)->update([
                'review_status' => 'approved',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDays(7),
                'review_note' => 'Lengkap dan sesuai template.',
                'paraf_by' => $admin->id,
                'paraf_at' => now()->subDays(7),
                'paraf_note' => 'Diparaf untuk diajukan TTE.',
                'updated_at' => now(),
            ]);

            DB::table('tte_documents')->where('id', $id)->update([
                'tte_status' => 'pending_tte',
                'submitted_by' => $ketua->id,
                'submitted_at' => now()->subDays(6),
                'locked_at' => now()->subDays(6),
                'render_status' => 'queued',
                'updated_at' => now(),
            ]);

            $service->renderAndStore($id);

            Auth::login($pimpinan);
            $signed = $signing->signDocument($id, 'seed-passphrase', 'fake');
            if (! $signed['success']) {
                throw new RuntimeException('Gagal menandatangani dokumen '.$letter['type'].': '.($signed['error'] ?? 'unknown'));
            }

            DB::table('tte_documents')->where('id', $id)->update([
                'distributed_at' => now()->subDays(5),
                'distribution_note' => 'Didistribusikan kepada penerima.',
                'classification_code' => '005',
                'updated_at' => now(),
            ]);
            DB::table('outgoing_mail_registers')->where('tte_document_id', $id)->update([
                'classification_code' => '005',
                'updated_at' => now(),
            ]);
        }

        foreach ($participants as $participant) {
            Auth::login($ketua);
            $doc = $service->createCertificate($activity, $participant['application'], $ketua->id);
            $id = (int) $doc->id;

            $service->renderAndStore($id);

            Auth::login($pimpinan);
            $signed = $signing->signDocument($id, 'seed-passphrase', 'fake');
            if (! $signed['success']) {
                throw new RuntimeException('Gagal menandatangani sertifikat: '.($signed['error'] ?? 'unknown'));
            }

            DB::table('tte_documents')->where('id', $id)->update([
                'distributed_at' => now()->subDays(4),
                'distribution_note' => 'Sertifikat diterbitkan untuk peserta.',
                'classification_code' => '005',
                'updated_at' => now(),
            ]);
        }

        Auth::logout();
        $this->seedRtl($users, $activity, $participants);
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<int, array{user: User, application: Application}>  $participants
     */
    private function seedRtl(array $users, Activity $activity, array $participants): void
    {
        $fasilitator = $users['fasilitator@sipk.test'];

        foreach ($participants as $index => $participant) {
            $report = EvaluationTask::where('user_id', $participant['user']->id)
                ->where('activity_id', $activity->id)
                ->where('task_type', 'rtl')
                ->first();

            if (! $report) {
                continue;
            }

            $graded = $index === 0;

            $report->update([
                'title' => 'Rencana Tindak Lanjut: Penerapan Pengelolaan Kelas',
                'plan_text' => 'Menerapkan strategi pengelolaan kelas dan asesmen formatif di sekolah.',
                'implementation_text' => 'Diterapkan pada pembelajaran mingguan bersama rekan guru.',
                'result_text' => 'Peserta didik lebih aktif dan asesmen lebih terukur.',
                'status' => $graded ? 'graded' : 'submitted',
                'submitted_at' => now()->subDays(3),
                'is_late' => false,
                'score' => $graded ? 92 : null,
                'feedback' => $graded ? 'RTL lengkap dan relevan.' : null,
                'graded_by' => $graded ? $fasilitator->id : null,
                'graded_at' => $graded ? now()->subDays(2) : null,
                'finalized_at' => $graded ? now()->subDays(2) : null,
                'application_id' => $participant['application']->id,
                'activity_class_id' => DB::table('activity_class_members')
                    ->where('activity_id', $activity->id)
                    ->where('user_id', $participant['user']->id)
                    ->value('activity_class_id'),
            ]);
        }
    }

    /**
     * Laporan akhir, pengesahan SPJ, dan penutupan kegiatan (completed).
     *
     * @param  array<string, User>  $users
     */
    private function finalize(array $users, Activity $activity): void
    {
        $ketua = $users['panitia.ketua@sipk.test'];
        $pj = $users['panitia.pj@sipk.test'];
        $pimpinan = $users['pimpinan@sipk.test'];

        Auth::login($ketua);
        $path = app(ArchiveService::class)->generateFinalReport($activity->fresh());
        Auth::logout();

        $activity->update([
            'final_report_path' => $path,
            'final_report_status' => 'approved',
            'final_report_submitted_at' => now()->subDays(6),
            'final_report_internal_approved_at' => now()->subDays(5),
            'final_report_internal_approved_by' => $pj->id,
            'final_report_internal_note' => 'Laporan akhir telah diperiksa dan disetujui secara internal.',
            'final_report_approved_at' => now()->subDays(4),
            'final_report_approved_by' => $pimpinan->id,
            'final_report_note' => 'Laporan akhir disahkan.',
            'spj_approved_at' => now()->subDays(3),
            'spj_approved_by' => $pimpinan->id,
        ]);

        $this->addHistory($activity, $ketua->id, 'graduation_finalized', 'Kelulusan peserta difinalkan.', now()->subDays(11));
        $this->addHistory($activity, $ketua->id, 'final_report_submitted', 'Laporan akhir diajukan oleh Ketua Panitia.', now()->subDays(6));
        $this->addHistory($activity, $pj->id, 'final_report_internally_approved', 'Laporan akhir disetujui internal oleh PJ.', now()->subDays(5));
        $this->addHistory($activity, $pimpinan->id, 'final_report_approved', 'Laporan akhir disahkan Pimpinan.', now()->subDays(4));
        $this->addHistory($activity, $pimpinan->id, 'spj_approved', 'SPJ kegiatan disahkan Pimpinan.', now()->subDays(3));
        $this->addHistory($activity, $ketua->id, 'completed', 'Kegiatan ditutup (selesai).', now()->subDays(2));
    }
}
