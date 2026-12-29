<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Services\ParticipantStatusService;
use App\Services\QuotaService;
use App\Support\ParticipantStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function lifecycleActivity(array $overrides = []): Activity
{
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->create(['role' => 'admin_bgtk']);

    return Activity::factory()->open()->create(array_merge([
        'quota' => 2,
        'created_by' => $admin->id,
        'requirements' => [
            ['name' => 'Surat Tugas', 'required' => true, 'notes' => 'Dari kepala sekolah'],
            ['name' => 'KTP', 'required' => false, 'notes' => ''],
        ],
    ], $overrides));
}

function lifecyclePanitia(Activity $activity, string $position = 'ketua'): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'panitia']);
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'position' => $position,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

/**
 * @return array{0: User, 1: Application}
 */
function lifecycleApplication(Activity $activity, string $status, ?string $name = null, ?string $email = null): array
{
    $user = User::factory()->create([
        'is_active' => true,
        'name' => $name ?? 'Peserta '.fake()->unique()->numerify('###'),
        'email' => $email ?? fake()->unique()->safeEmail(),
    ]);
    $user->roles()->create(['role' => 'peserta']);

    $app = Application::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'status' => $status,
    ]);
    $app->profile()->create([
        'name' => $returnedName = $name ?? 'Peserta '.$user->id,
        'school' => 'SDN 1 Bandung',
        'level' => 'SD',
        'region' => 'Kota Bandung',
    ]);

    return [$user, $app->fresh('profile')];
}

function lifecycleDocument(Application $app, string $type = 'Surat Tugas', string $status = 'uploaded'): int
{
    $path = 'applications/'.$app->id.'/'.$type.'.pdf';
    Storage::disk('private')->put($path, '%PDF-1.4 demo');

    return (int) DB::table('application_documents')->insertGetId([
        'application_id' => $app->id,
        'type' => $type,
        'path' => $path,
        'mime' => 'application/pdf',
        'size' => 12,
        'sha256' => hash('sha256', '%PDF-1.4 demo'),
        'status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('verifies documents per file with revision cycle, resubmission and notifications', function () {
    Storage::fake('private');

    $activity = lifecycleActivity();
    $panitia = lifecyclePanitia($activity, 'anggota');
    $foreignPanitia = lifecyclePanitia(lifecycleActivity());
    $otherPeserta = User::factory()->create(['is_active' => true]);
    $otherPeserta->roles()->create(['role' => 'peserta']);

    [$user, $app] = lifecycleApplication($activity, 'submitted');
    $suratId = lifecycleDocument($app, 'Surat Tugas');
    $ktpId = lifecycleDocument($app, 'KTP');

    // Panitia kegiatan lain & peserta lain ditolak.
    $this->actingAs($foreignPanitia)
        ->post("/panitia/pendaftaran/{$app->id}/review", ['status' => 'valid', 'document_id' => $suratId])
        ->assertForbidden();
    $this->actingAs($user)
        ->post("/panitia/pendaftaran/{$app->id}/review", ['status' => 'valid'])
        ->assertForbidden();

    // Catatan wajib untuk revisi/penolakan.
    $this->actingAs($panitia)
        ->post("/panitia/pendaftaran/{$app->id}/review", ['status' => 'needs_revision', 'document_id' => $suratId])
        ->assertSessionHasErrors('note');

    // Revisi pada satu berkas → status keseluruhan needs_revision.
    $this->actingAs($panitia)
        ->post("/panitia/pendaftaran/{$app->id}/review", [
            'status' => 'needs_revision',
            'document_id' => $suratId,
            'note' => 'Surat tugas buram, unggah ulang.',
        ])
        ->assertRedirect();

    $app->refresh();
    expect($app->status)->toBe(ParticipantStatus::NEEDS_REVISION);
    expect($app->revision_note)->toBe('Surat tugas buram, unggah ulang.');

    $surat = DB::table('application_documents')->where('id', $suratId)->first();
    expect($surat->status)->toBe('needs_revision');
    expect($surat->verification_status)->toBe('needs_revision');
    expect($surat->review_note)->toBe('Surat tugas buram, unggah ulang.');
    expect($surat->verified_by)->toBe($panitia->id);
    expect($surat->verified_at)->not->toBeNull();
    expect(DB::table('application_reviews')->where('document_id', $suratId)->where('status', 'needs_revision')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'application_document.reviewed')->exists())->toBeTrue();
    expect(DB::table('participant_status_histories')->where('application_id', $app->id)->where('to_status', 'needs_revision')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $user->id)->where('type', 'application_reviewed')->exists())->toBeTrue();

    // Peserta lain tidak dapat mengunggah/menghapus dokumen pendaftaran ini.
    $this->actingAs($otherPeserta)
        ->post("/pendaftaran/{$app->id}/dokumen", [
            'type' => 'Surat Tugas',
            'file' => UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ])
        ->assertForbidden();

    // Validasi tipe & ukuran berkas.
    $this->actingAs($user)
        ->post("/pendaftaran/{$app->id}/dokumen", [
            'type' => 'Surat Tugas',
            'file' => UploadedFile::fake()->create('surat.txt', 10, 'text/plain'),
        ])
        ->assertSessionHasErrors('file');
    $this->actingAs($user)
        ->post("/pendaftaran/{$app->id}/dokumen", [
            'type' => 'Surat Tugas',
            'file' => UploadedFile::fake()->create('surat.pdf', 6000, 'application/pdf'),
        ])
        ->assertSessionHasErrors('file');

    // Unggah ulang berkas mengganti berkas lama.
    $oldPath = $surat->path;
    $this->actingAs($user)
        ->post("/pendaftaran/{$app->id}/dokumen", [
            'type' => 'Surat Tugas',
            'file' => UploadedFile::fake()->createWithContent('surat-baru.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ])
        ->assertRedirect();

    $newSurat = DB::table('application_documents')->where('application_id', $app->id)->where('type', 'Surat Tugas')->first();
    expect($newSurat->path)->not->toBe($oldPath);
    expect($newSurat->status)->toBe('uploaded');
    Storage::disk('private')->assertMissing($oldPath);
    Storage::disk('private')->assertExists($newSurat->path);
    expect(DB::table('audit_logs')->where('event', 'application_document.uploaded')->exists())->toBeTrue();

    // Peserta mengajukan ulang → status submitted + kode registrasi unik.
    $this->actingAs($user)->post("/pendaftaran/{$app->id}/ajukan")->assertRedirect('/kegiatan-saya');
    $app->refresh();
    expect($app->status)->toBe(ParticipantStatus::SUBMITTED);
    expect($app->registration_code)->toBe('REG-'.$activity->id.'-'.str_pad((string) $app->id, 5, '0', STR_PAD_LEFT));
    expect($app->revision_note)->toBeNull();

    // Verifikasi seluruh berkas valid → status valid + retensi terisi.
    $this->actingAs($panitia)
        ->post("/panitia/pendaftaran/{$app->id}/review", ['status' => 'valid'])
        ->assertRedirect();
    $app->refresh();
    expect($app->status)->toBe(ParticipantStatus::VALID);
    expect(DB::table('application_documents')->where('application_id', $app->id)->where('status', 'valid')->count())->toBe(2);
    expect(DB::table('application_documents')->where('application_id', $app->id)->whereNotNull('retention_until')->count())->toBe(2);
    expect(DB::table('application_reviews')->where('application_id', $app->id)->whereNotNull('document_id')->where('status', 'valid')->count())->toBe(2);

    // Penolakan berkas → status rejected, tidak dapat diverifikasi ulang / diubah.
    [$rejectedUser, $rejectedApp] = lifecycleApplication($activity, 'submitted');
    $rejectedDoc = lifecycleDocument($rejectedApp);
    $this->actingAs($panitia)
        ->post("/panitia/pendaftaran/{$rejectedApp->id}/review", [
            'status' => 'rejected',
            'document_id' => $rejectedDoc,
            'note' => 'Berkas tidak sesuai persyaratan.',
        ])
        ->assertRedirect();
    expect($rejectedApp->fresh()->status)->toBe(ParticipantStatus::REJECTED);

    $this->actingAs($panitia)
        ->post("/panitia/pendaftaran/{$rejectedApp->id}/review", ['status' => 'valid'])
        ->assertStatus(422);
    $this->actingAs($rejectedUser)
        ->post("/pendaftaran/{$rejectedApp->id}/dokumen", [
            'type' => 'Surat Tugas',
            'file' => UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ])
        ->assertForbidden();

    // Hapus dokumen oleh pemilik saat draf.
    [$draftUser, $draftApp] = lifecycleApplication($activity, 'draft');
    $draftDoc = lifecycleDocument($draftApp);
    $this->actingAs($draftUser)->delete("/pendaftaran/{$draftApp->id}/dokumen/{$draftDoc}")->assertRedirect();
    expect(DB::table('application_documents')->where('id', $draftDoc)->exists())->toBeFalse();
});

it('confirms attendance, withdraws and promotes the oldest waitlisted participant', function () {
    $activity = lifecycleActivity(['quota' => 2]);

    [$aUser, $appA] = lifecycleApplication($activity, ParticipantStatus::SELECTED, 'Peserta A');
    [$bUser, $appB] = lifecycleApplication($activity, ParticipantStatus::CONFIRMED, 'Peserta B');
    [$cUser, $appC] = lifecycleApplication($activity, ParticipantStatus::WAITLISTED, 'Peserta C');
    [$dUser, $appD] = lifecycleApplication($activity, ParticipantStatus::WAITLISTED, 'Peserta D');

    // Hanya pemilik yang dapat konfirmasi.
    $this->actingAs($bUser)->post("/pendaftaran/{$appA->id}/konfirmasi")->assertForbidden();
    $this->actingAs($cUser)->post("/pendaftaran/{$appC->id}/konfirmasi")->assertForbidden();

    $this->actingAs($aUser)->post("/pendaftaran/{$appA->id}/konfirmasi")->assertRedirect();
    expect($appA->fresh()->status)->toBe(ParticipantStatus::CONFIRMED);
    expect(DB::table('attendance_confirmations')->where('application_id', $appA->id)->value('decision'))->toBe('attending');
    expect(DB::table('audit_logs')->where('event', 'application.confirmed')->exists())->toBeTrue();
    expect(DB::table('participant_status_histories')->where('application_id', $appA->id)->where('from_status', 'selected')->where('to_status', 'confirmed')->exists())->toBeTrue();

    // Konfirmasi ulang ditolak (Policy).
    $this->actingAs($aUser)->post("/pendaftaran/{$appA->id}/konfirmasi")->assertForbidden();

    // Alasan mundur wajib.
    $this->actingAs($bUser)->post("/pendaftaran/{$appB->id}/mengundurkan-diri", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($bUser)->post("/pendaftaran/{$appB->id}/mengundurkan-diri", ['reason' => 'x'])->assertSessionHasErrors('reason');

    // Mundur → cadangan tertua (C) naik menjadi selected.
    $this->actingAs($bUser)
        ->post("/pendaftaran/{$appB->id}/mengundurkan-diri", ['reason' => 'Sakit dan tidak dapat hadir.'])
        ->assertRedirect();

    expect($appB->fresh()->status)->toBe(ParticipantStatus::WITHDRAWN);
    expect(DB::table('attendance_confirmations')->where('application_id', $appB->id)->value('decision'))->toBe('withdrawn');
    expect(DB::table('attendance_confirmations')->where('application_id', $appB->id)->value('withdrawal_reason'))->toBe('Sakit dan tidak dapat hadir.');
    expect($appC->fresh()->status)->toBe(ParticipantStatus::SELECTED);

    $withdrawnHistory = DB::table('participant_status_histories')->where('application_id', $appB->id)->where('to_status', 'withdrawn')->latest('id')->first();
    expect((int) $withdrawnHistory->replacement_application_id)->toBe($appC->id);
    $promotedHistory = DB::table('participant_status_histories')->where('application_id', $appC->id)->where('to_status', 'selected')->latest('id')->first();
    expect($promotedHistory->from_status)->toBe('waitlisted');
    expect((int) $promotedHistory->replacement_application_id)->toBe($appB->id);

    // Label turunan "Diganti" untuk peserta mundur yang sudah digantikan.
    expect(app(ParticipantStatusService::class)->displayStatus($appB->fresh()))->toBe(ParticipantStatus::REPLACED);
    expect(DB::table('audit_logs')->where('event', 'application.withdrawn')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $cUser->id)->where('type', 'application_promoted')->exists())->toBeTrue();

    // Peserta cadangan lain tetap cadangan; peserta yang mundur tidak bisa konfirmasi.
    expect($appD->fresh()->status)->toBe(ParticipantStatus::WAITLISTED);
    $this->actingAs($bUser)->post("/pendaftaran/{$appB->id}/konfirmasi")->assertForbidden();
    $this->actingAs($aUser)->post("/pendaftaran/{$appA->id}/mengundurkan-diri", ['reason' => 'x'])->assertSessionHasErrors('reason');
    $this->actingAs($cUser)->post("/pendaftaran/{$appA->id}/mengundurkan-diri", ['reason' => 'Bukan milik saya'])->assertForbidden();

    // Panitia menandai mundur cadangan: tidak ada promosi otomatis dua kali.
    $panitia = lifecyclePanitia($activity);
    $foreignPanitia = lifecyclePanitia(lifecycleActivity());
    $this->actingAs($foreignPanitia)->post("/panitia/pendaftaran/{$appD->id}/mundur", ['reason' => 'Tidak hadir'])->assertForbidden();
    $this->actingAs($dUser)->post("/panitia/pendaftaran/{$appD->id}/mundur", ['reason' => 'Tidak hadir'])->assertForbidden();
    $this->actingAs($panitia)->post("/panitia/pendaftaran/{$appD->id}/mundur", ['reason' => 'Cadangan mengundurkan diri'])->assertRedirect();
    expect($appD->fresh()->status)->toBe(ParticipantStatus::WITHDRAWN);
    expect($appC->fresh()->status)->toBe(ParticipantStatus::SELECTED);

    // Kuota tetap tidak melebihi batas.
    expect(DB::table('applications')->where('activity_id', $activity->id)->whereIn('status', QuotaServiceStatuses())->count())->toBe(2);
});

it('replaces participants manually via panitia and validates status transitions', function () {
    $activity = lifecycleActivity(['quota' => 1]);
    $panitia = lifecyclePanitia($activity);

    [, $selected] = lifecycleApplication($activity, ParticipantStatus::SELECTED, 'Terpilih');
    [, $waitlisted] = lifecycleApplication($activity, ParticipantStatus::WAITLISTED, 'Cadangan');

    $this->actingAs($panitia)->post("/panitia/kegiatan/{$activity->id}/ganti-peserta", [
        'withdrawn_application_id' => $selected->id,
        'replacement_application_id' => $waitlisted->id,
        'note' => 'Terpilih mengundurkan diri.',
    ])->assertRedirect();

    expect($selected->fresh()->status)->toBe(ParticipantStatus::WITHDRAWN);
    expect($waitlisted->fresh()->status)->toBe(ParticipantStatus::SELECTED);
    expect(DB::table('audit_logs')->where('event', 'application.replaced')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $waitlisted->user_id)->where('type', 'application_promoted')->exists())->toBeTrue();

    // Pengganti harus berstatus cadangan.
    [, $selected2] = lifecycleApplication($activity, ParticipantStatus::SELECTED);
    [, $valid] = lifecycleApplication($activity, ParticipantStatus::VALID);
    $this->actingAs($panitia)->post("/panitia/kegiatan/{$activity->id}/ganti-peserta", [
        'withdrawn_application_id' => $selected2->id,
        'replacement_application_id' => $valid->id,
    ])->assertStatus(422);

    // Kuota penuh → pendaftar valid masuk daftar cadangan.
    $this->actingAs($panitia)->post("/panitia/pendaftaran/{$valid->id}/seleksi", ['status' => 'selected'])->assertRedirect();
    expect($valid->fresh()->status)->toBe(ParticipantStatus::WAITLISTED);

    $activity2 = lifecycleActivity(['quota' => 1]);
    $panitia2 = lifecyclePanitia($activity2);
    [, $first] = lifecycleApplication($activity2, ParticipantStatus::VALID);
    [, $second] = lifecycleApplication($activity2, ParticipantStatus::VALID);
    [, $rejected] = lifecycleApplication($activity2, ParticipantStatus::REJECTED);

    $this->actingAs($panitia2)->post("/panitia/pendaftaran/{$rejected->id}/seleksi", ['status' => 'selected'])->assertStatus(422);
    $this->actingAs($panitia2)->post("/panitia/pendaftaran/{$first->id}/seleksi", ['status' => 'selected'])->assertRedirect();
    expect($first->fresh()->status)->toBe(ParticipantStatus::SELECTED);

    $this->actingAs($panitia2)->post("/panitia/pendaftaran/{$second->id}/seleksi", ['status' => 'selected'])->assertRedirect();
    expect($second->fresh()->status)->toBe(ParticipantStatus::WAITLISTED);
});

it('lists participants with server filters, pagination, histories and denies unauthorized roles', function () {
    $activity = lifecycleActivity(['quota' => 50]);
    $panitia = lifecyclePanitia($activity);
    $foreignPanitia = lifecyclePanitia(lifecycleActivity());

    $apps = [];
    for ($i = 1; $i <= 17; $i++) {
        $status = match ($i % 4) {
            0 => ParticipantStatus::NEEDS_REVISION,
            1 => ParticipantStatus::VALID,
            2 => ParticipantStatus::SUBMITTED,
            default => ParticipantStatus::SELECTED,
        };
        $apps[$i] = lifecycleApplication($activity, $status, sprintf('Peserta %02d', $i));
    }

    // Satu pendaftaran mundur yang sudah digantikan (filter "replaced").
    [$replacedUser, $replacedApp] = lifecycleApplication($activity, ParticipantStatus::WITHDRAWN, 'Peserta Diganti');
    $replacedDoc = lifecycleDocument($replacedApp);
    DB::table('participant_status_histories')->insert([
        'application_id' => $replacedApp->id,
        'from_status' => 'selected',
        'to_status' => 'withdrawn',
        'actor_id' => $replacedUser->id,
        'replacement_application_id' => $apps[17][1]->id,
        'note' => 'Digantikan',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('application_documents')->where('id', $replacedDoc)->update([
        'status' => 'valid',
        'verified_by' => $panitia->id,
        'verified_at' => now(),
    ]);

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Participants/Index')
            ->where('applications.total', 18)
            ->where('applications.current_page', 1)
            ->has('applications.data', 15)
            ->where('filters.q', '')
            ->has('statuses')
            ->has('candidates')
            ->has('histories'));

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar?page=2")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('applications.data', 3));

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar?q=Peserta%2007")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.total', 1)
            ->where('applications.data.0.name', 'Peserta 07'));

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar?status=needs_revision")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 4));

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar?status=replaced")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.total', 1)
            ->where('applications.data.0.name', 'Peserta Diganti')
            ->where('applications.data.0.display_status', 'replaced')
            ->where('applications.data.0.status_label', 'Diganti')
            ->has('applications.data.0.documents', 1));

    // Akses ditolak: panitia kegiatan lain, peserta, dan role lain.
    $this->actingAs($foreignPanitia)->get("/panitia/kegiatan/{$activity->id}/pendaftar")->assertForbidden();
    $this->actingAs($apps[1][0])->get("/panitia/kegiatan/{$activity->id}/pendaftar")->assertForbidden();

    // Halaman "Kegiatan Saya" peserta memuat label status, dokumen, dan aksi.
    [$mineUser, $mineApp] = lifecycleApplication($activity, ParticipantStatus::SELECTED, 'Peserta Mine');
    lifecycleDocument($mineApp, 'Surat Tugas');
    $this->actingAs($mineUser)
        ->get('/kegiatan-saya')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Mine')
            ->where('applications.0.id', $mineApp->id)
            ->where('applications.0.status_label', 'Calon Peserta (Ditetapkan)')
            ->where('applications.0.can.confirm', true)
            ->where('applications.0.can.withdraw', true)
            ->has('applications.0.documents', 1));
});

it('handles empty participant list and wizard document requirements', function () {
    Storage::fake('private');
    $activity = lifecycleActivity();
    $panitia = lifecyclePanitia($activity);

    $this->actingAs($panitia)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.total', 0)
            ->has('applications.data', 0));

    [$user, $app] = lifecycleApplication($activity, 'draft');
    $this->actingAs($user)
        ->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Wizard')
            ->has('requirements', 2)
            ->where('requirements.0.name', 'Surat Tugas')
            ->has('documents', 0));
});

function QuotaServiceStatuses(): array
{
    return QuotaService::CAPACITY_STATUSES;
}
