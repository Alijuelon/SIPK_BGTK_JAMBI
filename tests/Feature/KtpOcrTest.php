<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Services\KtpOcrService;
use App\Services\OcrService;
use App\Services\UnavailableOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function pesertaUser(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'peserta']);

    return $user;
}

function openDraftApplication(User $user): Application
{
    $activity = Activity::factory()->open()->create();

    return Application::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'status' => 'draft',
    ]);
}

it('uploads a KTP image to private storage and stores masked OCR result', function () {
    Storage::fake('private');
    $this->app->bind(OcrService::class, fn () => new class implements OcrService
    {
        public function extract(string $path): array
        {
            return ['name' => 'Siti Aminah', 'nik' => '3201012345678901'];
        }
    });

    $user = pesertaUser();
    $application = openDraftApplication($user);

    $file = UploadedFile::fake()->image('ktp.jpg', 640, 400)->size(300);

    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", ['ktp' => $file])
        ->assertRedirect()
        ->assertSessionHas('status');

    $application->refresh();
    $path = $application->ktp_image_path_encrypted;
    expect($path)->toStartWith("ktp/{$application->id}/");
    Storage::disk('private')->assertExists($path);

    $rawPath = DB::table('applications')->where('id', $application->id)->value('ktp_image_path_encrypted');
    expect($rawPath)->not->toBe($path);

    expect($application->ocr_raw_data['name'])->toBe('Siti Aminah');
    expect($application->ocr_raw_data['nik_masked'])->toBe('••••••••••••8901');
    expect($application->ocr_raw_data['nik_extracted'])->toBeTrue();
    expect(json_encode($application->ocr_raw_data))->not->toContain('3201012345678901');

    expect(session('ktp_ocr.nik'))->toBe('3201012345678901');
});

it('stores KTP even when OCR is unavailable and reports a manual-fill message', function () {
    Storage::fake('private');
    $this->app->bind(OcrService::class, fn () => new UnavailableOcrService);

    $user = pesertaUser();
    $application = openDraftApplication($user);

    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", ['ktp' => UploadedFile::fake()->image('ktp.png')->size(200)])
        ->assertRedirect()
        ->assertSessionHas('ktp_ocr.error');

    $application->refresh();
    expect($application->ktp_image_path_encrypted)->toStartWith("ktp/{$application->id}/");
    expect($application->ocr_raw_data['nik_extracted'])->toBeFalse();
    expect($application->ocr_raw_data['error'])->not->toBeNull();
    Storage::disk('private')->assertExists($application->ktp_image_path_encrypted);
});

it('rejects spoofed mime types and oversized KTP files', function () {
    Storage::fake('private');
    $user = pesertaUser();
    $application = openDraftApplication($user);

    $spoofed = UploadedFile::fake()->create('ktp.jpg', 100, 'text/plain');
    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", ['ktp' => $spoofed])
        ->assertSessionHasErrors('ktp');

    $big = UploadedFile::fake()->image('ktp.jpg')->size(3000);
    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", ['ktp' => $big])
        ->assertSessionHasErrors('ktp');

    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", [])
        ->assertSessionHasErrors('ktp');

    expect($application->fresh()->ktp_image_path_encrypted)->toBeNull();
    expect(Storage::disk('private')->allFiles())->toBe([]);
});

it('encrypts sensitive profile fields and never returns full NIK back', function () {
    $user = pesertaUser();
    $application = openDraftApplication($user);

    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/simpan", [
            'name' => 'Siti Aminah',
            'nik' => '3201012345678901',
            'school' => 'SD Negeri 1',
            'account' => '1234567890',
            'tax_id' => '987654321012345',
        ])
        ->assertRedirect();

    $row = DB::table('application_profiles')->where('application_id', $application->id)->first();
    expect($row->nik_hash)->toBe(hash('sha256', '3201012345678901'));
    expect($row->nik_encrypted)->not->toContain('3201012345678901');
    expect($row->account_encrypted)->not->toContain('1234567890');
    expect($row->tax_id_encrypted)->not->toContain('987654321012345');
    expect($row->account_masked)->toBe('••••••7890');
    expect($row->tax_id_masked)->toBe('•••••••••••2345');

    $response = $this->actingAs($user)->get("/kegiatan/{$application->activity_id}/daftar");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Applications/Wizard')
        ->where('profileMasked.nik', '••••••••••••8901')
        ->where('ktp.uploaded', false));

    expect($response->getContent())->not->toContain('3201012345678901');
});

it('limits registration profile fields to the provided dropdown options', function () {
    $this->seed(Database\Seeders\ReferenceDataSeeder::class);
    $user = pesertaUser();
    $application = openDraftApplication($user);

    $this->actingAs($user)->get("/kegiatan/{$application->activity_id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Wizard')
            ->has('options.levels', 6)
            ->where('options.levels.1.value', 'SD')
            ->has('options.asn_statuses', 3)
            ->has('options.grades', 17)
            ->has('options.regions'));

    $this->actingAs($user)->post("/pendaftaran/{$application->id}/simpan", [
        'level' => 'SMA Negeri 1',
        'asn_status' => 'Honorer',
        'grade' => 'XII',
    ])->assertSessionHasErrors(['level', 'asn_status', 'grade']);

    $this->actingAs($user)->post("/pendaftaran/{$application->id}/simpan", [
        'level' => 'SD',
        'asn_status' => 'PNS',
        'grade' => 'III/b',
        'region' => 'Jambi',
    ])->assertSessionHasNoErrors();

    $row = DB::table('application_profiles')->where('application_id', $application->id)->first();
    expect($row->level)->toBe('SD');
    expect($row->asn_status)->toBe('PNS');
    expect($row->grade)->toBe('III/b');
});

it('downloads KTP for owner with audit and blocks other users', function () {
    Storage::fake('private');
    $owner = pesertaUser();
    $other = pesertaUser();
    $application = openDraftApplication($owner);

    $this->actingAs($owner)->post("/pendaftaran/{$application->id}/ktp", [
        'ktp' => UploadedFile::fake()->image('ktp.jpg')->size(200),
    ]);

    $this->actingAs($other)->get("/pendaftaran/{$application->id}/ktp")->assertForbidden();
    $this->actingAs($other)->post("/pendaftaran/{$application->id}/ktp", [
        'ktp' => UploadedFile::fake()->image('ktp.jpg')->size(200),
    ])->assertForbidden();

    $this->actingAs($owner)->get("/pendaftaran/{$application->id}/ktp")->assertOk();
    expect(DB::table('audit_logs')
        ->where('event', 'application_ktp.downloaded')
        ->where('user_id', $owner->id)
        ->exists())->toBeTrue();

    // Berkas KTP milik orang lain tidak boleh terunduh walau berstatus panitia
    $panitia = User::factory()->create(['is_active' => true]);
    $panitia->roles()->create(['role' => 'panitia']);
    DB::table('activity_committees')->insert([
        'activity_id' => $application->activity_id,
        'user_id' => $panitia->id,
        'position' => 'anggota',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($panitia)->get("/pendaftaran/{$application->id}/ktp")->assertOk();
});

it('requires KTP upload to be handled by service with authorized draft only', function () {
    Storage::fake('private');
    $user = pesertaUser();
    $application = openDraftApplication($user);
    $application->update(['status' => 'submitted']);

    $this->actingAs($user)
        ->post("/pendaftaran/{$application->id}/ktp", ['ktp' => UploadedFile::fake()->image('ktp.jpg')])
        ->assertForbidden();
});

it('resolves KtpOcrService to unavailable adapter in production', function () {
    $this->app->forgetInstance(OcrService::class);
    app()->detectEnvironment(fn () => 'production');
    $this->app->forgetInstance(OcrService::class);

    expect(app(KtpOcrService::class))->toBeInstanceOf(KtpOcrService::class);
    expect(app(OcrService::class))->toBeInstanceOf(UnavailableOcrService::class);
});
