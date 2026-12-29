<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\FinancialProfile;
use App\Models\TaskDefinition;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base32;
use RuntimeException;

/**
 * Data pengembangan untuk local/testing. Tidak pernah berjalan di production.
 * Semua akun memakai domain @sipk.test dan kata sandi dari SEED_DEFAULT_PASSWORD.
 */
class DevDataSeeder extends Seeder
{
    /**
     * @var array<int, array{email: string, name: string, roles: array<int, string>, leadership_position?: string|null}>
     */
    private const ACCOUNTS = [
        ['email' => 'super.admin@sipk.test', 'name' => 'Super Admin', 'roles' => ['super_admin']],
        ['email' => 'admin.bgtk@sipk.test', 'name' => 'Admin BGTK', 'roles' => ['admin_bgtk']],
        ['email' => 'pimpinan.kasubbag@sipk.test', 'name' => 'Kasubbag Kepegawaian', 'roles' => ['pimpinan'], 'leadership_position' => 'kasubbag'],
        ['email' => 'panitia.pj@sipk.test', 'name' => 'Panitia Penanggung Jawab', 'roles' => ['panitia']],
        ['email' => 'panitia.ketua@sipk.test', 'name' => 'Panitia Ketua', 'roles' => ['panitia']],
        ['email' => 'panitia.anggota@sipk.test', 'name' => 'Panitia Anggota', 'roles' => ['panitia']],
        ['email' => 'panitia.keuangan@sipk.test', 'name' => 'Panitia Keuangan', 'roles' => ['panitia']],
        ['email' => 'fasilitator.1@sipk.test', 'name' => 'Fasilitator Utama', 'roles' => ['fasilitator']],
        ['email' => 'fasilitator.2@sipk.test', 'name' => 'Fasilitator Pendamping', 'roles' => ['fasilitator']],
        ['email' => 'panitia.fasilitator@sipk.test', 'name' => 'Panitia dan Fasilitator', 'roles' => ['panitia', 'fasilitator']],
        ['email' => 'peserta@sipk.test', 'name' => 'Peserta Aktif', 'roles' => ['peserta']],
        ['email' => 'peserta.baru@sipk.test', 'name' => 'Peserta Baru', 'roles' => ['peserta']],
        ['email' => 'peserta.revisi@sipk.test', 'name' => 'Peserta Perlu Revisi', 'roles' => ['peserta']],
        ['email' => 'peserta.cadangan@sipk.test', 'name' => 'Peserta Cadangan', 'roles' => ['peserta']],
        ['email' => 'peserta.lulus@sipk.test', 'name' => 'Peserta Lulus', 'roles' => ['peserta']],
        ['email' => 'peserta.undur@sipk.test', 'name' => 'Peserta Mengundurkan Diri', 'roles' => ['peserta']],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $password = (string) config('sipk.seed.default_password', '');
        if ($password === '') {
            throw new RuntimeException(
                'SEED_DEFAULT_PASSWORD wajib diisi untuk menjalankan DevDataSeeder di local/testing. Lihat docs/SEEDING.md.'
            );
        }

        $passwordHash = Hash::make($password);
        $scale = (string) (config('sipk.seed.scale') ?: (app()->environment('testing') ? 'small' : 'full'));
        $activityTotal = $scale === 'full' ? 50 : 8;
        $massParticipantTotal = $scale === 'full' ? 2000 : 30;

        $twoFaMaster = trim((string) config('sipk.seed.two_factor_secret', ''));
        if (! (bool) config('sipk.seed.seed_two_factor', true)) {
            $twoFaMaster = '';
        }
        $twoFaSecret = '';

        $this->call(ReferenceDataSeeder::class);
        $this->seedFoundation();

        $users = $this->seedAccounts($password, $passwordHash, $twoFaMaster);

        $activities = $this->seedActivities($users, $activityTotal);
        $this->seedCommittees($users, $activities);
        $this->seedOpenActivityContent($users, $activities[0]);
        $this->seedCompletedActivityContent($users, $activities[5]);
        $this->seedAnnouncements($users);
        $this->seedMassParticipants($users, $activities[6], $massParticipantTotal, $passwordHash);
    }

    private function seedFoundation(): void
    {
        $today = today();

        $region = DB::table('regions')->where('code', '3273')->first();
        if (! $region) {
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
                    'notes' => 'Data pengembangan lokal; wajib disahkan sebelum produksi.',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        DB::table('tax_rules')->updateOrInsert(
            ['code' => 'PPH21-NONASN-NPWP'],
            [
                'name' => 'PPh 21 Non-ASN ber-NPWP',
                'recipient_status' => 'non_asn_npwp',
                'tax_type' => 'pph21',
                'rate_pct' => 2,
                'effective_from' => $today->toDateString(),
                'effective_to' => $today->copy()->addYear()->toDateString(),
                'is_active' => true,
                'data' => '2',
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('tax_rules')->updateOrInsert(
            ['code' => 'PPH21-NONASN-NONNPWP'],
            [
                'name' => 'PPh 21 Non-ASN tanpa NPWP',
                'recipient_status' => 'non_asn_non_npwp',
                'tax_type' => 'pph21',
                'rate_pct' => 2.2,
                'effective_from' => $today->toDateString(),
                'effective_to' => $today->copy()->addYear()->toDateString(),
                'is_active' => true,
                'data' => '2.2',
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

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
    private function seedAccounts(string $password, string $passwordHash, string $twoFaMaster): array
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
                    'two_factor_secret' => Crypt::encrypt(self::twoFactorSecretFor($twoFaMaster, $account['email'])),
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
     * Turunkan secret TOTP unik per akun dari SEED_2FA_SECRET agar antifraud
     * replay Fortify (berbasis hash secret) tidak saling mengunci antar akun.
     */
    public static function twoFactorSecretFor(string $masterSecret, string $email): string
    {
        $bytes = substr(hash_hmac('sha256', $email, $masterSecret, true), 0, 20);

        return Base32::encodeUpper($bytes);
    }

    /**
     * @return array<int, string>
     */
    private function recoveryCodes(): array
    {
        $codes = [];
        for ($i = 1; $i <= 8; $i++) {
            $codes[] = strtoupper(substr(hash('sha256', 'sipk-recovery-'.$i), 0, 5).'-'.substr(hash('sha256', 'sipk-recovery-b-'.$i), 0, 5));
        }

        return $codes;
    }

    /**
     * @param  array<string, User>  $users
     * @return array<int, Activity>
     */
    private function seedActivities(array $users, int $total): array
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $kasubbag = $users['pimpinan.kasubbag@sipk.test'];

        $specs = [
            [
                'code' => 'KEG-2026-001',
                'title' => 'Pelatihan Pembelajaran Mendalam SD',
                'type' => 'Pelatihan',
                'mode' => 'Luring',
                'description' => 'Pelatihan peningkatan kompetensi pedagogik guru SD se-wilayah layanan BGTK.',
                'location' => 'Aula BGTK Bandung',
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
                'starts_at' => now()->subDay()->toDateString(),
                'ends_at' => now()->addDays(5)->toDateString(),
                'rtl_due_date' => now()->addDays(20)->toDateString(),
                'registration_opens_at' => now()->subDays(7)->toDateString(),
                'registration_closes_at' => now()->addDays(14)->toDateString(),
                'quota' => 40,
                'status' => 'open',
                'approval_status' => 'approved',
                'approved_at' => now()->subDays(7),
                'approved_by' => $kasubbag->id,
            ],
            [
                'code' => 'KEG-2026-002',
                'title' => 'Workshop Numerasi SMP',
                'type' => 'Workshop',
                'mode' => 'Hybrid',
                'description' => 'Penguatan literasi dan numerasi jenjang SMP menunggu persetujuan pimpinan.',
                'location' => 'BGTK & Daring',
                'level' => 'SMP',
                'region' => 'Kabupaten Bandung',
                'gtk_type' => 'Guru Mapel',
                'starts_at' => now()->addDays(10)->toDateString(),
                'ends_at' => now()->addDays(13)->toDateString(),
                'rtl_due_date' => now()->addDays(25)->toDateString(),
                'registration_opens_at' => now()->addDay()->toDateString(),
                'registration_closes_at' => now()->addDays(8)->toDateString(),
                'quota' => 30,
                'status' => 'pending_approval',
                'approval_status' => 'pending_approval',
                'submitted_at' => now(),
            ],
            [
                'code' => 'KEG-2026-003',
                'title' => 'Pelatihan Kurikulum Berdiferensiasi SMA',
                'type' => 'Pelatihan',
                'mode' => 'Luring',
                'description' => 'Draf rencana pelatihan kurikulum berdiferensiasi jenjang SMA.',
                'location' => 'Aula BGTK Bandung',
                'level' => 'SMA',
                'region' => 'Kota Cimahi',
                'gtk_type' => 'Guru Mapel',
                'starts_at' => now()->addDays(21)->toDateString(),
                'ends_at' => now()->addDays(24)->toDateString(),
                'rtl_due_date' => now()->addDays(40)->toDateString(),
                'registration_opens_at' => now()->addDays(7)->toDateString(),
                'registration_closes_at' => now()->addDays(18)->toDateString(),
                'quota' => 35,
                'status' => 'draft',
                'approval_status' => 'draft',
            ],
            [
                'code' => 'KEG-2026-004',
                'title' => 'Seminar Literasi Digital Guru',
                'type' => 'Seminar',
                'mode' => 'Daring',
                'description' => 'Seminar literasi digital untuk penguatan pemanfaatan teknologi pembelajaran.',
                'location' => 'Daring',
                'level' => 'SD',
                'region' => 'Jawa Barat',
                'gtk_type' => 'Guru Kelas',
                'starts_at' => now()->addDays(3)->toDateString(),
                'ends_at' => now()->addDays(3)->toDateString(),
                'rtl_due_date' => now()->addDays(15)->toDateString(),
                'registration_opens_at' => now()->subDays(2)->toDateString(),
                'registration_closes_at' => now()->addDays(2)->toDateString(),
                'quota' => 100,
                'status' => 'approved',
                'approval_status' => 'approved',
                'approved_at' => now()->subDays(2),
                'approved_by' => $kasubbag->id,
            ],
            [
                'code' => 'KEG-2026-005',
                'title' => 'Pelatihan Asesmen Formatif',
                'type' => 'Pelatihan',
                'mode' => 'Luring',
                'description' => 'Pelatihan penyusunan asesmen formatif yang sedang berjalan.',
                'location' => 'Aula BGTK Bandung',
                'level' => 'SMP',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Mapel',
                'starts_at' => now()->subDays(5)->toDateString(),
                'ends_at' => now()->subDay()->toDateString(),
                'rtl_due_date' => now()->addDays(14)->toDateString(),
                'registration_opens_at' => now()->subDays(15)->toDateString(),
                'registration_closes_at' => now()->subDays(6)->toDateString(),
                'quota' => 30,
                'status' => 'ongoing',
                'approval_status' => 'approved',
                'approved_at' => now()->subDays(16),
                'approved_by' => $kasubbag->id,
            ],
            [
                'code' => 'KEG-2026-006',
                'title' => 'Pelatihan Pengelolaan Kelas',
                'type' => 'Pelatihan',
                'mode' => 'Luring',
                'description' => 'Pelatihan pengelolaan kelas yang sudah selesai dan difinalisasi.',
                'location' => 'Aula BGTK Bandung',
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
                'starts_at' => now()->subDays(20)->toDateString(),
                'ends_at' => now()->subDays(16)->toDateString(),
                'rtl_due_date' => now()->addDays(4)->toDateString(),
                'registration_opens_at' => now()->subDays(30)->toDateString(),
                'registration_closes_at' => now()->subDays(21)->toDateString(),
                'quota' => 30,
                'status' => 'completed',
                'approval_status' => 'approved',
                'approved_at' => now()->subDays(31),
                'approved_by' => $kasubbag->id,
                'completed_at' => now()->subDays(15),
            ],
            [
                'code' => 'KEG-2026-007',
                'title' => 'Kegiatan Layanan Massal GTK 2026',
                'type' => 'Pelatihan',
                'mode' => 'Hybrid',
                'description' => 'Kegiatan layanan massal untuk menguji daftar peserta berskala besar.',
                'location' => 'Aula BGTK Bandung',
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
                'starts_at' => now()->addDays(14)->toDateString(),
                'ends_at' => now()->addDays(17)->toDateString(),
                'rtl_due_date' => now()->addDays(34)->toDateString(),
                'registration_opens_at' => now()->subDays(10)->toDateString(),
                'registration_closes_at' => now()->addDays(10)->toDateString(),
                'quota' => 2500,
                'status' => 'open',
                'approval_status' => 'approved',
                'approved_at' => now()->subDays(10),
                'approved_by' => $kasubbag->id,
            ],
        ];

        $activities = [];

        foreach ($specs as $spec) {
            $activity = Activity::where('code', $spec['code'])->first();
            if (! $activity) {
                $activity = Activity::where('title', $spec['title'])->first();
            }

            if (! $activity) {
                $activity = new Activity;
                $activity->fill(array_merge([
                    'minimum_attendance' => 80,
                    'passing_score' => 70,
                    'required_documents' => ['Surat Tugas'],
                    'created_by' => $admin->id,
                ], $spec));
                $activity->save();
            }

            $activities[] = $activity;
        }

        $statuses = ['draft', 'pending_approval', 'approved', 'open', 'ongoing', 'completed'];
        for ($i = count($activities) + 1; $i <= $total; $i++) {
            $code = sprintf('KEG-2026-%03d', $i);
            $existing = Activity::where('code', $code)->first();
            if ($existing) {
                $activities[] = $existing;

                continue;
            }

            $status = $statuses[($i - 1) % count($statuses)];
            $approvalStatus = in_array($status, ['draft'], true) ? 'draft'
                : ($status === 'pending_approval' ? 'pending_approval' : 'approved');

            $activity = Activity::factory()->create([
                'code' => $code,
                'title' => 'Kegiatan Pengembangan GTK #'.$i,
                'type' => ['Pelatihan', 'Workshop', 'Seminar'][$i % 3],
                'mode' => ['Luring', 'Daring', 'Hybrid'][$i % 3],
                'status' => $status,
                'approval_status' => $approvalStatus,
                'starts_at' => now()->addDays(5 + ($i % 30))->toDateString(),
                'ends_at' => now()->addDays(7 + ($i % 30))->toDateString(),
                'registration_opens_at' => now()->subDays(5)->toDateString(),
                'registration_closes_at' => now()->addDays(4)->toDateString(),
                'created_by' => $admin->id,
                'approved_by' => $approvalStatus === 'approved' ? $kasubbag->id : null,
                'approved_at' => $approvalStatus === 'approved' ? now()->subDays(3) : null,
                'submitted_at' => $approvalStatus === 'draft' ? null : now()->subDays(4),
                'required_documents' => ['Surat Tugas'],
            ]);

            $activities[] = $activity;
        }

        return $activities;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<int, Activity>  $activities
     */
    private function seedCommittees(array $users, array $activities): void
    {
        $members = [
            [$users['panitia.pj@sipk.test'], 'pj'],
            [$users['panitia.ketua@sipk.test'], 'ketua'],
            [$users['panitia.anggota@sipk.test'], 'anggota'],
            [$users['panitia.keuangan@sipk.test'], 'keuangan'],
        ];

        foreach ($activities as $activity) {
            foreach ($members as [$user, $position]) {
                DB::table('activity_committees')->updateOrInsert(
                    ['activity_id' => $activity->id, 'user_id' => $user->id],
                    ['position' => $position, 'updated_at' => now(), 'created_at' => now()],
                );
            }

            $session = ClassSession::where('activity_id', $activity->id)->first();
            if (! $session && in_array($activity->status, ['open', 'ongoing'], true)) {
                $class = ActivityClass::firstOrCreate([
                    'activity_id' => $activity->id,
                    'name' => 'Kelas A',
                ]);

                ClassSession::firstOrCreate(
                    [
                        'activity_id' => $activity->id,
                        'title' => 'Sesi Pembuka: '.$activity->title,
                    ],
                    [
                        'activity_class_id' => $class->id,
                        'facilitator_id' => $users['fasilitator.1@sipk.test']->id,
                        'starts_at' => now()->subMinutes(10),
                        'ends_at' => now()->addHours(3),
                        'total_jp' => 4,
                        'qr_interval_seconds' => 30,
                        'qr_open_before_minutes' => 15,
                        'qr_open_after_minutes' => 15,
                        'qr_secret_encrypted' => 'sipk-session-secret-'.$activity->id,
                        'min_attendance_pct' => 80,
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedOpenActivityContent(array $users, Activity $activity): void
    {
        $admin = $users['admin.bgtk@sipk.test'];
        $panitia = $users['panitia.ketua@sipk.test'];
        $fasilitator = $users['fasilitator.1@sipk.test'];
        $fasilitator2 = $users['fasilitator.2@sipk.test'];
        $bendahara = $users['panitia.keuangan@sipk.test'];
        $peserta = $users['peserta@sipk.test'];

        $class = ActivityClass::firstOrCreate([
            'activity_id' => $activity->id,
            'name' => 'Kelas A',
        ]);

        $sessions = [];
        foreach ([
            ['Sesi 1: Pengantar Pembelajaran Mendalam', $fasilitator, now()->subMinutes(10)],
            ['Sesi 2: Praktik Penyusunan Modul Ajar', $fasilitator2, now()->addDay()->setHour(8)],
            ['Sesi 3: Asesmen dan Refleksi', $users['panitia.fasilitator@sipk.test'], now()->addDays(2)->setHour(8)],
        ] as $index => [$title, $facilitatorUser, $startsAt]) {
            $session = ClassSession::firstOrCreate(
                ['activity_id' => $activity->id, 'title' => $title],
                [
                    'activity_class_id' => $class->id,
                    'facilitator_id' => $facilitatorUser->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->copy()->addHours(3),
                    'total_jp' => 4,
                    'qr_interval_seconds' => 30,
                    'qr_open_before_minutes' => 15,
                    'qr_open_after_minutes' => 15,
                    'qr_secret_encrypted' => 'sipk-open-session-secret-'.($index + 1),
                    'min_attendance_pct' => 80,
                ],
            );

            DB::table('session_facilitators')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $facilitatorUser->id],
                ['updated_at' => now(), 'created_at' => now()],
            );
            DB::table('session_facilitators')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $fasilitator->id],
                ['updated_at' => now(), 'created_at' => now()],
            );

            $sessions[] = $session;
        }

        $session = $sessions[0];

        $classTaskId = DB::table('class_tasks')->where('class_session_id', $session->id)->value('id');
        if (! $classTaskId) {
            $classTaskId = DB::table('class_tasks')->insertGetId([
                'class_session_id' => $session->id,
                'title' => 'Rancangan Modul Ajar',
                'instructions' => 'Unggah rancangan modul ajar pembelajaran mendalam dalam format PDF.',
                'due_at' => now()->addDays(3),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $taskDefinition = TaskDefinition::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => 'Rancangan Modul Ajar'],
            [
                'activity_class_id' => $class->id,
                'created_by' => $panitia->id,
                'instructions' => 'Unggah rancangan modul ajar pembelajaran mendalam dalam format PDF. Sertakan tujuan pembelajaran, aktivitas, dan asesmen.',
                'due_at' => now()->addDays(5),
                'grading_due_at' => now()->addDays(10),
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
        ], 60, $admin);
        $this->ensureEssay($preTest, 2, 'Jelaskan singkat perbedaan pembelajaran mendalam dengan pembelajaran konvensional.', 40, $admin);

        $this->ensureMultipleChoice($postTest, 1, 'Langkah pertama merancang pembelajaran mendalam adalah...', [
            ['label' => 'Menetapkan tujuan pembelajaran dan asesmen', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Menyusun lembar kerja', 'value' => 'B', 'is_correct' => false],
            ['label' => 'Menentukan format nilai', 'value' => 'C', 'is_correct' => false],
        ], 60, $admin);
        $this->ensureEssay($postTest, 2, 'Rancang satu aktivitas pembelajaran mendalam untuk kelas Anda (uraikan singkat).', 40, $admin);

        $this->ensureScale($survey, 1, 'Kualitas materi pelatihan', 50, $admin);
        $this->ensureScale($survey, 2, 'Keterampilan fasilitator dalam memandu sesi', 50, $admin);

        $applications = [
            [$peserta, 'active_participant', null],
            [$users['peserta.baru@sipk.test'], 'submitted', null],
            [$users['peserta.revisi@sipk.test'], 'needs_revision', 'Surat tugas belum ditandatangani kepala sekolah.'],
            [$users['peserta.cadangan@sipk.test'], 'waitlisted', null],
            [$users['peserta.undur@sipk.test'], 'withdrawn', null],
        ];

        foreach ($applications as [$user, $status, $note]) {
            $app = Application::updateOrCreate(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                [
                    'status' => $status,
                    'revision_note' => $note,
                    'status_notes' => $note,
                    'submitted_at' => now()->subDays(3),
                    'locked_at' => now()->subDays(3),
                    'registration_code' => 'REG-'.$activity->id.'-'.$status.'-'.substr(hash('sha256', $user->email), 0, 12),
                ],
            );

            $this->ensureParticipantProfile($user, $app, $status === 'needs_revision' ? $note : null);

            if ($status === 'active_participant') {
                DB::table('activity_class_members')->updateOrInsert(
                    ['activity_id' => $activity->id, 'user_id' => $user->id],
                    ['activity_class_id' => $class->id, 'application_id' => $app->id, 'updated_at' => now(), 'created_at' => now()],
                );

                foreach ($sessions as $sessionItem) {
                    DB::table('class_session_participants')->updateOrInsert(
                        ['class_session_id' => $sessionItem->id, 'user_id' => $user->id],
                        ['application_id' => $app->id, 'status' => 'active_participant', 'checked_in_at' => now()->subMinutes(5), 'updated_at' => now(), 'created_at' => now()],
                    );
                }

                DB::table('attendance_records')->updateOrInsert(
                    ['class_session_id' => $session->id, 'user_id' => $user->id],
                    [
                        'checked_in_at' => now()->subMinutes(5),
                        'validated_at' => now()->subMinutes(2),
                        'validated_by' => $fasilitator->id,
                        'status' => 'present',
                        'validation_status' => 'validated',
                        'source' => 'qr',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );

                DB::table('evaluations_and_tasks')->updateOrInsert(
                    ['user_id' => $user->id, 'assessment_id' => null, 'task_id' => $classTaskId],
                    [
                        'activity_id' => $activity->id,
                        'application_id' => $app->id,
                        'activity_class_id' => $class->id,
                        'class_session_id' => $session->id,
                        'task_definition_id' => $taskDefinition->id,
                        'started_at' => now()->subHour(),
                        'status' => 'in_progress',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );

                EvaluationTask::updateOrCreate(
                    ['assessment_id' => $preTest->id, 'user_id' => $user->id],
                    [
                        'activity_id' => $activity->id,
                        'application_id' => $app->id,
                        'class_session_id' => $session->id,
                        'evaluation_type' => 'assessment',
                        'status' => 'graded',
                        'score' => 80,
                        'started_at' => now()->subDays(2),
                        'submitted_at' => now()->subDays(2),
                        'graded_at' => now()->subDays(2),
                        'graded_by' => $fasilitator->id,
                    ],
                );

                EvaluationTask::updateOrCreate(
                    ['assessment_id' => $postTest->id, 'user_id' => $user->id],
                    [
                        'activity_id' => $activity->id,
                        'application_id' => $app->id,
                        'class_session_id' => $session->id,
                        'evaluation_type' => 'assessment',
                        'status' => 'graded',
                        'score' => 85,
                        'started_at' => now()->subDay(),
                        'submitted_at' => now()->subDay(),
                        'graded_at' => now()->subDay(),
                        'graded_by' => $fasilitator->id,
                    ],
                );

                $this->ensureFinancialProfile($user, 'valid');
            }
        }

        foreach ([
            ['524111', 'Belanja Perjalanan Dinas Peserta', 'transport', 50000000, 0, 0],
            ['524113', 'Belanja Uang Harian', 'uang_harian', 20000000, 1500000, 0],
            ['524119', 'Belanja Honorarium Narasumber', 'honor_fasilitator', 30000000, 0, 0],
        ] as [$accountCode, $description, $component, $ceiling, $committed, $realized]) {
            DB::table('budget_lines')->updateOrInsert(
                ['activity_id' => $activity->id, 'account_code' => $accountCode],
                [
                    'description' => $description,
                    'account_name' => $description,
                    'component_type' => $component,
                    'ceiling' => $ceiling,
                    'committed' => $committed,
                    'realized' => $realized,
                    'created_by' => $admin->id,
                    'updated_by' => $admin->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        if (! DB::table('financial_claims')->where('activity_id', $activity->id)->where('user_id', $peserta->id)->exists()) {
            DB::table('financial_claims')->insert([
                'activity_id' => $activity->id,
                'user_id' => $peserta->id,
                'amount' => 750000,
                'gross_amount' => 750000,
                'tax_amount' => 15000,
                'net_amount' => 735000,
                'status' => 'draft',
                'routes' => json_encode([['from' => 'Kabupaten Bandung', 'to' => 'Kota Bandung']]),
                'receipts' => json_encode([]),
                'note' => 'Klaim transport darat peserta',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('budget_commitments')->updateOrInsert(
            ['activity_id' => $activity->id, 'budget_line_id' => DB::table('budget_lines')->where('activity_id', $activity->id)->where('account_code', '524113')->value('id'), 'component_type' => 'uang_harian'],
            [
                'amount' => 1500000,
                'status' => 'committed',
                'note' => 'Komitmen uang harian peserta terpilih',
                'committed_by' => $bendahara->id,
                'committed_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedCompletedActivityContent(array $users, Activity $activity): void
    {
        $kasubbag = $users['pimpinan.kasubbag@sipk.test'];
        $peserta = $users['peserta@sipk.test'];
        $lulus = $users['peserta.lulus@sipk.test'];

        foreach ([$peserta, $lulus] as $index => $user) {
            $app = Application::updateOrCreate(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                [
                    'status' => 'passed',
                    'submitted_at' => now()->subDays(28),
                    'locked_at' => now()->subDays(28),
                    'registration_code' => 'REG-'.$activity->id.'-passed-'.substr(hash('sha256', $user->email), 0, 12),
                ],
            );

            $this->ensureParticipantProfile($user, $app);
            $this->ensureFinancialProfile($user, 'valid');

            DB::table('graduation_results')->updateOrInsert(
                ['application_id' => $app->id],
                [
                    'activity_id' => $activity->id,
                    'attendance_pct' => 100,
                    'pre_test_score' => 75,
                    'post_test_score' => 85,
                    'task_average' => 88,
                    'pre_test_weight' => 20,
                    'post_test_weight' => 40,
                    'task_weight' => 40,
                    'final_score' => 86,
                    'result' => 'passed',
                    'reason' => 'Memenuhi batas kehadiran dan nilai akhir.',
                    'decided_by' => $kasubbag->id,
                    'decided_at' => now()->subDays(15),
                    'finalized_at' => now()->subDays(14),
                    'finalized_by' => $kasubbag->id,
                    'locked' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );

            DB::table('rtl_reports')->updateOrInsert(
                ['application_id' => $app->id],
                [
                    'status' => $index === 0 ? 'submitted' : 'graded',
                    'report' => $index === 0 ? 'Rencana penerapan pembelajaran mendalam di kelas.' : 'Laporan penerapan pembelajaran mendalam.',
                    'score' => $index === 0 ? null : 90,
                    'feedback' => $index === 0 ? null : 'Laporan lengkap dan terdokumentasi.',
                    'due_at' => now()->addDays(5),
                    'submitted_at' => now()->subDays(3),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        $activity->update([
            'graduation_finalized_at' => now()->subDays(14),
            'graduation_finalized_by' => $kasubbag->id,
        ]);
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedAnnouncements(array $users): void
    {
        $admin = $users['admin.bgtk@sipk.test'];

        foreach ([
            ['Pembukaan Pendaftaran Pelatihan Pembelajaran Mendalam SD', 'Pendaftaran', 'Pendaftaran pelatihan pembelajaran mendalam untuk guru SD telah dibuka.', 'Pendaftaran Pelatihan Pembelajaran Mendalam SD telah dibuka. Silakan lengkapi berkas melalui menu program.', true],
            ['Jadwal Seleksi Berkas Workshop Numerasi SMP', 'Jadwal', 'Jadwal seleksi berkas workshop numerasi SMP.', 'Seleksi berkas Workshop Numerasi SMP dilaksanakan oleh panitia kegiatan.', false],
        ] as [$title, $category, $summary, $body, $pinned]) {
            DB::table('announcements')->updateOrInsert(
                ['slug' => Str::slug($title)],
                [
                    'title' => $title,
                    'category' => $category,
                    'summary' => $summary,
                    'body' => $body,
                    'status' => 'published',
                    'pinned' => $pinned,
                    'published_at' => now()->subDay(),
                    'author_id' => $admin->id,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedMassParticipants(array $users, Activity $activity, int $total, string $passwordHash): void
    {
        $existing = DB::table('users')
            ->where('email', 'like', 'peserta.%@sipk.test')
            ->pluck('email')
            ->flip()
            ->all();

        $now = now();
        $schoolId = DB::table('schools')->where('code', 'SDN-01-BDG')->value('id');
        $statuses = ['submitted', 'valid', 'needs_revision', 'selected', 'waitlisted', 'rejected', 'confirmed', 'active_participant', 'passed', 'withdrawn'];
        $verifications = ['valid', 'unverified', 'needs_revision'];

        $userRows = [];
        $roleRows = [];
        $profileRows = [];
        $appRows = [];
        $financeRows = [];
        $applicationIndex = 0;

        for ($i = 1; $i <= $total; $i++) {
            $email = sprintf('peserta.%04d@sipk.test', $i);
            if (isset($existing[$email])) {
                continue;
            }

            $id = (string) Str::uuid();
            $name = 'Peserta Massal '.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $submittedAt = $now->copy()->subDays($i % 25);

            $userRows[] = [
                'id' => $id,
                'name' => $name,
                'email' => $email,
                'email_verified_at' => $now,
                'password' => $passwordHash,
                'is_active' => 1,
                'must_change_password' => 0,
                'phone' => '0813'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                'phone_verified_at' => $now,
                'consent_at' => $now,
                'otp_verified_at' => $now,
                'gtk_check_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $roleRows[] = ['user_id' => $id, 'role' => 'peserta', 'created_at' => $now, 'updated_at' => $now];
            $profileRows[] = [
                'user_id' => $id,
                'name' => $name,
                'nuptk' => 'NUPTK'.str_pad((string) $i, 12, '0', STR_PAD_LEFT),
                'nip' => null,
                'employment_status' => 'PNS',
                'rank_grade' => 'III/b',
                'school_id' => $schoolId,
                'code' => sprintf('GTK-MASSAL-%04d', $i),
                'status' => 'active',
                'valid_from' => $now->toDateString(),
                'valid_until' => $now->copy()->addYear()->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $appRows[] = [
                'activity_id' => $activity->id,
                'user_id' => $id,
                'status' => $statuses[$i % count($statuses)],
                'registration_code' => sprintf('REG-MASAL-%04d', $i),
                'submitted_at' => $submittedAt,
                'locked_at' => $submittedAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($i <= 100) {
                $account = '1234'.str_pad((string) $i, 8, '0', STR_PAD_LEFT);
                $npwp = '09'.str_pad((string) $i, 13, '0', STR_PAD_LEFT);
                $financeRows[] = [
                    'user_id' => $id,
                    'recipient_type' => 'peserta',
                    'recipient_tax_status' => $i % 2 === 0 ? 'non_asn_npwp' : 'non_asn_non_npwp',
                    'bank_name' => 'Bank Jabar Banten',
                    'account_number_encrypted' => Crypt::encryptString($account),
                    'account_number_masked' => FinancialProfile::mask($account),
                    'account_holder' => $name,
                    'npwp_encrypted' => Crypt::encryptString($npwp),
                    'npwp_masked' => FinancialProfile::mask($npwp),
                    'verification_status' => $verifications[$i % 3],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $applicationIndex++;
        }

        foreach (array_chunk($userRows, 200) as $chunk) {
            DB::table('users')->insertOrIgnore($chunk);
        }
        foreach (array_chunk($roleRows, 200) as $chunk) {
            DB::table('user_roles')->insertOrIgnore($chunk);
        }
        foreach (array_chunk($profileRows, 200) as $chunk) {
            DB::table('gtk_profiles')->insertOrIgnore($chunk);
        }
        foreach (array_chunk($appRows, 200) as $chunk) {
            DB::table('applications')->insertOrIgnore($chunk);
        }
        foreach (array_chunk($financeRows, 200) as $chunk) {
            DB::table('financial_profiles')->insertOrIgnore($chunk);
        }
    }

    private function ensureParticipantProfile(User $user, Application $application, ?string $revisionNote = null): void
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
                'created_at' => now(),
            ],
        );

        DB::table('gtk_profiles')->updateOrInsert(
            ['user_id' => $user->id],
            [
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
                'created_at' => now(),
            ],
        );

        if (in_array($application->status, ['submitted', 'needs_revision', 'valid'], true)) {
            $docStatus = $application->status === 'needs_revision' ? 'needs_revision' : 'uploaded';
            DB::table('application_documents')->updateOrInsert(
                ['application_id' => $application->id, 'type' => 'Surat Tugas'],
                [
                    'path' => 'applications/'.$application->id.'/surat-tugas.pdf',
                    'mime' => 'application/pdf',
                    'size' => 1024,
                    'sha256' => hash('sha256', 'surat-'.$application->id),
                    'status' => $docStatus,
                    'review_note' => $docStatus === 'needs_revision' ? $revisionNote : null,
                    'verified_by' => $docStatus === 'needs_revision' ? null : null,
                    'verified_at' => null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function ensureFinancialProfile(User $user, string $verificationStatus): void
    {
        $account = '1234'.str_pad((string) (abs(crc32($user->email)) % 100000000), 8, '0', STR_PAD_LEFT);
        $npwp = '09'.str_pad((string) (abs(crc32($user->email.'-npwp')) % 10000000000000), 13, '0', STR_PAD_LEFT);

        DB::table('financial_profiles')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'recipient_type' => 'peserta',
                'recipient_tax_status' => 'non_asn_npwp',
                'bank_name' => 'Bank Jabar Banten',
                'account_number_encrypted' => Crypt::encryptString($account),
                'account_number_masked' => FinancialProfile::mask($account),
                'account_holder' => $user->name,
                'npwp_encrypted' => Crypt::encryptString($npwp),
                'npwp_masked' => FinancialProfile::mask($npwp),
                'verification_status' => $verificationStatus,
                'verified_at' => $verificationStatus === 'valid' ? now() : null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function ensureAssessment(Activity $activity, string $type, string $title, int $maxAttempts): Assessment
    {
        $assessment = Assessment::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => $title],
            [
                'type' => $type,
                'opens_at' => now()->subDays(3),
                'closes_at' => now()->addDays(10),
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
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}
