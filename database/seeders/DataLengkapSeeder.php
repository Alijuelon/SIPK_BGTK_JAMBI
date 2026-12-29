<?php

namespace Database\Seeders;

use App\Http\Controllers\FinanceController;
use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\User;
use App\Services\ArchiveService;
use App\Services\PanitiaDummyDataService;
use App\Services\PersonalDummyDataService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Satu seeder untuk semua data contoh: akun setiap peran, kegiatan di setiap
 * tahap, dan isi semua menu. Isi menu memakai layanan yang sama dengan tombol
 * "Isi Dummy", sehingga hasilnya sama dengan mengisinya lewat aplikasi.
 *
 * Tidak menghapus apa pun dan aman dijalankan ulang; akun yang sudah ada
 * dibiarkan utuh, termasuk kata sandinya.
 *
 * php artisan db:seed --class=DataLengkapSeeder
 */
class DataLengkapSeeder extends Seeder
{
    /** kunci => [email, nama, peran] */
    private const STAFF = [
        'super_admin' => ['super.admin@sipk.test', 'Super Admin', 'super_admin'],
        'admin' => ['admin.bgtk@sipk.test', 'Admin BGTK', 'admin_bgtk'],
        'pimpinan' => ['pimpinan@sipk.test', 'Pimpinan Balai', 'pimpinan'],
        'pj' => ['agus.setiawan@bgtk.go.id', 'Agus Setiawan', 'panitia'],
        'ketua' => ['dedi.supriadi@bgtk.go.id', 'Dedi Supriadi', 'panitia'],
        'anggota' => ['nurul.aini@bgtk.go.id', 'Nurul Aini', 'panitia'],
        'keuangan' => ['rina.marlina@bgtk.go.id', 'Rina Marlina', 'panitia'],
        'fasilitator' => ['hendra.gunawan@bgtk.go.id', 'Hendra Gunawan', 'fasilitator'],
    ];

    /**
     * email => nama. Cukup untuk 10 peserta tetap, 3 pendaftar menunggu
     * verifikasi, dan 3 pendaftar menunggu persetujuan pada satu kegiatan.
     */
    private const PARTICIPANTS = [
        'agus.salim@gmail.com' => 'Agus Salim',
        'ahmad.fauzi@gmail.com' => 'Ahmad Fauzi',
        'budi.santoso@gmail.com' => 'Budi Santoso',
        'dewi.lestari@gmail.com' => 'Dewi Lestari',
        'eco.pratama@gmail.com' => 'Eko Pratama',
        'fajar.nugroho@gmail.com' => 'Fajar Nugroho',
        'intan.permata@gmail.com' => 'Intan Permata',
        'mega.wulandari@gmail.com' => 'Mega Wulandari',
        'ratna.sari@gmail.com' => 'Ratna Sari',
        'rian.simanjuntak@gmail.com' => 'Rian Simanjuntak',
        'siti.aminah@gmail.com' => 'Siti Aminah',
        'yuli.harmita@gmail.com' => 'Yuli Harmita',
        'peserta.13@sipk.test' => 'Peserta Contoh 13',
        'peserta.14@sipk.test' => 'Peserta Contoh 14',
        'peserta.15@sipk.test' => 'Peserta Contoh 15',
        'peserta.16@sipk.test' => 'Peserta Contoh 16',
    ];

    private const COMPLETED_PARTICIPANTS = 10;

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<int, User> */
    private array $participants = [];

    private Request $request;

    public function __construct(
        private readonly PersonalDummyDataService $personal,
        private readonly PanitiaDummyDataService $panitia,
    ) {}

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DataLengkapSeeder hanya untuk local/testing.');
        }
        $password = (string) config('sipk.seed.default_password', '');
        if ($password === '') {
            throw new RuntimeException('SEED_DEFAULT_PASSWORD wajib diisi untuk menjalankan DataLengkapSeeder. Lihat docs/SEEDING.md.');
        }

        $this->call(RoleSeeder::class);

        DB::transaction(function () use ($password) {
            $this->seedAccounts(Hash::make($password));

            $this->request = Request::create('/');
            $this->request->setUserResolver(fn () => $this->staff['keuangan']);
            $this->personal->useTeam(array_map(
                fn (User $user) => (string) $user->id,
                array_intersect_key($this->staff, array_flip(['pj', 'ketua', 'anggota', 'keuangan'])),
            ));

            $this->seedCompleted();
            $this->seedClosing();
            $this->seedRunning();
            $this->seedOpenPrograms();
            $this->personal('pimpinan', 'persetujuan', $this->staff['pimpinan']);
            $this->seedDraft();
            $this->personal('fasilitator', 'pembayaran', $this->staff['fasilitator']);
        });
        Auth::forgetUser();
    }

    private function seedAccounts(string $passwordHash): void
    {
        $serial = 0;
        foreach (self::STAFF as $key => [$email, $name, $role]) {
            $this->staff[$key] = $this->account($email, $name, $role, $passwordHash, ++$serial);
        }
        foreach (self::PARTICIPANTS as $email => $name) {
            $this->participants[] = $this->account($email, $name, 'peserta', $passwordHash, ++$serial);
        }

        $schoolId = $this->school();
        foreach ([$this->staff['fasilitator'], ...$this->participants] as $index => $user) {
            if (DB::table('gtk_profiles')->where('user_id', $user->id)->exists()) {
                continue;
            }
            $number = str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
            DB::table('gtk_profiles')->insert([
                'user_id' => $user->id,
                'name' => $user->name,
                'nuptk' => '0000000000000'.$number,
                'nip' => '198501012010011'.$number,
                'employment_status' => 'PNS',
                'rank_grade' => 'III/a',
                'position' => $index === 0 ? 'Widyaiswara' : 'Guru Kelas',
                'school_id' => $schoolId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function account(string $email, string $name, string $role, string $passwordHash, int $serial): User
    {
        $user = User::where('email', $email)->first();
        if ($user === null) {
            $phone = '08990000'.str_pad((string) $serial, 4, '0', STR_PAD_LEFT);
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $passwordHash,
                'email_verified_at' => now(),
                'phone' => User::where('phone', $phone)->exists() ? null : $phone,
                'phone_verified_at' => now(),
                'consent_at' => now(),
                'is_active' => true,
                'must_change_password' => false,
                'otp_verified_at' => now(),
                'gtk_check_verified_at' => now(),
                'leadership_position' => $role === 'pimpinan' ? 'kasubbag' : null,
                'tipe_user' => match ($role) {
                    'panitia', 'fasilitator' => 'internal',
                    'peserta' => 'masyarakat',
                    default => null,
                },
            ] + $this->twoFactor($email))->save();
        }
        $user->roles()->firstOrCreate(['role' => $role]);

        return $user;
    }

    /** @return array<string, mixed> kosong bila SEED_2FA=false atau tanpa master secret */
    private function twoFactor(string $email): array
    {
        $master = trim((string) config('sipk.seed.two_factor_secret', ''));
        if ($master === '' || ! config('sipk.seed.seed_two_factor', true)) {
            return [];
        }

        return [
            'two_factor_secret' => Crypt::encrypt(DevDataSeeder::twoFactorSecretFor($master, $email)),
            'two_factor_recovery_codes' => Crypt::encrypt((string) json_encode([])),
            'two_factor_confirmed_at' => now(),
        ];
    }

    private function school(): int
    {
        $existing = DB::table('schools')->where('code', 'DUMMY-SD-01')->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('schools')->insertGetId([
            'code' => 'DUMMY-SD-01',
            'name' => 'SD Contoh 01',
            'region_id' => DB::table('regions')->where('code', '15')->value('id'),
            'education_level_id' => DB::table('education_levels')->where('code', 'SD')->value('id'),
            'address' => 'Jambi',
            'status' => 'active',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Selesai: nilai, kelulusan, sertifikat, laporan, dan nominatif yang sudah dibayar. */
    private function seedCompleted(): void
    {
        foreach (array_slice($this->participants, 0, self::COMPLETED_PARTICIPANTS) as $user) {
            $this->personal('peserta', 'sertifikat', $user);
        }
        $this->personal('fasilitator', 'riwayat', $this->staff['fasilitator']);

        $activity = $this->latest('DUMMY-SELESAI');
        if (DB::table('nominative_lists')->where('activity_id', $activity->id)->where('status', 'paid')->exists()) {
            return;
        }
        $this->fillFinance($activity);
        $this->transition($activity, 'verified');
        $this->menu($activity, 'keuangan', 'pencairan');
        $this->transition($activity, 'paid');
        $activity->update([
            'final_report_path' => app(ArchiveService::class)->generateFinalReport($activity),
            'final_report_status' => 'approved',
            'final_report_submitted_at' => $activity->graduation_finalized_at,
            'final_report_approved_at' => $activity->completed_at,
            'final_report_approved_by' => $this->staff['pimpinan']->id,
        ]);
    }

    /** Pelaksanaan sudah usai: semua menu panitia terisi, PJ tinggal memfinalkan dan Keuangan tinggal membayar. */
    private function seedClosing(): void
    {
        if (Activity::where('code', 'like', 'DUMMY-PENUTUPAN%')->exists()) {
            return;
        }

        $activity = $this->personal->createActivity('DUMMY-PENUTUPAN', 'Kegiatan Dummy Penutupan', $this->staff['admin'], [
            'starts_at' => today()->subDays(7),
            'ends_at' => today()->subDays(3),
            'registration_opens_at' => today()->subDays(30),
            'registration_closes_at' => today()->subDays(14),
        ] + $this->personal->approved('ongoing'));

        $this->fillFinance($activity);
        $this->menu($activity, 'anggota', 'info');
        $this->menu($activity, 'anggota', 'operasional-kelas');
        $this->menu($activity, 'anggota', 'nilai');
        $this->classMenus($activity, ['rtl']);
        $this->menu($activity, 'ketua', 'pengaturan');
        $this->menu($activity, 'ketua', 'monitoring-kelas');
        $this->menu($activity, 'ketua', 'pengesahan');
        $this->menu($activity, 'pj', 'pengesahan');
        $this->transition($activity, 'verified');
        $this->menu($activity, 'keuangan', 'pencairan');
    }

    /** Sedang berjalan: jawaban menunggu dinilai fasilitator dan presensi menunggu validasi. */
    private function seedRunning(): void
    {
        $user = $this->participants[0];
        if (! Activity::where('code', 'like', 'DUMMY-BERJALAN%')->where('status', 'ongoing')->exists()) {
            $activity = $this->personal->createActivity('DUMMY-BERJALAN', 'Kegiatan Dummy Berjalan', $this->staff['admin'], [
                'starts_at' => today()->subDay(),
                'ends_at' => today()->addDays(3),
                'registration_opens_at' => today()->subDays(20),
                'registration_closes_at' => today()->subDays(5),
            ] + $this->personal->approved('ongoing'));

            // Keuangan lebih dulu: daftar 10 peserta tetap dibentuk di sini.
            $this->fillFinance($activity);
            $this->menu($activity, 'anggota', 'info');
            $this->menu($activity, 'anggota', 'operasional-kelas');
            $this->classMenus($activity, ['kelas', 'materi', 'bank-soal', 'tugas', 'penilaian']);
        }

        $this->personal('fasilitator', 'kelas', $this->staff['fasilitator']);
        $this->personal('peserta', 'kegiatan-saya', $user);
        foreach (Application::with('user')->where('activity_id', $this->latest('DUMMY-BERJALAN')->id)->orderBy('id')->get() as $application) {
            if ($application->user !== null) {
                $this->personal('peserta', 'surat', $application->user);
            }
        }
    }

    /** Pendaftaran dibuka: program luring berisi antrean pendaftar, program daring masih kosong. */
    private function seedOpenPrograms(): void
    {
        $this->personal('peserta', 'program', $this->participants[0]);
        $activity = $this->latest('DUMMY-PROGRAM-LURING');
        $this->menu($activity, 'anggota', 'peserta');
        $this->menu($activity, 'ketua', 'peserta');
    }

    /** Draf baru: KAK menunggu PJ dan surat menunggu diproses Admin. */
    private function seedDraft(): void
    {
        if (! Activity::where('code', 'like', 'DUMMY-KEGIATAN%')->exists()) {
            $this->personal('admin_bgtk', 'kegiatan', $this->staff['admin']);
        }
        $activity = $this->latest('DUMMY-KEGIATAN');
        if ($activity->status === 'draft') {
            $this->menu($activity, 'ketua', 'pengaturan');
        }
    }

    /** RAB tervalidasi, SPJ, dan nominatif draf. */
    private function fillFinance(Activity $activity): void
    {
        $this->menu($activity, 'keuangan', 'rab');
        if ($activity->budget_validated_at === null) {
            $activity->update(['budget_validated_at' => now(), 'budget_validated_by' => $this->staff['keuangan']->id]);
        }
        $this->menu($activity, 'keuangan', 'verifikasi-spj');
        $this->menu($activity, 'keuangan', 'nominatif');
    }

    /** Lewat alur asli agar status, realisasi pagu, dan audit ikut tercatat. */
    private function transition(Activity $activity, string $status): void
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        if ($list === null || $list->status === $status) {
            return;
        }

        Auth::setUser($this->staff['keuangan']);
        $request = Request::create('/', 'PATCH', ['status' => $status]);
        $request->setUserResolver(fn () => $this->staff['keuangan']);
        app(FinanceController::class)->transitionNominative($request, (int) $activity->id, (int) $list->id);
    }

    private function menu(Activity $activity, string $position, string $menu): void
    {
        $this->panitia->fillMenu($this->request, $activity, $this->staff[$position], $position, $menu);
    }

    /** @param list<string> $menus */
    private function classMenus(Activity $activity, array $menus): void
    {
        $class = ActivityClass::where('activity_id', $activity->id)->orderBy('id')->firstOrFail();
        foreach ($menus as $menu) {
            $this->panitia->fillClassMenu($activity, $class, $this->staff['fasilitator'], $menu);
        }
    }

    private function personal(string $role, string $menu, User $user): void
    {
        $this->personal->fill($this->request, $user, $role, $menu);
    }

    private function latest(string $prefix): Activity
    {
        return Activity::where('code', 'like', $prefix.'%')->latest('id')->firstOrFail();
    }
}
