<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function roleLoginUser(array $roles, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'is_active' => true,
        'must_change_password' => false,
        'otp_verified_at' => now(),
        'gtk_check_verified_at' => now(),
    ], $attributes));

    foreach ($roles as $role) {
        $user->roles()->create(['role' => $role]);
    }

    return $user;
}

it('redirects every role to its own dashboard after login', function (string $role, string $path) {
    $user = roleLoginUser([$role]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect($path);
    expect($user->fresh()->last_active_role)->toBe($role);
    expect(session('active_role'))->toBe($role);
})->with([
    ['super_admin', '/super-admin'],
    ['admin_bgtk', '/admin-bgtk'],
    ['pimpinan', '/pimpinan'],
    ['panitia', '/panitia'],
    ['fasilitator', '/fasilitator'],
    ['arsiparis', '/arsip'],
    ['peserta', '/dashboard'],
]);

it('sends a panitia with a committee assignment to the panitia dashboard on first login', function () {
    $user = roleLoginUser(['panitia']);
    $activity = \App\Models\Activity::factory()->create(['status' => 'open']);
    \Illuminate\Support\Facades\DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'position' => 'ketua',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/panitia');

    $this->get('/panitia')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Dashboard'));
});

it('ignores the intended URL and always lands on the role dashboard', function () {
    $user = roleLoginUser(['peserta']);

    $this->withSession(['url.intended' => '/admin-bgtk'])
        ->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('uses the last active role stored in the database for multi-role users', function () {
    $user = roleLoginUser(['panitia', 'fasilitator'], ['last_active_role' => 'fasilitator']);
    $activity = \App\Models\Activity::factory()->create();
    \App\Models\ClassSession::create([
        'activity_id' => $activity->id,
        'title' => 'Sesi Uji',
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret',
        'facilitator_id' => $user->id,
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/fasilitator');

    expect(session('active_role'))->toBe('fasilitator');
});

it('falls back to panitia when a multi-role user has no teaching assignment', function () {
    $user = roleLoginUser(['panitia', 'fasilitator'], ['last_active_role' => 'fasilitator']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/panitia');

    expect(session('active_role'))->toBe('panitia');
});

it('falls back to the highest priority role when no stored role is valid', function (?string $stored) {
    $user = roleLoginUser(['fasilitator', 'panitia'], ['last_active_role' => $stored]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/panitia');

    expect($user->fresh()->last_active_role)->toBe('panitia');
})->with([null, 'super_admin', 'peserta']);

it('remembers a role switch across logout and login', function () {
    $user = roleLoginUser(['panitia', 'fasilitator'], ['last_active_role' => 'panitia']);
    $activity = \App\Models\Activity::factory()->create();
    \App\Models\ClassSession::create([
        'activity_id' => $activity->id,
        'title' => 'Sesi Uji',
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret',
        'facilitator_id' => $user->id,
    ]);

    $this->actingAs($user)
        ->post('/pilih-peran', ['role' => 'fasilitator'])
        ->assertRedirect('/fasilitator');

    expect($user->fresh()->last_active_role)->toBe('fasilitator');

    $this->post('/logout');

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/fasilitator');
});

it('lets a participant with unfinished OTP or GTK check land on the dashboard with onboarding flags', function () {
    $user = roleLoginUser(['peserta'], [
        'otp_verified_at' => null,
        'gtk_check_verified_at' => null,
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('onboarding.needs_otp', true)
            ->where('onboarding.needs_gtk_check', true)
            ->where('auth.user.otp_verified_at', null));
});

it('keeps the mandatory password change gate before the role dashboard', function () {
    $user = roleLoginUser(['admin_bgtk'], ['must_change_password' => true]);

    $this->withSession(['url.intended' => '/admin-bgtk'])
        ->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('password.change'));

    expect($user->fresh()->last_active_role)->toBe('admin_bgtk');
});

it('keeps the two factor challenge gate after password verification', function () {
    $user = roleLoginUser(['admin_bgtk'], [
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code'])),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/two-factor-challenge');

    expect($user->fresh()->last_active_role)->toBeNull();
    $this->assertGuest();
});

it('rejects inactive accounts at login', function () {
    $user = roleLoginUser(['peserta'], ['is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect($user->fresh()->last_active_role)->toBeNull();
});
