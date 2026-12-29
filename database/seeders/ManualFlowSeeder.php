<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\TaskDefinition;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Profil seed `manual`: satu kegiatan siap uji manual alur 8 tahap dan satu
 * akun per peran/posisi (11 akun @sipk.test). Hanya berjalan di local/testing.
 * Semua akun memakai kata sandi SEED_DEFAULT_PASSWORD.
 */
class ManualFlowSeeder extends Seeder
{
    /**
     * @var array<int, array{email: string, name: string, roles: array<int, string>, leadership_position?: string|null}>
     */
    private const ACCOUNTS = [
        ['email' => 'super.admin@sipk.test', 'name' => 'Super Admin', 'roles' => ['super_admin']],
        ['email' => 'admin.bgtk@sipk.test', 'name' => 'Admin BGTK', 'roles' => ['admin_bgtk']],
        ['email' => 'pimpinan@sipk.test', 'name' => 'Pimpinan Balai', 'roles' => ['pimpinan'], 'leadership_position' => 'kasubbag'],
        ['email' => 'panitia.pj@sipk.test', 'name' => 'Panitia Penanggung Jawab', 'roles' => ['panitia']],
        ['email' => 'panitia.ketua@sipk.test', 'name' => 'Panitia Ketua', 'roles' => ['panitia']],
        ['email' => 'panitia.anggota@sipk.test', 'name' => 'Panitia Anggota', 'roles' => ['panitia']],
        ['email' => 'panitia.keuangan@sipk.test', 'name' => 'Panitia Keuangan', 'roles' => ['panitia']],
        ['email' => 'fasilitator@sipk.test', 'name' => 'Fasilitator Pelatihan', 'roles' => ['fasilitator']],
        ['email' => 'peserta@sipk.test', 'name' => 'Peserta Uji Manual', 'roles' => ['peserta']],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $password = (string) config('sipk.seed.default_password', '');
        if ($password === '') {
            throw new RuntimeException(
                'SEED_DEFAULT_PASSWORD wajib diisi untuk menjalankan ManualFlowSeeder di local/testing. Lihat docs/SEEDING.md.'
            );
        }

        $passwordHash = Hash::make($password);
        $twoFaMaster = trim((string) config('sipk.seed.two_factor_secret', ''));
        if (! (bool) config('sipk.seed.seed_two_factor', true)) {
            $twoFaMaster = '';
        }

        $this->call(ReferenceDataSeeder::class);
        $this->seedFoundation();

        $users = $this->seedAccounts($passwordHash, $twoFaMaster);

        $activity = $this->seedActivity($users['admin.bgtk@sipk.test']);
        $this->seedCommittees($users, $activity);
        $this->seedPlanningDocuments($users, $activity);
        $this->seedBudget($users['admin.bgtk@sipk.test'], $activity);
        $this->seedLearningContent($users, $activity);
        $this->call(CompletedActivitySeeder::class);
    }

    private function seedFoundation(): void
    {
        $today = today();

        if (! DB::table('regions')->where('code', '3273')->exists()) {
            DB::table('regions')->insert([
                'code' => '3273',
                'name' => 'Kota Bandung',
                'type' => 'city',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('schools')->updateOrInsert(
            ['code' => 'SDN-01-BDG'],
            [
                'name' => 'SDN 01 Bandung',
                'npsn' => '20219001',
                'region_id' => DB::table('regions')->where('code', '3273')->value('id'),
                'education_level_id' => DB::table('education_levels')->where('code', 'SD')->value('id'),
                'address' => 'Jl. Merdeka No. 1, Bandung',
                'status' => 'active',
                'is_active' => true,
                'valid_from' => $today->toDateString(),
                'valid_until' => $today->copy()->addYear()->toDateString(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        foreach ([
            ['uang_harian', 'Kota Bandung', 'OH', 150000],
            ['transport', 'Kota Bandung', 'OK', 250000],
            ['akomodasi', 'Kota Bandung', 'Malam', 450000],
            ['honor_fasilitator', 'Nasional', 'JP', 150000],
        ] as [$type, $regionScope, $unit, $amount]) {
            DB::table('tariff_rates')->updateOrInsert(
                ['component_type' => $type, 'region_scope' => $regionScope, 'effective_from' => $today->toDateString()],
                [
                    'unit' => $unit,
                    'amount' => $amount,
                    'effective_to' => $today->copy()->addYear()->toDateString(),
                    'is_active' => true,
                    'notes' => 'Data uji manual lokal; wajib disahkan Keuangan sebelum produksi.',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        foreach ([
            ['PPH21-NONASN-NPWP', 'PPh 21 Non-ASN ber-NPWP', 'non_asn_npwp', 2.0, '2'],
            ['PPH21-NONASN-NONNPWP', 'PPh 21 Non-ASN tanpa NPWP', 'non_asn_non_npwp', 2.2, '2.2'],
        ] as [$code, $name, $status, $rate, $data]) {
            DB::table('tax_rules')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $name,
                    'recipient_status' => $status,
                    'tax_type' => 'pph21',
                    'rate_pct' => $rate,
                    'effective_from' => $today->toDateString(),
                    'effective_to' => $today->copy()->addYear()->toDateString(),
                    'is_active' => true,
                    'data' => $data,
                    'status' => 'active',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        DB::table('tax_rules')->updateOrInsert(
            ['code' => 'PPH-21-2'],
            [
                'name' => 'Potongan Pajak 2%',
                'status' => 'active',
                'valid_from' => $today->subDays(30)->toDateString(),
                'valid_until' => $today->copy()->addYear()->toDateString(),
                'data' => '2',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('sbm_rates')->updateOrInsert(
            ['code' => 'SBM-TRANS-2026'],
            [
                'name' => 'Batas Transport Darat Harian',
                'status' => 'active',
                'valid_from' => $today->subDays(30)->toDateString(),
                'valid_until' => $today->copy()->addYear()->toDateString(),
                'data' => '2500000',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @return array<string, User>
     */
    private function seedAccounts(string $passwordHash, string $twoFaMaster): array
    {
        $users = [];

        foreach (self::ACCOUNTS as $index => $account) {
            $user = User::where('email', $account['email'])->first();

            if (! $user) {
                $user = new User;
                $user->forceFill([
                    'name' => $account['name'],
                    'email' => $account['email'],
                    'password' => $passwordHash,
                    'email_verified_at' => now(),
                    'phone' => '0812000'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'phone_verified_at' => now(),
                    'consent_at' => now(),
                    'is_active' => true,
                    'must_change_password' => false,
                    'otp_verified_at' => now(),
                    'gtk_check_verified_at' => now(),
                    'leadership_position' => $account['leadership_position'] ?? null,
                ]);
                $user->save();
            }

            foreach ($account['roles'] as $role) {
                $user->roles()->firstOrCreate(['role' => $role]);
            }

            if ($twoFaMaster !== '') {
                $user->forceFill([
                    'two_factor_secret' => Crypt::encrypt(DevDataSeeder::twoFactorSecretFor($twoFaMaster, $account['email'])),
                    'two_factor_recovery_codes' => Crypt::encrypt(json_encode($this->recoveryCodes())),
                    'two_factor_confirmed_at' => now(),
                ])->save();
            } else {
                $user->forceFill([
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                ])->save();
            }

            $users[$account['email']] = $user;
        }

        return $users;
    }

    /**
     * @return array<int, string>
     */
    private function recoveryCodes(): array
    {
        $codes = [];
        for ($i = 1; $i <= 8; $i++) {
            $codes[] = strtoupper(substr(hash('sha256', 'sipk-manual-recovery-'.$i), 0, 5).'-'.substr(hash('sha256', 'sipk-manual-recovery-b-'.$i), 0, 5));
        }

        return $codes;
    }

    private function seedActivity(User $admin): Activity
    {
        $today = today();
        $year = $today->year;
        $code = 'KEG-'.$year.'-001';

        $activity = Activity::where('code', $code)->first();
        if ($activity) {
            return $activity;
        }

        $activity = new Activity;
        $activity->fill([
            'code' => $code,
            'title' => 'Pelatihan Pembelajaran Mendalam Uji Manual',
            'type' => 'Pelatihan',
            'mode' => 'Luring',
            'description' => 'Kegiatan tunggal siap uji manual alur 8 tahap SIPK BGTK (data contoh lokal).',
            'location' => 'Aula BGTK Bandung',
            'level' => 'SD',
            'region' => 'Kota Bandung',
            'gtk_type' => 'Guru Kelas',
            'fiscal_year' => $year,
            'mak_code' => 'MAK-CONTOH-'.$year,
            'sinde_reference' => 'SINDE-CONTOH-'.$year,
            'registration_mode' => 'public',
            'starts_at' => $today->toDateString(),
            'ends_at' => $today->toDateString(),
            'rtl_due_date' => $today->copy()->addDays(14)->toDateString(),
            'registration_opens_at' => $today->toDateString(),
            'registration_closes_at' => $today->toDateString(),
            'claim_opens_at' => $today->copy()->startOfDay(),
            'claim_closes_at' => $today->copy()->addDays(14)->endOfDay(),
            'quota' => 30,
            'minimum_attendance' => 80,
            'passing_score' => 70,
            'status' => 'draft',
            'approval_status' => 'draft',
            'targets' => [[
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
            ]],
            'requirements' => [[
                'name' => 'Surat Tugas',
                'required' => true,
                'notes' => 'Wajib surat tugas kepala sekolah (contoh PDF).',
            ]],
            'required_documents' => ['Surat Tugas'],
            'created_by' => $admin->id,
        ]);
        $activity->save();

        return $activity;
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedCommittees(array $users, Activity $activity): void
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
     * Dokumen perencanaan wajib (KAK/TOR/RAB) agar draf seed siap diajukan.
     *
     * @param  array<string, User>  $users
     */
    private function seedPlanningDocuments(array $users, Activity $activity): void
    {
        $uploader = $users['admin.bgtk@sipk.test'];

        foreach ([
            ['kak', 'KAK Pelatihan Uji Manual', 'KAK-PELATIHAN-MANUAL.pdf'],
            ['tor', 'TOR Pelatihan Uji Manual', 'TOR-PELATIHAN-MANUAL.pdf'],
            ['rab', 'Draf RAB Pelatihan Uji Manual', 'RAB-PELATIHAN-MANUAL.pdf'],
        ] as [$category, $title, $fileName]) {
            $exists = DB::table('activity_documents')
                ->where('activity_id', $activity->id)
                ->where('category', $category)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('activity_documents')->insert([
                'activity_id' => $activity->id,
                'category' => $category,
                'title' => $title,
                'notes' => 'Dokumen contoh lokal untuk uji manual alur kegiatan.',
                'path' => 'activity-documents/'.$activity->id.'/seed-'.$category.'.pdf',
                'original_name' => $fileName,
                'mime' => 'application/pdf',
                'size' => 0,
                'sha256' => hash('sha256', $activity->code.'-'.$category),
                'uploaded_by' => $uploader->id,
                ...($category === 'kak' ? [
                    'review_status' => 'approved',
                    'reviewed_by' => DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', 'pj')->value('user_id'),
                    'reviewed_at' => now(),
                ] : []),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedBudget(User $admin, Activity $activity): void
    {
        $lines = [
            ['524111', 'Belanja Perjalanan Dinas Peserta', 'transport', 9000000],
            ['524113', 'Belanja Uang Harian', 'uang_harian', 6000000],
            ['524119', 'Belanja Honorarium Narasumber', 'honor_fasilitator', 2000000],
            // Kode akun sengaja placeholder lokal: kode akun resmi akomodasi menunggu Keuangan (D5).
            ['CONTOH-AKOMODASI', 'Belanja Akomodasi Peserta (contoh lokal)', 'akomodasi', 15000000],
        ];

        foreach ($lines as [$accountCode, $description, $component, $ceiling]) {
            DB::table('budget_lines')->updateOrInsert(
                ['activity_id' => $activity->id, 'account_code' => $accountCode],
                [
                    'description' => $description,
                    'account_name' => $description,
                    'component_type' => $component,
                    'ceiling' => $ceiling,
                    'created_by' => $admin->id,
                    'updated_by' => $admin->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedLearningContent(array $users, Activity $activity): void
    {
        $fasilitator = $users['fasilitator@sipk.test'];
        $ketua = $users['panitia.ketua@sipk.test'];

        $class = ActivityClass::firstOrCreate([
            'activity_id' => $activity->id,
            'name' => 'Kelas A',
        ]);

        $sessions = [];
        $today = today();
        foreach ([
            ['Sesi 1: Pengantar Pembelajaran Mendalam', '08:00:00', '10:00:00', 2],
            ['Sesi 2: Praktik Penyusunan Modul Ajar', '10:30:00', '12:30:00', 2],
            ['Sesi 3: Asesmen dan Refleksi', '13:00:00', '15:00:00', 2],
        ] as $index => [$title, $startTime, $endTime, $jp]) {
            $session = ClassSession::firstOrCreate(
                ['activity_id' => $activity->id, 'title' => $title],
                [
                    'activity_class_id' => $class->id,
                    'facilitator_id' => $fasilitator->id,
                    'starts_at' => $today->copy()->setTimeFromTimeString($startTime),
                    'ends_at' => $today->copy()->setTimeFromTimeString($endTime),
                    'total_jp' => $jp,
                    'qr_interval_seconds' => 30,
                    // Jendela QR lebar sepanjang hari seed agar presensi manual mudah diuji.
                    'qr_open_before_minutes' => 240,
                    'qr_open_after_minutes' => 240,
                    'qr_secret_encrypted' => 'sipk-manual-session-secret-'.($index + 1),
                    'min_attendance_pct' => 80,
                ],
            );

            DB::table('session_facilitators')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $fasilitator->id],
                ['updated_at' => now(), 'created_at' => now()],
            );

            $sessions[] = $session;
        }

        $session = $sessions[0];

        if (! DB::table('class_tasks')->where('class_session_id', $session->id)->where('title', 'Rancangan Modul Ajar')->exists()) {
            DB::table('class_tasks')->insert([
                'class_session_id' => $session->id,
                'title' => 'Rancangan Modul Ajar',
                'instructions' => 'Unggah rancangan modul ajar pembelajaran mendalam dalam format PDF.',
                'due_at' => now()->addDays(7)->setTime(23, 59),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        TaskDefinition::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => 'Rancangan Modul Ajar'],
            [
                'activity_class_id' => $class->id,
                'created_by' => $ketua->id,
                'instructions' => 'Unggah rancangan modul ajar pembelajaran mendalam dalam format PDF. Sertakan tujuan pembelajaran, aktivitas, dan asesmen.',
                'due_at' => now()->addDays(7)->setTime(23, 59),
                'grading_due_at' => now()->addDays(10)->setTime(23, 59),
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

        $preTest = $this->ensureAssessment($activity, 'pre_test', 'Pre-Test Pembelajaran Mendalam', 2);
        $postTest = $this->ensureAssessment($activity, 'post_test', 'Post-Test Pembelajaran Mendalam', 2);
        $survey = $this->ensureAssessment($activity, 'survey', 'Survei Kepuasan Peserta', 1);

        $this->ensureMultipleChoice($preTest, 1, 'Apa tujuan utama pembelajaran mendalam?', [
            ['label' => 'Pemahaman konsep yang bermakna dan penerapannya', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Hafalan cepat tanpa konteks', 'value' => 'B', 'is_correct' => false],
            ['label' => 'Latihan soal berulang', 'value' => 'C', 'is_correct' => false],
        ], 60);
        $this->ensureEssay($preTest, 2, 'Jelaskan singkat perbedaan pembelajaran mendalam dengan pembelajaran konvensional.', 40);

        $this->ensureMultipleChoice($postTest, 1, 'Langkah pertama merancang pembelajaran mendalam adalah...', [
            ['label' => 'Menetapkan tujuan pembelajaran dan asesmen', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Menyusun lembar kerja', 'value' => 'B', 'is_correct' => false],
            ['label' => 'Menentukan format nilai', 'value' => 'C', 'is_correct' => false],
        ], 60);
        $this->ensureEssay($postTest, 2, 'Rancang satu aktivitas pembelajaran mendalam untuk kelas Anda (uraikan singkat).', 40);

        $this->ensureScale($survey, 1, 'Kualitas materi pelatihan', 50);
        $this->ensureScale($survey, 2, 'Keterampilan fasilitator dalam memandu sesi', 50);
    }

    private function ensureAssessment(Activity $activity, string $type, string $title, int $maxAttempts): Assessment
    {
        $assessment = Assessment::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => $title],
            [
                'type' => $type,
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addDays(14),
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
    private function ensureMultipleChoice(Assessment $assessment, int $position, string $prompt, array $options, float $weight): void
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

    private function ensureEssay(Assessment $assessment, int $position, string $prompt, float $weight): void
    {
        DB::table('assessment_questions')->updateOrInsert(
            ['assessment_id' => $assessment->id, 'position' => $position],
            [
                'type' => 'essay',
                'prompt' => $prompt,
                'weight' => $weight,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function ensureScale(Assessment $assessment, int $position, string $prompt, float $weight): void
    {
        DB::table('assessment_questions')->updateOrInsert(
            ['assessment_id' => $assessment->id, 'position' => $position],
            [
                'type' => 'scale',
                'prompt' => $prompt,
                'options' => json_encode(['1', '2', '3', '4', '5']),
                'weight' => $weight,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
