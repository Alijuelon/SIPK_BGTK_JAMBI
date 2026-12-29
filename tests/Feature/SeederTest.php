<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevDataSeeder;
use Database\Seeders\SystemAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function withEnvValue(string $key, ?string $value, Closure $callback): mixed
{
    $original = getenv($key);
    if ($value === null) {
        putenv($key);
    } else {
        putenv($key.'='.$value);
    }
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;

    try {
        return $callback();
    } finally {
        if ($original === false) {
            putenv($key);
        } else {
            putenv($key.'='.$original);
        }
        if ($original === false) {
            unset($_ENV[$key], $_SERVER[$key]);
        } else {
            $_ENV[$key] = $original;
            $_SERVER[$key] = $original;
        }
    }
}

it('runs DatabaseSeeder idempotently with real development accounts', function () {
    $this->seed(DatabaseSeeder::class);

    $counts = [
        'users' => User::count(),
        'roles' => DB::table('user_roles')->count(),
        'activities' => Activity::count(),
        'applications' => DB::table('applications')->count(),
        'gtk_profiles' => DB::table('gtk_profiles')->count(),
    ];

    $this->seed(DatabaseSeeder::class);

    expect([User::count(), DB::table('user_roles')->count(), Activity::count(), DB::table('applications')->count(), DB::table('gtk_profiles')->count()])
        ->toBe(array_values($counts));

    $expected = [
        'super.admin@sipk.test' => 'super_admin',
        'admin.bgtk@sipk.test' => 'admin_bgtk',
        'pimpinan.kasubbag@sipk.test' => 'pimpinan',
        'panitia.pj@sipk.test' => 'panitia',
        'panitia.ketua@sipk.test' => 'panitia',
        'panitia.anggota@sipk.test' => 'panitia',
        'panitia.keuangan@sipk.test' => 'panitia',
        'fasilitator.1@sipk.test' => 'fasilitator',
        'fasilitator.2@sipk.test' => 'fasilitator',
        'peserta@sipk.test' => 'peserta',
    ];

    foreach ($expected as $email => $role) {
        $user = User::where('email', $email)->first();
        expect($user)->not->toBeNull("Akun {$email} tidak dibuat");
        expect($user->email_verified_at)->not->toBeNull()
            ->and($user->phone_verified_at)->not->toBeNull()
            ->and($user->is_active)->toBeTrue()
            ->and($user->hasRole($role))->toBeTrue();
    }

    $multi = User::where('email', 'panitia.fasilitator@sipk.test')->firstOrFail();
    expect($multi->hasRole('panitia'))->toBeTrue()->and($multi->hasRole('fasilitator'))->toBeTrue();

    expect(DB::table('users')->where('email', 'like', '%@demo.local')->count())->toBe(0);

    $statuses = Activity::pluck('status')->unique()->all();
    foreach (['draft', 'pending_approval', 'approved', 'open', 'ongoing', 'completed'] as $status) {
        expect($statuses)->toContain($status);
    }
});

it('fails clearly when SEED_DEFAULT_PASSWORD is empty', function () {
    $original = config('sipk.seed.default_password');
    config(['sipk.seed.default_password' => '']);

    try {
        expect(fn () => (new DevDataSeeder)->run())->toThrow(RuntimeException::class, 'SEED_DEFAULT_PASSWORD');
    } finally {
        config(['sipk.seed.default_password' => $original]);
    }

    expect(User::count())->toBe(0);
});

it('never creates development accounts in production and fails when super admin env is missing', function () {
    app()->detectEnvironment(fn () => 'production');

    $originalEmail = config('sipk.seed.superadmin_email');
    $originalPassword = config('sipk.seed.superadmin_password');
    config(['sipk.seed.superadmin_email' => '', 'sipk.seed.superadmin_password' => '']);

    expect(fn () => (new SystemAccountSeeder)->run())->toThrow(RuntimeException::class, 'SEED_SUPERADMIN_EMAIL');

    config(['sipk.seed.superadmin_email' => 'pemilik@instansi.go.id', 'sipk.seed.superadmin_password' => 'SangatRahasia-2026!']);

    try {
        (new DatabaseSeeder)->run();

        expect(User::where('email', 'like', '%@sipk.test')->count())->toBe(0)
            ->and(DB::table('user_roles')->where('role', 'super_admin')->count())->toBe(1)
            ->and(Activity::count())->toBe(0);

        $admin = User::where('email', 'pemilik@instansi.go.id')->firstOrFail();
        expect($admin->must_change_password)->toBeTrue()
            ->and($admin->two_factor_confirmed_at)->toBeNull()
            ->and($admin->hasRole('super_admin'))->toBeTrue();

        // Idempoten: jalankan lagi tidak membuat duplikat atau mereset kata sandi.
        (new DatabaseSeeder)->run();
        expect(User::count())->toBe(1)
            ->and(DB::table('user_roles')->count())->toBe(1)
            ->and(User::where('email', 'pemilik@instansi.go.id')->firstOrFail()->must_change_password)->toBeTrue();
    } finally {
        config(['sipk.seed.superadmin_email' => $originalEmail, 'sipk.seed.superadmin_password' => $originalPassword]);
    }
});

it('enforces 2FA by default and always in production even if config is disabled', function () {
    $defaultConfig = withEnvValue('ENFORCE_2FA', null, fn () => require base_path('config/sipk.php'));
    expect($defaultConfig['enforce_2fa'])->toBeTrue();

    config(['sipk.enforce_2fa' => true]);

    $user = User::factory()->create(['is_active' => true, 'otp_verified_at' => now()]);
    $user->roles()->create(['role' => 'admin_bgtk']);

    app()->detectEnvironment(fn () => 'local');
    $this->actingAs($user)->get('/admin-bgtk')->assertRedirect('/settings/security');

    config(['sipk.enforce_2fa' => false]);
    $this->actingAs($user)->get('/admin-bgtk')->assertOk();

    app()->detectEnvironment(fn () => 'production');
    config(['sipk.enforce_2fa' => false]);
    $this->actingAs($user)->get('/admin-bgtk')->assertRedirect('/settings/security');
});

it('does not contain hardcoded credentials or demo accounts in application source', function () {
    $roots = ['app', 'routes', 'resources/js', 'database/seeders'];
    $forbidden = ['DEMO_PASSWORD', '@demo.local', 'demo-login', 'DemoAccountDirectory', 'DemoLoginController'];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root)));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! in_array($file->getExtension(), ['php', 'vue', 'ts', 'js'], true)) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            foreach ($forbidden as $needle) {
                expect($content)->not->toContain($needle, "{$file->getPathname()} masih memuat {$needle}");
            }

            if ($root !== 'database/seeders') {
                expect($content)->not->toContain('@sipk.test', "{$file->getPathname()} memuat akun dev");
            }

            expect(preg_match('/Hash::make\(\s*[\'"]/', $content))->toBe(0, "{$file->getPathname()} memuat kata sandi hardcoded");
            expect(preg_match('/env\([\'"]SEED_[A-Z_]+[\'"]\s*,\s*[\'"][^\'"]+[\'"]\)/', $content))->toBe(0, "{$file->getPathname()} memuat nilai bawaan untuk env SEED_*");
        }
    }

    foreach (['README.md', 'docs/SEEDING.md'] as $doc) {
        $path = base_path($doc);
        if (! is_file($path)) {
            continue;
        }
        $content = file_get_contents($path);
        expect(preg_match('/SEED_(DEFAULT|SUPERADMIN)_PASSWORD=[^\s`\'"]*[A-Za-z0-9]/', $content))->toBe(0, "{$doc} memuat kata sandi nyata");
    }
});
