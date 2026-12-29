<?php

use App\Jobs\RenderDocumentPdf;
use App\Models\Activity;
use App\Models\Application;
use App\Models\GraduationResult;
use App\Models\User;
use App\Services\OfficialDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function certMakeUser(string $role, array $attrs = []): User
{
    $user = User::factory()->create(array_merge([
        'is_active' => true,
        'two_factor_confirmed_at' => now(),
    ], $attrs));
    $user->roles()->create(['role' => $role]);

    return $user;
}

function certScenario(): array
{
    $seed = new DatabaseSeeder;
    $seed->run();

    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $activity = Activity::where('status', 'open')->firstOrFail();
    $app = Application::where('activity_id', $activity->id)->where('user_id', $peserta->id)->firstOrFail();

    $pj = certMakeUser('panitia');
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $pj->id,
        'position' => 'pj',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $anggota = certMakeUser('panitia');
    $activity->committees()->create(['user_id' => $anggota->id, 'position' => 'anggota']);

    $app->update(['status' => 'passed']);
    GraduationResult::updateOrCreate(['application_id' => $app->id], [
        'activity_id' => $activity->id,
        'attendance_pct' => 100,
        'pre_test_score' => 80,
        'post_test_score' => 85,
        'task_average' => 90,
        'post_test_weight' => 40,
        'task_weight' => 40,
        'pre_test_weight' => 20,
        'final_score' => 86,
        'result' => 'passed',
        'decided_by' => $ketua->id,
        'decided_at' => now(),
        'locked' => true,
        'finalized_at' => now(),
        'finalized_by' => $ketua->id,
    ]);
    $activity->update([
        'graduation_finalized_at' => now(),
        'graduation_finalized_by' => $ketua->id,
    ]);

    return compact('admin', 'ketua', 'anggota', 'pj', 'pimpinan', 'peserta', 'activity', 'app');
}

it('queues certificate PDF rendering, allows preview and regeneration, and locks signed documents', function () {
    Storage::fake('private');
    Queue::fake();
    $ctx = certScenario();

    $failedUser = certMakeUser('peserta');
    $failedApp = Application::create([
        'activity_id' => $ctx['activity']->id,
        'user_id' => $failedUser->id,
        'status' => 'failed',
        'submitted_at' => now()->subDays(2),
    ]);

    $this->actingAs($ctx['anggota'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/ajukan")
        ->assertRedirect();

    $doc = DB::table('tte_documents')->where('application_id', $ctx['app']->id)->where('doc_type', 'sertifikat')->first();
    expect($doc)->not->toBeNull();
    expect($doc->tte_status)->toBe('pending_tte');
    expect($doc->locked_at)->not->toBeNull();
    expect($doc->render_status)->toBe('queued');
    expect($doc->document_number)->toContain('BGTK/SERT/');
    expect(strlen($doc->verification_code))->toBe(40);
    expect(DB::table('tte_documents')->where('application_id', $failedApp->id)->count())->toBe(0);

    Queue::assertPushed(RenderDocumentPdf::class, fn ($job) => $job->documentId === (int) $doc->id);

    // Preview works for committee before render (rendered on demand) but not for unrelated participant
    $this->actingAs($ctx['ketua'])
        ->get("/sertifikat/{$doc->id}/pratinjau")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($ctx['peserta'])->get("/sertifikat/{$doc->id}/pratinjau")->assertForbidden();

    // Regenerate while pending re-queues the job and logs audit
    $this->actingAs($ctx['anggota'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/{$doc->id}/buat-ulang")
        ->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $doc->id)->value('render_status'))->toBe('queued');
    expect(DB::table('audit_logs')->where('event', 'certificate.rerendered')->exists())->toBeTrue();

    // Run the queued job and verify stored private PDF
    (new RenderDocumentPdf((int) $doc->id))->handle(app(OfficialDocumentService::class));
    $doc = DB::table('tte_documents')->where('id', $doc->id)->first();
    expect($doc->render_status)->toBe('rendered');
    expect($doc->rendered_at)->not->toBeNull();
    expect($doc->render_error)->toBeNull();
    Storage::disk('private')->assertExists($doc->file_path);
    expect(substr(Storage::disk('private')->get($doc->file_path), 0, 4))->toBe('%PDF');

    // Once signed, regeneration is rejected and PJ cannot reopen graduation
    DB::table('tte_documents')->where('id', $doc->id)->update(['tte_status' => 'signed', 'signed_at' => now(), 'signed_by' => $ctx['pimpinan']->id]);
    $this->actingAs($ctx['anggota'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/{$doc->id}/buat-ulang")
        ->assertStatus(409);
    $this->actingAs($ctx['pj'])
        ->post("/kegiatan/{$ctx['activity']->id}/kelulusan/buka-kembali", ['reason' => 'Koreksi nilai'])
        ->assertStatus(422);

    // Lengkapi evaluasi akhir (survei) agar sertifikat dapat diunduh.
    foreach (DB::table('assessments')->where('activity_id', $ctx['activity']->id)->where('type', 'survey')->pluck('id') as $surveyId) {
        DB::table('survey_completions')->insertOrIgnore([
            'assessment_id' => $surveyId,
            'activity_id' => $ctx['activity']->id,
            'user_id' => $ctx['peserta']->id,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Participant sees certificate status and download link on Kegiatan Saya
    $this->actingAs($ctx['peserta'])
        ->get('/kegiatan-saya')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.0.graduation_summary.certificate_status', 'Sudah diterbitkan')
            ->where('applications.0.certificate.can_download', true)
            ->where('applications.0.certificate.document_number', $doc->document_number));
});

it('signs certificate batches with partial failure, never stores passphrase, and handles revoke and reissue', function () {
    Storage::fake('private');
    $ctx = certScenario();

    $otherUser = certMakeUser('peserta');
    $otherApp = Application::create([
        'activity_id' => $ctx['activity']->id,
        'user_id' => $otherUser->id,
        'status' => 'passed',
        'submitted_at' => now()->subDays(2),
    ]);

    $this->actingAs($ctx['anggota'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/ajukan")
        ->assertRedirect();

    $doc1 = DB::table('tte_documents')->where('application_id', $ctx['app']->id)->where('doc_type', 'sertifikat')->firstOrFail();
    $doc2 = DB::table('tte_documents')->where('application_id', $otherApp->id)->where('doc_type', 'sertifikat')->firstOrFail();
    expect($doc1->render_status)->toBe('rendered');
    expect($doc2->render_status)->toBe('rendered');

    // Participant and committee cannot sign
    $this->actingAs($ctx['peserta'])
        ->postJson('/tte/batch', ['documents' => [$doc1->id], 'passphrase' => 'rahasia-123', 'mode' => 'fake'])
        ->assertForbidden();
    $this->actingAs($ctx['ketua'])
        ->postJson('/tte/batch', ['documents' => [$doc1->id], 'passphrase' => 'rahasia-123', 'mode' => 'fake'])
        ->assertForbidden();

    // Batch with one invalid (draft) document produces partial failure
    $draftDoc = DB::table('tte_documents')->insertGetId([
        'activity_id' => $ctx['activity']->id,
        'user_id' => $ctx['peserta']->id,
        'doc_type' => 'sertifikat',
        'document_number' => 'BGTK/SERT/DRAFT-1',
        'verification_code' => str_repeat('a', 40),
        'tte_status' => 'draft',
        'render_status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($ctx['pimpinan'])
        ->postJson('/tte/batch', [
            'documents' => [$doc1->id, $doc2->id, $draftDoc],
            'passphrase' => 'rahasia-123',
            'mode' => 'fake',
        ])
        ->assertOk()
        ->json();

    expect($response['success_count'])->toBe(2);
    expect($response['failure_count'])->toBe(1);
    expect($response['status'])->toBe('partial');
    expect($response['results'][(string) $doc1->id]['success'])->toBeTrue();
    expect($response['results'][(string) $draftDoc]['success'])->toBeFalse();

    $doc1 = DB::table('tte_documents')->where('id', $doc1->id)->first();
    $doc2 = DB::table('tte_documents')->where('id', $doc2->id)->first();
    expect($doc1->tte_status)->toBe('signed');
    expect($doc1->signer_mode)->toBe('fake');
    expect(strlen((string) $doc1->signed_file_hash))->toBe(64);
    expect(Storage::disk('private')->exists($doc1->file_path))->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $ctx['peserta']->id)->where('type', 'certificate.signed')->exists())->toBeTrue();

    // Passphrase must never be persisted in documents, batches, or audit logs
    $allText = json_encode([
        DB::table('tte_documents')->get(),
        DB::table('document_signing_batches')->get(),
        DB::table('document_signing_batch_items')->get(),
        DB::table('audit_logs')->get(),
    ]);
    expect(str_contains((string) $allText, 'rahasia-123'))->toBeFalse();

    // Retry only failed document after fixing its status
    DB::table('tte_documents')->where('id', $draftDoc)->update(['tte_status' => 'pending_tte', 'locked_at' => now()]);
    $retry = $this->actingAs($ctx['pimpinan'])
        ->postJson('/tte/batch', ['documents' => [$draftDoc], 'passphrase' => 'rahasia-123', 'mode' => 'fake'])
        ->assertOk()
        ->json();
    expect($retry['success_count'])->toBe(1);
    expect($retry['status'])->toBe('completed');

    // Pimpinan can revoke with mandatory reason
    $this->actingAs($ctx['pimpinan'])
        ->patch("/sertifikat/{$doc1->id}/cabut", ['reason' => ''])
        ->assertSessionHasErrors('reason');
    $this->actingAs($ctx['pimpinan'])
        ->patch("/sertifikat/{$doc1->id}/cabut", ['reason' => 'Salah data peserta'])
        ->assertRedirect();
    $revoked = DB::table('tte_documents')->where('id', $doc1->id)->first();
    expect($revoked->tte_status)->toBe('revoked');
    expect($revoked->revocation_reason)->toBe('Salah data peserta');
    expect($revoked->revoked_by)->toBe($ctx['pimpinan']->id);
    expect(DB::table('audit_logs')->where('event', 'certificate.revoked')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $ctx['peserta']->id)->where('type', 'certificate.revoked')->exists())->toBeTrue();

    // Public verification: valid, revoked, and unknown responses
    $this->get('/sertifikat/verifikasi/'.$doc2->verification_code)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('certificate.status', 'Valid')
            ->where('certificate.doc_type_label', 'Sertifikat Pelatihan'));
    $this->post('/cek-sertifikat', ['code' => $doc1->document_number])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('certificate.status', 'Dicabut')
            ->where('certificate.revoke_reason', 'Salah data peserta'));
    $this->post('/cek-sertifikat', ['code' => 'tidak-ada'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('certificate', null));

    foreach (DB::table('assessments')->where('activity_id', $ctx['activity']->id)->where('type', 'survey')->pluck('id') as $surveyId) {
        DB::table('survey_completions')->insertOrIgnore([
            'assessment_id' => $surveyId,
            'activity_id' => $ctx['activity']->id,
            'user_id' => $otherUser->id,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Download: owner can download signed, other participant forbidden, revoked rejected
    $this->actingAs($otherUser)->get("/sertifikat/{$doc2->id}/unduh")->assertOk();
    $this->actingAs($ctx['peserta'])->get("/sertifikat/{$doc2->id}/unduh")->assertForbidden();
    $this->actingAs($ctx['peserta'])->get("/sertifikat/{$doc1->id}/unduh")->assertStatus(422);

    // Reissue revoked certificate creates new number and verification code
    $this->actingAs($ctx['admin'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/{$doc1->id}/terbitkan-ulang", ['reason' => 'Perbaikan data'])
        ->assertRedirect();
    $newDoc = DB::table('tte_documents')->where('reissue_of_id', $doc1->id)->first();
    expect($newDoc)->not->toBeNull();
    expect($newDoc->id)->not->toBe($doc1->id);
    expect($newDoc->document_number)->not->toBe($doc1->document_number);
    expect($newDoc->verification_code)->not->toBe($doc1->verification_code);
    expect($newDoc->tte_status)->toBe('pending_tte');
    expect(DB::table('audit_logs')->where('event', 'certificate.reissued')->exists())->toBeTrue();

    // Cannot reissue again while an active certificate exists
    $this->actingAs($ctx['admin'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/{$doc1->id}/terbitkan-ulang")
        ->assertStatus(409);
});

it('accepts manual TTE zip with nested folders and only signs pending documents', function () {
    Storage::fake('private');
    $ctx = certScenario();

    $this->actingAs($ctx['anggota'])
        ->post("/kegiatan/{$ctx['activity']->id}/sertifikat/ajukan")
        ->assertRedirect();
    $doc = DB::table('tte_documents')->where('application_id', $ctx['app']->id)->where('doc_type', 'sertifikat')->firstOrFail();
    expect($doc->render_status)->toBe('rendered');

    $tmpZip = tempnam(sys_get_temp_dir(), 'ttezip');
    $zipPath = $tmpZip.'.zip';
    @unlink($tmpZip);
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $signedPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Sig /ByteRange [0 0 0 0] >>\nendobj\n%%EOF";
    $zip->addFromString('folder/nested/'.str_replace('/', '-', $doc->document_number).'.pdf', $signedPdf);
    $zip->close();

    $upload = new UploadedFile($zipPath, 'signed.zip', 'application/zip', null, true);
    $this->actingAs($ctx['pimpinan'])
        ->post('/tte/manual-zip', ['zip' => $upload], ['Accept' => 'application/json'])
        ->assertOk();

    $doc = DB::table('tte_documents')->where('id', $doc->id)->first();
    expect($doc->tte_status)->toBe('signed');
    expect($doc->signer_mode)->toBe('manual');
    expect(Storage::disk('private')->exists($doc->file_path))->toBeTrue();
    @unlink($zipPath);
});
