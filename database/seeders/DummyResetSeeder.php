<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Services\DocumentNumberService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reset data lokal: hapus semua data kecuali akun Super Admin dan Admin BGTK,
 * lalu isi 3 kegiatan dummy (belum / sedang proses / selesai) dengan akun
 * panitia 4 posisi dan fasilitator beridentitas realistis.
 *
 * Jalankan manual: php artisan db:seed --class=DummyResetSeeder
 */
class DummyResetSeeder extends Seeder
{
    /** @var array<int, string> Akun yang dipertahankan utuh. */
    private const KEEP_EMAILS = ['super.admin@sipk.test', 'admin.bgtk@sipk.test'];

    /** @var array<int, array{email: string, name: string, roles: array<int, string>, position: string|null}> */
    private const NEW_ACCOUNTS = [
        ['email' => 'rina.marlina@bgtk.go.id', 'name' => 'Rina Marlina', 'roles' => ['panitia'], 'position' => 'pj'],
        ['email' => 'dedi.supriadi@bgtk.go.id', 'name' => 'Dedi Supriadi', 'roles' => ['panitia'], 'position' => 'ketua'],
        ['email' => 'nurul.aini@bgtk.go.id', 'name' => 'Nurul Aini', 'roles' => ['panitia'], 'position' => 'anggota'],
        ['email' => 'agus.setiawan@bgtk.go.id', 'name' => 'Agus Setiawan', 'roles' => ['panitia'], 'position' => 'keuangan'],
        ['email' => 'hendra.gunawan@bgtk.go.id', 'name' => 'Hendra Gunawan', 'roles' => ['fasilitator'], 'position' => null],
    ];

    /** @var array<int, array{handle: string, name: string, school: string, level: string}> */
    private const PARTICIPANTS = [
        ['handle' => 'dewi.lestari', 'name' => 'Dewi Lestari', 'school' => 'SDN 03 Bandung', 'level' => 'SD'],
        ['handle' => 'ahmad.fauzi', 'name' => 'Ahmad Fauzi', 'school' => 'SDN 05 Bandung', 'level' => 'SD'],
        ['handle' => 'siti.aminah', 'name' => 'Siti Aminah', 'school' => 'SMPN 2 Bandung', 'level' => 'SMP'],
        ['handle' => 'budi.santoso', 'name' => 'Budi Santoso', 'school' => 'SMAN 1 Bandung', 'level' => 'SMA'],
        ['handle' => 'ratna.sari', 'name' => 'Ratna Sari', 'school' => 'SDN 07 Bandung', 'level' => 'SD'],
        ['handle' => 'eco.pratama', 'name' => 'Eko Pratama', 'school' => 'SMPN 4 Bandung', 'level' => 'SMP'],
        ['handle' => 'yuli.harmita', 'name' => 'Yuli Harmita', 'school' => 'SDN 12 Bandung', 'level' => 'SD'],
        ['handle' => 'fajar.nugroho', 'name' => 'Fajar Nugroho', 'school' => 'SMAN 3 Bandung', 'level' => 'SMA'],
        ['handle' => 'intan.permata', 'name' => 'Intan Permata', 'school' => 'SMPN 7 Bandung', 'level' => 'SMP'],
        ['handle' => 'rian.simanjuntak', 'name' => 'Rian Simanjuntak', 'school' => 'SDN 19 Bandung', 'level' => 'SD'],
        ['handle' => 'mega.wulandari', 'name' => 'Mega Wulandari', 'school' => 'SMKN 1 Bandung', 'level' => 'SMK'],
        ['handle' => 'agus.salim', 'name' => 'Agus Salim', 'school' => 'MTs Nurul Huda Bandung', 'level' => 'SMP'],
    ];

    /** PNG 1x1 untuk berkas KTP dummy. */
    private const PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DummyResetSeeder hanya untuk local/testing.');
        }

        $password = (string) config('sipk.seed.default_password', '');
        if ($password === '') {
            throw new RuntimeException('SEED_DEFAULT_PASSWORD wajib diisi untuk menjalankan DummyResetSeeder. Lihat docs/SEEDING.md.');
        }

        $this->wipeData();
        $this->call(RoleSeeder::class);

        $passwordHash = Hash::make($password);
        $twoFaMaster = $this->twoFactorMaster();

        $admin = $this->ensureUser('admin.bgtk@sipk.test', 'Admin BGTK', ['admin_bgtk'], $passwordHash, $twoFaMaster, '081234567001');
        $this->ensureUser('super.admin@sipk.test', 'Super Admin', ['super_admin'], $passwordHash, $twoFaMaster, '081234567000');

        $users = [];
        foreach (self::NEW_ACCOUNTS as $index => $account) {
            $users[$account['email']] = $this->ensureUser(
                $account['email'],
                $account['name'],
                $account['roles'],
                $passwordHash,
                $twoFaMaster,
                '0812'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT),
            );
        }

        $schoolId = $this->seedFoundation();
        $this->seedFasilitatorProfile($users['hendra.gunawan@bgtk.go.id'], $schoolId);
        $this->seedActivities($admin, $users);

        $peserta = $this->seedPesertaAccounts($passwordHash, $twoFaMaster, $schoolId);
        $fasilitator = $users['hendra.gunawan@bgtk.go.id'];

        foreach (Activity::orderBy('id')->get() as $activity) {
            $this->seedActivityContent($activity, $peserta, $admin, $fasilitator);
        }
    }

    /**
     * Hapus semua data kecuali migrations, users, dan user_roles; lalu hapus
     * akun non-kunci beserta perannya.
     */
    private function wipeData(): void
    {
        $driver = DB::connection()->getDriverName();
        $keep = ['migrations', 'users', 'user_roles'];

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        }

        foreach ($this->tableNames($driver) as $table) {
            if (! in_array($table, $keep, true)) {
                DB::table($table)->delete();
            }
        }

        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $keeperIds = DB::table('users')->whereIn('email', self::KEEP_EMAILS)->pluck('id');

        if ($keeperIds->isNotEmpty()) {
            DB::table('users')->whereNotIn('id', $keeperIds)->delete();
            DB::table('user_roles')->whereNotIn('user_id', $keeperIds)->delete();
        }
    }

    /** @return array<int, string> */
    private function tableNames(string $driver): array
    {
        if ($driver === 'sqlite') {
            return array_map(
                fn ($row) => (string) $row->name,
                DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"),
            );
        }

        return array_map(
            fn (object $row) => (string) array_values((array) $row)[0],
            DB::select('SHOW TABLES'),
        );
    }

    private function twoFactorMaster(): string
    {
        if (! (bool) config('sipk.seed.seed_two_factor', true)) {
            return '';
        }

        return trim((string) config('sipk.seed.two_factor_secret', ''));
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function ensureUser(string $email, string $name, array $roles, string $passwordHash, string $twoFaMaster, string $phone, string $tipeUser = 'internal'): User
    {
        $user = User::where('email', $email)->first();
        $created = $user === null;

        if ($created) {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $passwordHash,
                'phone' => $phone,
                'phone_verified_at' => now(),
                'consent_at' => now(),
                'email_verified_at' => now(),
                'is_active' => true,
                'must_change_password' => false,
                'otp_verified_at' => now(),
                'gtk_check_verified_at' => now(),
                'tipe_user' => $tipeUser,
            ])->save();
        }

        foreach ($roles as $role) {
            $user->roles()->firstOrCreate(['role' => $role]);
        }

        if ($created && $twoFaMaster !== '') {
            $user->forceFill([
                'two_factor_secret' => Crypt::encrypt(DevDataSeeder::twoFactorSecretFor($twoFaMaster, $email)),
                'two_factor_recovery_codes' => Crypt::encrypt(json_encode($this->recoveryCodes())),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        return $user;
    }

    /** @return array<int, string> */
    private function recoveryCodes(): array
    {
        $codes = [];
        for ($i = 1; $i <= 8; $i++) {
            $codes[] = strtoupper(substr(hash('sha256', 'sipk-dummy-recovery-'.$i), 0, 5).'-'.substr(hash('sha256', 'sipk-dummy-recovery-b-'.$i), 0, 5));
        }

        return $codes;
    }

    /** Kota + sekolah contoh untuk profil fasilitator. */
    private function seedFoundation(): ?int
    {
        $today = today();
        $provinceId = DB::table('regions')->where('code', '32')->value('id');

        DB::table('regions')->updateOrInsert(
            ['code' => '3273'],
            [
                'name' => 'Kota Bandung',
                'type' => 'city',
                'parent_id' => $provinceId,
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $regionId = DB::table('regions')->where('code', '3273')->value('id');
        $levelId = DB::table('education_levels')->where('code', 'SD')->value('id');

        DB::table('schools')->updateOrInsert(
            ['code' => 'SDN-01-BDG'],
            [
                'name' => 'SDN 01 Bandung',
                'npsn' => '20219001',
                'region_id' => $regionId,
                'education_level_id' => $levelId,
                'address' => 'Jl. Merdeka No. 1, Bandung',
                'status' => 'active',
                'is_active' => true,
                'valid_from' => $today->toDateString(),
                'valid_until' => $today->copy()->addYear()->toDateString(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $schoolId = DB::table('schools')->where('code', 'SDN-01-BDG')->value('id');

        return $schoolId ? (int) $schoolId : null;
    }

    private function seedFasilitatorProfile(User $fasilitator, ?int $schoolId): void
    {
        DB::table('gtk_profiles')->updateOrInsert(
            ['user_id' => $fasilitator->id],
            [
                'name' => $fasilitator->name,
                'nuptk' => '1234567890123456',
                'nip' => '198703122010011008',
                'employment_status' => 'PNS',
                'rank_grade' => 'III/a',
                'school_id' => $schoolId,
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedActivities(User $admin, array $users): void
    {
        $definitions = [
            [
                'code' => 'KEG-2026-001',
                'title' => 'Pelatihan Peningkatan Kompetensi Guru Kelas SD',
                'type' => 'Pelatihan',
                'mode' => 'Luring',
                'status' => 'open',
                'level' => 'SD',
                'gtk_type' => 'Guru Kelas',
                'location' => 'Aula BGTK Bandung',
                'description' => 'Pelatihan tatap muka peningkatan kompetensi pedagogik guru kelas (data dummy).',
                'quota' => 30,
                'start_offset' => 14,
                'duration_days' => 2,
                'reg_open_offset' => 0,
                'reg_close_offset' => 7,
            ],
            [
                'code' => 'KEG-2026-002',
                'title' => 'Workshop Penyusunan Modul Ajar Kurikulum Nasional',
                'type' => 'Workshop',
                'mode' => 'Daring',
                'status' => 'ongoing',
                'level' => 'SMP',
                'gtk_type' => 'Guru Mapel',
                'location' => 'Ruang Daring BGTK',
                'description' => 'Workshop daring penyusunan modul ajar sesuai kurikulum nasional (data dummy).',
                'quota' => 40,
                'start_offset' => -2,
                'duration_days' => 4,
                'reg_open_offset' => -7,
                'reg_close_offset' => 2,
            ],
            [
                'code' => 'KEG-2026-003',
                'title' => 'Bimtek Pengelolaan Perpustakaan Sekolah',
                'type' => 'Bimtek',
                'mode' => 'Hybrid',
                'status' => 'completed',
                'level' => 'SMA',
                'gtk_type' => 'Pustakawan',
                'location' => 'Aula BGTK Bandung & Daring',
                'description' => 'Bimbingan teknis pengelolaan perpustakaan sekolah campuran luring dan daring (data dummy).',
                'quota' => 25,
                'start_offset' => -21,
                'duration_days' => 7,
                'reg_open_offset' => -30,
                'reg_close_offset' => -21,
            ],
        ];

        $panitia = [
            [$users['rina.marlina@bgtk.go.id'], 'pj'],
            [$users['dedi.supriadi@bgtk.go.id'], 'ketua'],
            [$users['nurul.aini@bgtk.go.id'], 'anggota'],
            [$users['agus.setiawan@bgtk.go.id'], 'keuangan'],
        ];

        $fasilitator = $users['hendra.gunawan@bgtk.go.id'];

        foreach ($definitions as $def) {
            $today = today();
            $startsAt = $today->copy()->addDays($def['start_offset']);
            $endsAt = $startsAt->copy()->addDays($def['duration_days']);

            $activity = new Activity;
            $activity->fill([
                'code' => $def['code'],
                'title' => $def['title'],
                'type' => $def['type'],
                'mode' => $def['mode'],
                'description' => $def['description'],
                'location' => $def['location'],
                'level' => $def['level'],
                'region' => 'Kota Bandung',
                'gtk_type' => $def['gtk_type'],
                'fiscal_year' => $today->year,
                'registration_mode' => 'public',
                'starts_at' => $startsAt->toDateString(),
                'ends_at' => $endsAt->toDateString(),
                'registration_opens_at' => $today->copy()->addDays($def['reg_open_offset'])->toDateString(),
                'registration_closes_at' => $today->copy()->addDays($def['reg_close_offset'])->toDateString(),
                'quota' => $def['quota'],
                'status' => $def['status'],
                'approval_status' => 'approved',
                'approved_at' => now(),
                'targets' => [[
                    'level' => $def['level'],
                    'region' => 'Kota Bandung',
                    'gtk_type' => $def['gtk_type'],
                ]],
                'requirements' => [[
                    'name' => 'Surat Tugas',
                    'required' => true,
                    'notes' => 'Wajib surat tugas dari sekolah asal.',
                ]],
                'required_documents' => ['Surat Tugas'],
                'created_by' => $admin->id,
            ]);

            if ($def['status'] === 'completed') {
                $activity->completed_at = $endsAt;
            }

            $activity->save();

            $this->seedCommittees($activity, $panitia, $startsAt);
            $this->seedLearning($activity, $fasilitator, $startsAt);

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
        }
    }

    /**
     * @param  array<int, array{0: User, 1: string}>  $panitia
     */
    private function seedCommittees(Activity $activity, array $panitia, Carbon $startsAt): void
    {
        foreach ($panitia as [$user, $position]) {
            DB::table('activity_committees')->updateOrInsert(
                ['activity_id' => $activity->id, 'user_id' => $user->id],
                [
                    'position' => $position,
                    'nomor_st' => '445/ST.BGTK/'.$activity->code,
                    'tgl_st' => $startsAt->copy()->subDays(7)->toDateString(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function seedLearning(Activity $activity, User $fasilitator, Carbon $startsAt): void
    {
        $class = ActivityClass::firstOrCreate([
            'activity_id' => $activity->id,
            'name' => 'Kelas A',
        ]);

        $topics = ['Materi Utama', 'Praktik Terbimbing', 'Asesmen dan Refleksi'];
        $times = [['08:00:00', '10:00:00'], ['10:30:00', '12:30:00'], ['13:00:00', '15:00:00']];

        foreach ($times as $index => [$from, $to]) {
            $day = $startsAt->copy()->addDays($index);

            $session = ClassSession::firstOrCreate(
                ['activity_id' => $activity->id, 'title' => 'Sesi '.($index + 1).': '.$topics[$index]],
                [
                    'activity_class_id' => $class->id,
                    'facilitator_id' => $fasilitator->id,
                    'starts_at' => $day->copy()->setTimeFromTimeString($from),
                    'ends_at' => $day->copy()->setTimeFromTimeString($to),
                    'total_jp' => 2,
                    'qr_interval_seconds' => 30,
                    'qr_open_before_minutes' => 240,
                    'qr_open_after_minutes' => 240,
                    'qr_secret_encrypted' => 'dummy-session-secret-'.$activity->id.'-'.$index,
                    'min_attendance_pct' => 80,
                ],
            );

            DB::table('session_facilitators')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $fasilitator->id],
                ['updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    /**
     * @return array<string, User>
     */
    private function seedPesertaAccounts(string $passwordHash, string $twoFaMaster, ?int $schoolId): array
    {
        $accounts = [];

        foreach (self::PARTICIPANTS as $index => $person) {
            $email = $person['handle'].'@gmail.com';
            $seed = crc32($email);

            $user = $this->ensureUser(
                $email,
                $person['name'],
                ['peserta'],
                $passwordHash,
                $twoFaMaster,
                '0821'.str_pad((string) (327300000 + $seed % 6739999), 8, '0', STR_PAD_LEFT),
                'masyarakat',
            );

            DB::table('gtk_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                [
                    'name' => $person['name'],
                    'nuptk' => (string) (3300000000000000 + $seed % 999999),
                    'nip' => (string) (198503122010011000 + $seed % 999),
                    'employment_status' => 'PNS',
                    'rank_grade' => 'III/a',
                    'school_id' => $schoolId,
                    'status' => 'active',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );

            $accounts[$email] = $user;
        }

        return $accounts;
    }

    /**
     * @param  array<string, User>  $peserta
     */
    private function seedActivityContent(Activity $activity, array $peserta, User $admin, User $fasilitator): void
    {
        match ($activity->status) {
            'open' => $this->seedOpenContent($activity, $peserta, $admin),
            'ongoing' => $this->seedOngoingContent($activity, $peserta, $admin, $fasilitator),
            'completed' => $this->seedCompletedContent($activity, $peserta, $admin, $fasilitator),
            default => null,
        };
    }

    /**
     * @param  array<string, User>  $peserta
     */
    private function seedOpenContent(Activity $activity, array $peserta, User $admin): void
    {
        $class = ActivityClass::where('activity_id', $activity->id)->orderBy('id')->firstOrFail();
        $people = array_values($peserta);
        $statuses = ['draft', 'needs_revision', 'under_review', 'under_review', 'under_review', 'valid', 'valid', 'valid', 'selected', 'selected'];

        foreach ($statuses as $index => $status) {
            $user = $people[$index];
            $app = $this->applicationFor($activity, $user, $status, $status === 'draft' ? null : now()->subDays(6 - $index));
            $verified = in_array($status, ['valid', 'selected'], true);

            $this->profileFor($app, self::PARTICIPANTS[$index]);
            $this->applicationFilesFor($app, $verified, $admin);
            $this->historyFor($app, $status, $admin);

            if ($status === 'selected') {
                $this->memberFor($app, $class);
            }
        }

        $this->activityDocumentFor($activity, 'kak', 'Kerangka Acuan Kerja Kegiatan', 'approved', $admin);
        $this->activityDocumentFor($activity, 'rab', 'Rencana Anggaran Biaya Kegiatan', 'approved', $admin);

        $this->tteDoc($activity, $admin, 'sk_panitia', 'signed', [
            'title' => 'Surat Keputusan Panitia '.$activity->title,
            'subject' => 'Penetapan panitia '.$activity->title,
            'recipient' => 'Panitia '.strtoupper($activity->code),
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_undangan', 'pending_tte', [
            'title' => 'Surat Undangan '.$activity->title,
            'subject' => 'Permohonan undangan kegiatan '.$activity->title,
            'recipient' => 'Kepala Satuan Pendidikan',
        ]);
        $this->tteDoc($activity, $admin, 'surat_pemanggilan', 'draft', [
            'title' => 'Surat Pemanggilan Peserta',
            'subject' => 'Pemanggilan peserta '.$activity->title,
            'recipient' => 'Peserta '.$activity->title,
        ]);
    }

    /**
     * @param  array<string, User>  $peserta
     */
    private function seedOngoingContent(Activity $activity, array $peserta, User $admin, User $fasilitator): void
    {
        $class = ActivityClass::where('activity_id', $activity->id)->orderBy('id')->firstOrFail();
        $people = array_values($peserta);

        $apps = [];
        foreach ($people as $index => $user) {
            $status = $index === 11 ? 'withdrawn' : 'active_participant';
            $app = $this->applicationFor($activity, $user, $status, now()->subDays(5));

            $this->profileFor($app, self::PARTICIPANTS[$index]);
            $this->applicationFilesFor($app, $status === 'active_participant', $admin);
            $this->historyFor($app, $status, $admin);

            if ($status === 'active_participant') {
                $this->memberFor($app, $class);
                $apps[] = $app;
            }
        }

        $this->sessionParticipantsFor($activity, $apps, 11, 6, now()->subDays(1));

        $preTest = $this->assessmentFor($activity, 'pre_test', 'closed', now()->subDays(2)->setTime(8, 0), now()->subDay()->setTime(17, 0), $admin);
        $this->assessmentFor($activity, 'post_test', 'draft', now()->addDay(), now()->addDays(3), $admin);

        foreach ($apps as $position => $app) {
            $graded = $position < 9;
            $this->evaluationFor($activity, $app, $preTest, null, 'assessment', $graded ? 'graded' : 'submitted', $graded ? 65 + crc32($app->registration_code.'pre') % 31 : null, $fasilitator, now()->subDay());
        }

        $task = $this->taskDefinitionFor($activity, $admin, 'Tugas Refleksi Penyusunan Modul Ajar', now()->addDay());
        foreach (array_slice($apps, 0, 3) as $app) {
            $this->evaluationFor($activity, $app, null, $task, 'task', 'submitted', null, null, now()->subHours(6));
        }

        $this->rtlRow($activity, $apps[0], $class, 'graded', 82.0, $fasilitator, now()->subDays(1));
        $this->rtlRow($activity, $apps[1], $class, 'revision', null, $fasilitator, now()->subHours(20));
        $this->rtlRow($activity, $apps[2], $class, 'submitted', null, null, now()->subHours(5));

        $this->activityDocumentFor($activity, 'kak', 'Kerangka Acuan Kerja Kegiatan', 'approved', $admin);
        $this->activityDocumentFor($activity, 'tor', 'Term of Reference Workshop', 'approved', $admin);

        $this->tteDoc($activity, $admin, 'sk_panitia', 'signed', [
            'title' => 'Surat Keputusan Panitia '.$activity->title,
            'subject' => 'Penetapan panitia '.$activity->title,
            'recipient' => 'Panitia '.strtoupper($activity->code),
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_tugas', 'signed', [
            'title' => 'Surat Tugas Fasilitator',
            'subject' => 'Penugasan fasilitator '.$activity->title,
            'recipient' => $fasilitator->name,
            'user_id' => $fasilitator->id,
            'recipient_type' => 'fasilitator',
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_pemanggilan', 'signed', [
            'title' => 'Surat Pemanggilan Peserta',
            'subject' => 'Pemanggilan peserta '.$activity->title,
            'recipient' => 'Peserta '.$activity->title,
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'sertifikat', 'pending_tte', [
            'title' => 'Sertifikat Peserta',
            'subject' => 'Sertifikat '.$activity->title,
            'recipient' => $apps[0]->user()->first()?->name,
            'recipient_type' => 'peserta',
            'application_id' => $apps[0]->id,
            'user_id' => $apps[0]->user_id,
        ]);

        $session = ClassSession::where('activity_id', $activity->id)->orderBy('id')->firstOrFail();
        $this->minuteFor($activity, $session, 'Notula Sesi Pembukaan', $admin);
    }

    /**
     * @param  array<string, User>  $peserta
     */
    private function seedCompletedContent(Activity $activity, array $peserta, User $admin, User $fasilitator): void
    {
        $class = ActivityClass::where('activity_id', $activity->id)->orderBy('id')->firstOrFail();
        $people = array_values($peserta);
        $statuses = ['passed', 'passed', 'passed', 'passed', 'passed', 'passed', 'passed', 'failed', 'failed', 'withdrawn'];

        $apps = [];
        foreach ($statuses as $index => $status) {
            $user = $people[$index];
            $app = $this->applicationFor($activity, $user, $status, now()->subDays(28));

            $this->profileFor($app, self::PARTICIPANTS[$index]);
            $this->applicationFilesFor($app, true, $admin);
            $this->historyFor($app, $status, $admin);

            if ($status !== 'withdrawn') {
                $this->memberFor($app, $class);
                $apps[] = $app;
            }
        }

        $this->sessionParticipantsFor($activity, $apps, 9, 9, now()->subDays(18));

        $preTest = $this->assessmentFor($activity, 'pre_test', 'closed', now()->subDays(20)->setTime(8, 0), now()->subDays(19)->setTime(17, 0), $admin);
        $postTest = $this->assessmentFor($activity, 'post_test', 'closed', now()->subDays(16)->setTime(8, 0), now()->subDays(15)->setTime(17, 0), $admin);

        foreach ($apps as $app) {
            $passed = $app->status === 'passed';
            $this->evaluationFor($activity, $app, $preTest, null, 'assessment', 'graded', $passed ? 78 + crc32($app->registration_code.'pre') % 15 : 58 + crc32($app->registration_code.'pre') % 10, $fasilitator, now()->subDays(19));
            $this->evaluationFor($activity, $app, $postTest, null, 'assessment', 'graded', $passed ? 80 + crc32($app->registration_code.'post') % 13 : 52 + crc32($app->registration_code.'post') % 10, $fasilitator, now()->subDays(15));
        }

        $task = $this->taskDefinitionFor($activity, $admin, 'Tugas Laporan Praktik Baik Perpustakaan', now()->subDays(16));
        foreach ($apps as $app) {
            $this->evaluationFor($activity, $app, null, $task, 'task', 'graded', 80 + crc32($app->registration_code.'task') % 16, $fasilitator, now()->subDays(16));
        }

        foreach ($apps as $position => $app) {
            $status = $position === 7 ? 'revision' : 'graded';
            $this->rtlRow($activity, $app, $class, $status, $status === 'graded' ? 75 + crc32($app->registration_code.'rtl') % 20 : null, $fasilitator, now()->subDays(14));
        }

        foreach ($apps as $app) {
            $this->graduationFor($activity, $app, $app->status === 'passed', $admin, now()->subDays(14));
        }

        DB::table('facilitator_recap_submissions')->updateOrInsert(
            ['activity_id' => $activity->id, 'activity_class_id' => $class->id],
            [
                'user_id' => $fasilitator->id,
                'submitted_at' => now()->subDays(13),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('activities')->where('id', $activity->id)->update([
            'rtl_due_date' => $activity->ends_at->copy()->addDays(14)->toDateString(),
            'updated_at' => now(),
        ]);

        $this->activityDocumentFor($activity, 'kak', 'Kerangka Acuan Kerja Kegiatan', 'approved', $admin);
        $this->activityDocumentFor($activity, 'tor', 'Term of Reference Bimtek', 'approved', $admin);
        $this->activityDocumentFor($activity, 'rab', 'Rencana Anggaran Biaya Kegiatan', 'approved', $admin);
        $this->activityDocumentFor($activity, 'spj', 'Surat Pertanggungjawaban Kegiatan', 'approved', $admin);
        $this->activityDocumentFor($activity, 'dokumentasi', 'Dokumentasi Kegiatan', 'approved', $admin);

        $this->tteDoc($activity, $admin, 'sk_panitia', 'signed', [
            'title' => 'Surat Keputusan Panitia '.$activity->title,
            'subject' => 'Penetapan panitia '.$activity->title,
            'recipient' => 'Panitia '.strtoupper($activity->code),
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_tugas', 'signed', [
            'title' => 'Surat Tugas Fasilitator',
            'subject' => 'Penugasan fasilitator '.$activity->title,
            'recipient' => $fasilitator->name,
            'user_id' => $fasilitator->id,
            'recipient_type' => 'fasilitator',
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_undangan', 'signed', [
            'title' => 'Surat Undangan '.$activity->title,
            'subject' => 'Undangan kegiatan '.$activity->title,
            'recipient' => 'Kepala Satuan Pendidikan',
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_pemanggilan', 'signed', [
            'title' => 'Surat Pemanggilan Peserta',
            'subject' => 'Pemanggilan peserta '.$activity->title,
            'recipient' => 'Peserta '.$activity->title,
            'distributed' => true,
        ]);
        $this->tteDoc($activity, $admin, 'surat_permohonan_narasumber', 'revoked', [
            'title' => 'Surat Permohonan Narasumber',
            'subject' => 'Permohonan narasumber '.$activity->title,
            'recipient' => 'Narasumber BGTK',
        ]);

        foreach ($apps as $app) {
            if ($app->status !== 'passed') {
                continue;
            }

            $this->tteDoc($activity, $admin, 'sertifikat', 'signed', [
                'title' => 'Sertifikat '.$app->user()->first()?->name,
                'subject' => 'Sertifikat '.$activity->title,
                'recipient' => $app->user()->first()?->name,
                'recipient_type' => 'peserta',
                'application_id' => $app->id,
                'user_id' => $app->user_id,
                'distributed' => true,
            ]);
        }

        foreach (ClassSession::where('activity_id', $activity->id)->orderBy('id')->get() as $index => $session) {
            $this->minuteFor($activity, $session, 'Notula Sesi '.($index + 1), $admin);
        }

        $this->archiveFor($activity, $admin);
    }

    private function applicationFor(Activity $activity, User $user, string $status, ?Carbon $submittedAt): Application
    {
        return Application::firstOrCreate(
            ['activity_id' => $activity->id, 'user_id' => $user->id],
            [
                'status' => $status,
                'registration_code' => 'REG-'.strtoupper(Str::substr(sha1($activity->code.'-'.$user->email), 0, 8)),
                'submitted_at' => $submittedAt,
                'locked_at' => $submittedAt,
            ],
        );
    }

    /**
     * @param  array{handle: string, name: string, school: string, level: string}  $person
     */
    private function profileFor(Application $app, array $person): void
    {
        $nik = (string) (3273000000000000 + crc32((string) $app->registration_code) % 999999);

        DB::table('application_profiles')->updateOrInsert(
            ['application_id' => $app->id],
            [
                'nik_encrypted' => Crypt::encryptString($nik),
                'nik_hash' => hash('sha256', $nik),
                'name' => $person['name'],
                'asn_status' => 'PNS',
                'grade' => 'III/a',
                'school' => $person['school'],
                'level' => $person['level'],
                'region' => 'Kota Bandung',
                'class_choice' => 'Kelas A',
                'departure_point' => 'Bandung',
                'emergency_contact' => '0821'.str_pad((string) (crc32($person['handle']) % 99999999), 8, '0', STR_PAD_LEFT),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function applicationFilesFor(Application $app, bool $verified, User $admin): void
    {
        $files = [
            ['type' => 'surat_tugas_sekolah', 'mime' => 'application/pdf', 'path' => $this->dummyPdf('Surat Tugas '.$app->registration_code)],
            ['type' => 'ktp', 'mime' => 'image/png', 'path' => $this->dummyPng('ktp-'.$app->registration_code)],
        ];

        foreach ($files as $file) {
            $absolute = Storage::disk('private')->path($file['path']);

            DB::table('application_documents')->updateOrInsert(
                ['application_id' => $app->id, 'type' => $file['type']],
                [
                    'path' => $file['path'],
                    'mime' => $file['mime'],
                    'size' => filesize($absolute),
                    'sha256' => hash_file('sha256', $absolute),
                    'status' => 'uploaded',
                    'verification_status' => $verified ? 'verified' : 'pending',
                    'verified_by' => $verified ? $admin->id : null,
                    'verified_at' => $verified ? now()->subDays(4) : null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function historyFor(Application $app, string $status, User $actor): void
    {
        DB::table('participant_status_histories')->updateOrInsert(
            ['application_id' => $app->id, 'to_status' => $status],
            [
                'from_status' => $status === 'draft' ? null : 'draft',
                'actor_id' => $actor->id,
                'note' => 'Status dummy.',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function memberFor(Application $app, ActivityClass $class): void
    {
        DB::table('activity_class_members')->updateOrInsert(
            ['application_id' => $app->id],
            [
                'activity_class_id' => $class->id,
                'activity_id' => $app->activity_id,
                'user_id' => $app->user_id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  array<int, Application>  $apps
     */
    private function sessionParticipantsFor(Activity $activity, array $apps, int $firstCount, int $secondCount, Carbon $at): void
    {
        foreach (ClassSession::where('activity_id', $activity->id)->orderBy('id')->get() as $index => $session) {
            $limit = $index === 0 ? $firstCount : $secondCount;

            foreach (array_slice($apps, 0, $limit) as $app) {
                DB::table('class_session_participants')->updateOrInsert(
                    ['class_session_id' => $session->id, 'application_id' => $app->id],
                    [
                        'user_id' => $app->user_id,
                        'status' => 'present',
                        'checked_in_at' => $at,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }
    }

    private function assessmentFor(Activity $activity, string $type, string $status, Carbon $opensAt, Carbon $closesAt, User $author): Assessment
    {
        $assessment = Assessment::firstOrCreate(
            ['activity_id' => $activity->id, 'type' => $type],
            [
                'title' => ($type === 'pre_test' ? 'Pre-Test' : 'Post-Test').' '.$activity->title,
                'opens_at' => $opensAt,
                'closes_at' => $closesAt,
                'duration_minutes' => 60,
                'status' => $status,
            ],
        );

        DB::table('assessment_settings')->updateOrInsert(
            ['assessment_id' => $assessment->id],
            [
                'max_attempts' => 1,
                'duration_minutes' => 60,
                'opens_at' => $opensAt,
                'closes_at' => $closesAt,
                'show_explanations' => false,
                'auto_submit' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        if ($status === 'closed' && DB::table('assessment_questions')->where('assessment_id', $assessment->id)->count() === 0) {
            $this->questionsFor($assessment, $author);
        }

        return $assessment;
    }

    private function questionsFor(Assessment $assessment, User $author): void
    {
        $prompts = [
            [
                'prompt' => 'Pernyataan yang benar tentang perbedaan asesmen formatif dan sumatif adalah…',
                'correct' => 0,
                'options' => [
                    'Formatif untuk umpan balik proses, sumatif untuk measuring akhir pembelajaran',
                    'Keduanya selalu berbentuk pilihan ganda',
                    'Formatif hanya menilai hasil akhir',
                    'Sumatif dilakukan setiap pertemuan',
                ],
            ],
            [
                'prompt' => 'Langkah pertama menyusun modul ajar yang tepat adalah…',
                'correct' => 1,
                'options' => [
                    'Menentukan nilai akhir peserta didik',
                    'Menganalisis capaian pembelajaran dan kebutuhan peserta didik',
                    'Menyalin modul dari internet',
                    'Menyusun jadwal ujian',
                ],
            ],
            [
                'prompt' => 'Contoh rubrik penilaian kinerja terdapat pada komponen…',
                'correct' => 2,
                'options' => [
                    'Lembar bahan bacaan',
                    'Daftar pustaka',
                    'Lampiran asesmen pembelajaran',
                    'Jadwal kegiatan',
                ],
            ],
        ];

        foreach ($prompts as $position => $item) {
            $questionId = DB::table('assessment_questions')->insertGetId([
                'assessment_id' => $assessment->id,
                'type' => 'multiple_choice',
                'allow_multiple' => false,
                'prompt' => $item['prompt'],
                'answer_key' => (string) $item['correct'],
                'weight' => 1,
                'position' => $position + 1,
                'created_by' => $author->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($item['options'] as $optionIndex => $label) {
                DB::table('question_options')->insert([
                    'question_id' => $questionId,
                    'label' => $label,
                    'value' => (string) $optionIndex,
                    'position' => $optionIndex + 1,
                    'is_correct' => $optionIndex === $item['correct'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function evaluationFor(
        Activity $activity,
        Application $app,
        ?Assessment $assessment,
        ?TaskDefinition $task,
        string $evaluationType,
        string $status,
        ?float $score,
        ?User $grader,
        Carbon $at,
    ): void {
        $key = [
            'application_id' => $app->id,
            'assessment_id' => $assessment?->id,
            'task_definition_id' => $task?->id,
        ];

        if (DB::table('evaluations_and_tasks')->where($key)->exists()) {
            return;
        }

        DB::table('evaluations_and_tasks')->insert([
            'user_id' => $app->user_id,
            'activity_id' => $activity->id,
            'application_id' => $app->id,
            'activity_class_id' => DB::table('activity_class_members')->where('application_id', $app->id)->value('activity_class_id'),
            'assessment_id' => $assessment?->id,
            'task_definition_id' => $task?->id,
            'evaluation_type' => $evaluationType,
            'title' => $assessment !== null ? $assessment->title : (string) $task?->title,
            'result_text' => $task !== null ? 'Hasil pengerjaan dummy.' : null,
            'revision_count' => 0,
            'attempt_number' => 1,
            'started_at' => $status === 'draft' ? null : $at->copy()->subHours(2),
            'submitted_at' => in_array($status, ['submitted', 'graded'], true) ? $at : null,
            'score' => $score,
            'feedback' => $score !== null ? 'Umpan balik dummy.' : null,
            'graded_by' => $status === 'graded' ? $grader?->id : null,
            'graded_at' => $status === 'graded' ? $at->copy()->addDay() : null,
            'status' => $status,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function taskDefinitionFor(Activity $activity, User $creator, string $title, Carbon $dueAt): TaskDefinition
    {
        return TaskDefinition::firstOrCreate(
            ['activity_id' => $activity->id, 'title' => $title],
            [
                'created_by' => $creator->id,
                'instructions' => 'Kerjakan tugas berikut dan unggah berkas sesuai instruksi fasilitator.',
                'due_at' => $dueAt,
                'grading_due_at' => $dueAt->copy()->addDays(3),
                'allowed_mimes' => ['pdf'],
                'max_size_kb' => 10240,
                'status' => 'published',
            ],
        );
    }

    private function rtlRow(Activity $activity, Application $app, ActivityClass $class, string $status, ?float $score, ?User $reviewer, Carbon $at): void
    {
        $key = ['user_id' => $app->user_id, 'activity_id' => $activity->id, 'task_type' => 'rtl'];

        if (DB::table('evaluations_and_tasks')->where($key)->exists()) {
            return;
        }

        DB::table('evaluations_and_tasks')->insert([
            'user_id' => $app->user_id,
            'activity_id' => $activity->id,
            'application_id' => $app->id,
            'activity_class_id' => $class->id,
            'evaluation_type' => 'rtl',
            'task_type' => 'rtl',
            'title' => 'Rencana Tindak Lanjut',
            'plan_text' => 'Rencana dummy: implementasi hasil belajar di sekolah.',
            'implementation_text' => $status === 'submitted' || $status === 'graded' ? 'Implementasi dummy.' : null,
            'result_text' => $status === 'graded' || $status === 'revision' ? 'Laporan dummy.' : null,
            'revision_count' => $status === 'revision' ? 1 : 0,
            'attempt_number' => 1,
            'started_at' => $at,
            'submitted_at' => in_array($status, ['submitted', 'graded', 'revision'], true) ? $at : null,
            'score' => $score,
            'feedback' => $score !== null ? 'Umpan balik RTL dummy.' : ($status === 'revision' ? 'Lengkapi bukti implementasi.' : null),
            'graded_by' => $status === 'graded' ? $reviewer?->id : null,
            'graded_at' => $status === 'graded' ? $at->copy()->addDay() : null,
            'status' => $status,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function graduationFor(Activity $activity, Application $app, bool $passed, User $decider, Carbon $at): void
    {
        if (DB::table('graduation_results')->where('application_id', $app->id)->exists()) {
            return;
        }

        $attendance = $passed ? 95.00 : 70.00;
        $postTest = $passed ? 82.50 : 55.00;
        $taskAverage = $passed ? 85.00 : 60.00;
        $preTest = $passed ? 80.00 : 60.00;

        DB::table('graduation_results')->insert([
            'activity_id' => $activity->id,
            'application_id' => $app->id,
            'attendance_pct' => $attendance,
            'pre_test_score' => $preTest,
            'pre_test_weight' => 20,
            'post_test_score' => $postTest,
            'post_test_weight' => 40,
            'task_average' => $taskAverage,
            'task_weight' => 40,
            'final_score' => round(0.2 * $preTest + 0.4 * $postTest + 0.4 * $taskAverage, 2),
            'result' => $passed ? 'passed' : 'failed',
            'reason' => $passed ? 'Memenuhi seluruh komponen kelulusan.' : 'Kehadiran dan nilai akhir di bawah ketentuan.',
            'decided_by' => $decider->id,
            'decided_at' => $at,
            'locked' => true,
            'previous_application_status' => 'active_participant',
            'min_attendance_snapshot' => 80,
            'passing_score_snapshot' => 75,
            'finalized_at' => $at,
            'finalized_by' => $decider->id,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function tteDoc(Activity $activity, User $signer, string $docType, string $state, array $options): void
    {
        $key = [
            'activity_id' => $activity->id,
            'doc_type' => $docType,
            'application_id' => $options['application_id'] ?? null,
        ];

        $finalized = in_array($state, ['signed', 'revoked'], true);
        $filePath = $finalized ? $this->dummyPdf((string) $options['title']) : null;

        $values = [
            'recipient_type' => $options['recipient_type'] ?? 'instansi',
            'source_type' => isset($options['application_id']) ? 'application' : 'activity',
            'source_id' => $options['application_id'] ?? null,
            'user_id' => $options['user_id'] ?? null,
            'tte_status' => $state,
            'review_status' => $finalized ? 'approved' : 'draft',
            'reviewed_by' => $finalized ? $signer->id : null,
            'reviewed_at' => $finalized ? now()->subDays(5) : null,
            'render_status' => $finalized ? 'rendered' : 'pending',
            'rendered_at' => $finalized ? now()->subDays(5) : null,
            'file_path' => $filePath,
            'submitted_by' => $signer->id,
            'submitted_at' => now()->subDays(6),
            'locked_at' => $finalized ? now()->subDays(5) : null,
            'signed_by' => $state === 'signed' ? $signer->id : null,
            'signed_at' => $state === 'signed' ? now()->subDays(4) : null,
            'revoked_by' => $state === 'revoked' ? $signer->id : null,
            'revoked_at' => $state === 'revoked' ? now()->subDays(2) : null,
            'revocation_reason' => $state === 'revoked' ? 'Ganti nomor karena salah administrasi.' : null,
            'distributed_at' => $state === 'signed' && ($options['distributed'] ?? false) ? now()->subDays(3) : null,
            'updated_at' => now(),
        ];

        $existing = DB::table('tte_documents')->where($key)->first();

        if ($existing !== null) {
            DB::table('tte_documents')->where('id', $existing->id)->update($values);

            return;
        }

        $service = app(DocumentNumberService::class);
        $number = $service->nextCertificateNumber($activity, $docType);

        $id = DB::table('tte_documents')->insertGetId(array_merge($key, [
            'document_number' => $number,
            'verification_code' => $service->generateVerificationCode(),
            'verification_url' => url('/verifikasi/'.$number),
            'payload' => json_encode(['title' => $options['title']]),
            'created_at' => now(),
        ], $values));

        if ($state === 'signed' && ($options['distributed'] ?? false)) {
            DB::table('outgoing_mail_registers')->updateOrInsert(
                ['tte_document_id' => $id],
                [
                    'activity_id' => $activity->id,
                    'doc_type' => $docType,
                    'year' => (int) now()->year,
                    'sequence' => DB::table('outgoing_mail_registers')->where('doc_type', $docType)->where('year', now()->year)->count() + 1,
                    'number' => $number,
                    'classification_code' => '000',
                    'subject' => (string) ($options['subject'] ?? $options['title']),
                    'recipient' => (string) ($options['recipient'] ?? '-'),
                    'registered_by' => $signer->id,
                    'registered_at' => now()->subDays(3),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function activityDocumentFor(Activity $activity, string $category, string $title, string $reviewStatus, User $admin): void
    {
        $path = $this->dummyPdf($title.' '.$activity->code);
        $absolute = Storage::disk('private')->path($path);

        DB::table('activity_documents')->updateOrInsert(
            ['activity_id' => $activity->id, 'title' => $title],
            [
                'category' => $category,
                'review_status' => $reviewStatus,
                'reviewed_by' => $reviewStatus === 'approved' ? $admin->id : null,
                'reviewed_at' => $reviewStatus === 'approved' ? now()->subDays(10) : null,
                'path' => $path,
                'original_name' => Str::slug($title).'.pdf',
                'mime' => 'application/pdf',
                'size' => filesize($absolute),
                'sha256' => hash_file('sha256', $absolute),
                'uploaded_by' => $admin->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function minuteFor(Activity $activity, ClassSession $session, string $title, User $signer): void
    {
        $path = $this->dummyPdf($title.' '.$activity->code);
        $absolute = Storage::disk('private')->path($path);

        DB::table('activity_minutes')->updateOrInsert(
            ['activity_id' => $activity->id, 'class_session_id' => $session->id],
            [
                'type' => 'notula',
                'title' => $title.' - '.$session->title,
                'content' => 'Notula dummy: jalannya sesi, diskusi, dan kesimpulan.',
                'file_path' => $path,
                'original_name' => Str::slug($title).'.pdf',
                'mime' => 'application/pdf',
                'size' => filesize($absolute),
                'sha256' => hash_file('sha256', $absolute),
                'signed_by' => $signer->id,
                'signed_at' => $session->ends_at,
                'created_by' => $signer->id,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function archiveFor(Activity $activity, User $admin): void
    {
        $path = $this->dummyPdf('Arsip Kegiatan '.$activity->code);
        $absolute = Storage::disk('private')->path($path);

        DB::table('archive_bundles')->updateOrInsert(
            ['activity_id' => $activity->id],
            [
                'created_by' => $admin->id,
                'sinde_reference' => 'SINDE/'.$activity->code,
                'archive_number' => 'ARS/'.$activity->code.'/'.now()->year,
                'verification_status' => 'verified',
                'verified_by' => $admin->id,
                'verified_at' => now()->subDay(),
                'file_path' => $path,
                'checksum' => hash_file('sha256', $absolute),
                'manifest' => json_encode(['dokumen' => 5, 'notula' => 3, 'sertifikat' => 7]),
                'archived_at' => now()->subDays(2),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function dummyPdf(string $title): string
    {
        $path = 'dummy-sipk/'.Str::slug($title).'.pdf';

        if (! Storage::disk('private')->exists($path)) {
            Storage::disk('private')->put($path, $this->minimalPdf($title));
        }

        return $path;
    }

    private function dummyPng(string $name): string
    {
        $path = 'dummy-sipk/'.Str::slug($name).'.png';

        if (! Storage::disk('private')->exists($path)) {
            Storage::disk('private')->put($path, base64_decode(self::PIXEL_PNG));
        }

        return $path;
    }

    private function minimalPdf(string $title): string
    {
        $safe = addcslashes($title, '\\()');
        $stream = "BT /F1 16 Tf 72 770 Td ($safe) Tj ET";

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ([
            '<</Type/Catalog/Pages 2 0 R>>',
            '<</Type/Pages/Kids[3 0 R]/Count 1>>',
            '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
            '<</Length '.strlen($stream).">>\nstream\n$stream\nendstream",
            '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
        ] as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        return $pdf."trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n$xrefOffset\n%%EOF";
    }
}
