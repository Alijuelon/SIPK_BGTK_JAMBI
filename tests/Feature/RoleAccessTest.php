<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function seederAccount(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('lets every seeded account access its own role dashboard', function (string $email, string $path) {
    $this->actingAs(seederAccount($email))->get($path)->assertOk();
})->with([
    ['super.admin@sipk.test', '/super-admin'],
    ['admin.bgtk@sipk.test', '/admin-bgtk'],
    ['pimpinan.kasubbag@sipk.test', '/pimpinan'],
    ['panitia.pj@sipk.test', '/panitia/pj'],
    ['panitia.ketua@sipk.test', '/panitia/ketua'],
    ['panitia.anggota@sipk.test', '/panitia/anggota'],
    ['panitia.keuangan@sipk.test', '/panitia/keuangan'],
    ['fasilitator.1@sipk.test', '/fasilitator'],
    ['fasilitator.2@sipk.test', '/fasilitator'],
    ['panitia.fasilitator@sipk.test', '/panitia'],
    ['peserta@sipk.test', '/dashboard'],
]);

it('denies access to other role areas', function () {
    $peserta = seederAccount('peserta@sipk.test');
    $admin = seederAccount('admin.bgtk@sipk.test');
    $panitia = seederAccount('panitia.ketua@sipk.test');
    $superAdmin = seederAccount('super.admin@sipk.test');
    $keuangan = seederAccount('panitia.keuangan@sipk.test');

    $this->actingAs($peserta)->get('/admin-bgtk')->assertForbidden();
    $this->actingAs($peserta)->get('/panitia')->assertForbidden();
    $this->actingAs($peserta)->get('/super-admin')->assertForbidden();
    $this->actingAs($admin)->get('/super-admin')->assertForbidden();
    $this->actingAs($admin)->get('/pimpinan')->assertForbidden();
    $this->actingAs($panitia)->get('/admin-bgtk')->assertForbidden();
    $this->actingAs($superAdmin)->get('/admin-bgtk')->assertForbidden();
    $this->actingAs($keuangan)->get('/admin-bgtk')->assertForbidden();
    $this->actingAs($keuangan)->get('/panitia/pj')->assertForbidden();
    $this->actingAs($panitia)->get('/panitia/keuangan')->assertForbidden();
});

it('serves all PJ menu destinations only to a user assigned as PJ', function () {
    $pj = seederAccount('panitia.pj@sipk.test');
    $ketua = seederAccount('panitia.ketua@sipk.test');

    foreach (['kegiatan', 'monitoring', 'persetujuan', 'evaluasi', 'arsip'] as $section) {
        $this->actingAs($pj)->get("/panitia/pj/{$section}")->assertOk();
        $this->actingAs($ketua)->get("/panitia/pj/{$section}")->assertForbidden();
    }
});

it('lets a multi-role account use both role areas and switch active role from a real DB role', function () {
    $multi = seederAccount('panitia.fasilitator@sipk.test');

    $this->actingAs($multi)->get('/fasilitator/kelas')->assertOk();

    $this->actingAs($multi)
        ->post('/pilih-peran', ['role' => 'fasilitator'])
        ->assertRedirect('/fasilitator');

    expect(session('active_role'))->toBe('fasilitator');

    $this->actingAs($multi)->post('/pilih-peran', ['role' => 'super_admin'])->assertForbidden();
});

it('redirects a first-login account to the mandatory password change page', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'otp_verified_at' => now(),
        'must_change_password' => true,
        'two_factor_confirmed_at' => now(),
    ]);
    $user->roles()->create(['role' => 'admin_bgtk']);

    $this->actingAs($user)->get('/admin-bgtk')->assertRedirect('/ganti-kata-sandi');
    $this->actingAs($user)->get('/ganti-kata-sandi')->assertOk();

    $this->actingAs($user)
        ->put('/ganti-kata-sandi', [
            'current_password' => 'password',
            'password' => 'KataSandiBaru-2026!',
            'password_confirmation' => 'KataSandiBaru-2026!',
        ])
        ->assertRedirect('/admin-bgtk');

    expect($user->fresh()->must_change_password)->toBeFalse();
    $this->actingAs($user->fresh())->get('/admin-bgtk')->assertOk();
});

it('requires TOTP after a real form login for seeded accounts and lands on the role dashboard', function () {
    $secret = (string) config('sipk.seed.two_factor_secret');
    expect($secret)->not->toBe('');

    $this->post('/login', [
        'email' => 'admin.bgtk@sipk.test',
        'password' => config('sipk.seed.default_password'),
    ])->assertRedirect('/two-factor-challenge');

    $code = app(Google2FA::class)->getCurrentOtp(DevDataSeeder::twoFactorSecretFor($secret, 'admin.bgtk@sipk.test'));

    $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/admin-bgtk');
    $this->assertAuthenticated();
    expect(session('active_role'))->toBe('admin_bgtk');
});

it('exposes the correct role home for the multi-role account after login', function () {
    $secret = (string) config('sipk.seed.two_factor_secret');

    $this->post('/login', [
        'email' => 'panitia.fasilitator@sipk.test',
        'password' => config('sipk.seed.default_password'),
    ])->assertRedirect('/two-factor-challenge');

    $code = app(Google2FA::class)->getCurrentOtp(DevDataSeeder::twoFactorSecretFor($secret, 'panitia.fasilitator@sipk.test'));
    $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/panitia');
    expect(session('active_role'))->toBe('panitia');
});
