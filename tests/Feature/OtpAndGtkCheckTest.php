<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function otpCodeFor(User $user): string
{
    $record = DB::table('otp_verifications')->where('user_id', $user->id)->orderByDesc('id')->first();

    // Kode asli tidak disimpan; ganti hash dengan kode yang diketahui untuk pengujian.
    DB::table('otp_verifications')->where('id', $record->id)->update(['code_hash' => Hash::make('654321')]);

    return '654321';
}

it('issues hashed OTP on first visit and verifies the code', function () {
    $user = User::factory()->create(['otp_verified_at' => null]);

    $this->actingAs($user)->get('/verifikasi-otp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Otp')->where('destination', fn ($value) => str_contains($value, '••')));

    $record = DB::table('otp_verifications')->where('user_id', $user->id)->first();
    expect($record)->not->toBeNull();
    expect($record->code_hash)->not->toBe('123456');
    expect((int) $record->attempts)->toBe(0);
    expect($record->expires_at)->not->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'otp.sent')->where('user_id', $user->id)->exists())->toBeTrue();

    $code = otpCodeFor($user);

    $this->actingAs($user)->post('/verifikasi-otp', ['code' => '000000'])
        ->assertSessionHasErrors('code');
    expect((int) DB::table('otp_verifications')->where('user_id', $user->id)->value('attempts'))->toBe(1);

    $this->actingAs($user)->post('/verifikasi-otp', ['code' => $code])
        ->assertRedirect('/cek-gtk');
    expect($user->fresh()->otp_verified_at)->not->toBeNull();
    expect(DB::table('otp_verifications')->where('user_id', $user->id)->value('verified_at'))->not->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'otp.verified')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('rejects expired OTP and blocks after maximum attempts', function () {
    $user = User::factory()->create(['otp_verified_at' => null]);
    $this->actingAs($user)->get('/verifikasi-otp');

    DB::table('otp_verifications')->where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);
    $this->actingAs($user)->post('/verifikasi-otp', ['code' => '654321'])
        ->assertSessionHasErrors('code');
    expect($user->fresh()->otp_verified_at)->toBeNull();

    $user2 = User::factory()->create(['otp_verified_at' => null]);
    $this->actingAs($user2)->get('/verifikasi-otp');
    $code = otpCodeFor($user2);

    DB::table('otp_verifications')->where('user_id', $user2->id)->update(['attempts' => 5]);
    $this->actingAs($user2)->post('/verifikasi-otp', ['code' => $code])
        ->assertSessionHasErrors('code');
    expect($user2->fresh()->otp_verified_at)->toBeNull();
});

it('redirects verified user from OTP page to cek-gtk and resends with rate limiting', function () {
    $verified = User::factory()->create(['otp_verified_at' => now()]);
    $this->actingAs($verified)->get('/verifikasi-otp')->assertRedirect('/cek-gtk');

    $user = User::factory()->create(['otp_verified_at' => null]);
    $this->actingAs($user)->post('/verifikasi-otp/kirim-ulang', ['channel' => 'email'])->assertSessionHas('status');
    expect(DB::table('otp_verifications')->where('user_id', $user->id)->count())->toBe(1);

    for ($i = 0; $i < 3; $i++) {
        $this->actingAs($user)->post('/verifikasi-otp/kirim-ulang', ['channel' => 'email']);
    }
    $this->actingAs($user)->post('/verifikasi-otp/kirim-ulang', ['channel' => 'email'])
        ->assertSessionHasErrors('resend');
});

it('rejects resend on a channel other than email', function () {
    $user = User::factory()->create(['otp_verified_at' => null]);

    $this->actingAs($user)->post('/verifikasi-otp/kirim-ulang', ['channel' => 'whatsapp'])
        ->assertSessionHasErrors('channel');

    expect(DB::table('otp_verifications')->where('user_id', $user->id)->count())->toBe(0);
});

it('requires OTP verification before accessing cek-gtk', function () {
    $user = User::factory()->create(['otp_verified_at' => null]);

    $this->actingAs($user)->get('/cek-gtk')->assertForbidden();
    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nuptk', 'identity' => '1111111111111111'])->assertForbidden();
    expect(DB::table('gtk_checks')->count())->toBe(0);
});

it('checks GTK against Dapodik mock, stores audit trail and rate limits', function () {
    $user = User::factory()->create(['otp_verified_at' => now()]);

    $this->actingAs($user)->get('/cek-gtk')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('CekGtk')->where('attemptsLeft', 5));

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nuptk', 'identity' => '1111111111111111'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('CekGtk')
            ->where('result.state', 'eligible')
            ->where('result.name', 'Siti Aminah')
            ->where('attemptsLeft', 4));

    $row = DB::table('gtk_checks')->where('user_id', $user->id)->first();
    expect($row->identity_type)->toBe('nuptk');
    expect($row->status)->toBe('eligible');
    expect($row->identity_hash)->toBe(hash('sha256', 'nuptk:1111111111111111'));
    expect($row->identity_hash)->not->toContain('1111111111111111');
    expect($row->identity_encrypted)->not->toBe('1111111111111111');
    expect(DB::table('audit_logs')->where('event', 'gtk_check.performed')->where('user_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nik', 'identity' => '2222222222222222'])
        ->assertInertia(fn (Assert $page) => $page->where('result.state', 'ineligible'));

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nik', 'identity' => '3333333333333333'])
        ->assertInertia(fn (Assert $page) => $page->where('result.state', 'outage'));
    expect(DB::table('gtk_checks')->where('status', 'outage')->where('manual_review_status', 'pending')->exists())->toBeTrue();

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nik', 'identity' => '4444444444444444'])
        ->assertInertia(fn (Assert $page) => $page->where('result.state', 'not_found'));
    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nik', 'identity' => '4444444444444444'])
        ->assertOk();

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nik', 'identity' => '1111111111111111'])
        ->assertInertia(fn (Assert $page) => $page->where('result.state', 'blocked')->where('attemptsLeft', 0));
    expect(DB::table('gtk_checks')->where('user_id', $user->id)->count())->toBe(5);

    $this->actingAs($user)->post('/cek-gtk', ['type' => 'nuptk', 'identity' => '123'])
        ->assertSessionHasErrors('identity');
});
