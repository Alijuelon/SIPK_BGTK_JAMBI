<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\DapodikService;
use App\Services\MockDapodikService;
use App\Services\MockOcrService;
use App\Services\OcrService;
use App\Services\Otp\LogOtpChannel;
use App\Services\Otp\MailOtpChannel;
use App\Services\Otp\OtpChannel;
use App\Services\TteSigningService;
use App\Services\UnavailableDapodikService;
use App\Services\UnavailableOcrService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('binds mock adapters only in local and testing environments', function () {
    expect(app(DapodikService::class))->toBeInstanceOf(MockDapodikService::class)
        ->and(app(OcrService::class))->toBeInstanceOf(MockOcrService::class);

    app()->detectEnvironment(fn () => 'production');
    app()->forgetInstance(DapodikService::class);
    app()->forgetInstance(OcrService::class);

    expect(app(DapodikService::class))->toBeInstanceOf(UnavailableDapodikService::class)
        ->and(app(OcrService::class))->toBeInstanceOf(UnavailableOcrService::class);

    $result = app(DapodikService::class)->check('nuptk', '1111111111111111');
    expect($result['state'])->toBe('outage')
        ->and(app(OcrService::class)->extract('ktp.jpg'))->toHaveKey('error');
});

it('rejects fake tte signer mode outside local and testing', function () {
    $signing = app(TteSigningService::class);

    expect($signing->signerFor('fake'))->not->toBeNull();

    app()->detectEnvironment(fn () => 'production');

    expect($signing->signerFor('fake'))->toBeNull()
        ->and($signing->defaultMode())->toBe('bsre');
});

it('uses log OTP channel in testing and mail channel with fail-closed whatsapp in production', function () {
    expect(app(OtpChannel::class))->toBeInstanceOf(LogOtpChannel::class);

    app()->detectEnvironment(fn () => 'production');
    app()->forgetInstance(OtpChannel::class);

    $channel = app(OtpChannel::class);
    expect($channel)->toBeInstanceOf(MailOtpChannel::class);

    $user = User::factory()->create();
    expect(fn () => $channel->send($user, 'whatsapp', '123456'))->toThrow(RuntimeException::class);
});

it('rejects approval without passphrase instead of using a hardcoded fallback', function () {
    $this->seed(DatabaseSeeder::class);

    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $activity = Activity::where('approval_status', 'pending_approval')->firstOrFail();

    $this->actingAs($pimpinan)
        ->post("/approval/activities/{$activity->id}/approve", ['passphrase' => ''])
        ->assertSessionHasErrors('passphrase');

    expect($activity->fresh()->approval_status)->toBe('pending_approval');
});

it('verifies certificate code from query string on the public page', function () {
    $this->get('/cek-sertifikat')->assertOk();
    $this->get('/cek-sertifikat?code=TIDAK-ADA')->assertOk()
        ->assertInertia(fn ($page) => $page->where('certificate', null));
});
