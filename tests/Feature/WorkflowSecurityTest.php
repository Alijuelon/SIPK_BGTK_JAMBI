<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('separates participant task routes and audits private upload and download', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $otherPeserta = User::factory()->create(['is_active' => true]);
    $otherPeserta->roles()->create(['role' => 'peserta']);
    $fasilitator = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();

    $eval = DB::table('evaluations_and_tasks')->where('user_id', $peserta->id)->firstOrFail();

    // Participant cannot hit facilitator prefix
    $this->actingAs($peserta)->get('/fasilitator/kelas')->assertForbidden();

    // Participant uploads via participant route
    $this->actingAs($peserta)->get('/sesi/'.$eval->class_session_id.'/tugas')->assertOk();
    $this->actingAs($peserta)
        ->post('/sesi/'.$eval->class_session_id.'/tugas/'.$eval->id, [
            'file' => UploadedFile::fake()->create('modul.pdf', 100, 'application/pdf'),
        ])
        ->assertRedirect();

    // Other participant cannot download
    $this->actingAs($otherPeserta)
        ->get('/sesi/'.$eval->class_session_id.'/tugas/'.$eval->id.'/unduh')
        ->assertForbidden();

    // Assigned facilitator can download and audit log is created
    $this->actingAs($fasilitator)
        ->get('/fasilitator/sesi/'.$eval->class_session_id.'/tugas/'.$eval->id.'/unduh')
        ->assertOk();

    expect(DB::table('audit_logs')->where('event', 'task_submission.uploaded')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'task_submission.downloaded')->exists())->toBeTrue();
});

it('handles panitia selection proposal and pimpinan approval with passphrase', function () {
    $this->seed(DatabaseSeeder::class);

    $panitia = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $activity = Activity::where('status', 'open')->firstOrFail();
    $app = Application::where('activity_id', $activity->id)->firstOrFail();

    $this->actingAs($panitia)
        ->post("/panitia/kegiatan/{$activity->id}/usulan-seleksi", [
            'selected_ids' => [$app->id],
            'note' => 'Usulan tahap 1',
        ])
        ->assertRedirect();

    $proposalId = DB::table('selection_proposals')->where('activity_id', $activity->id)->value('id');

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/usulan/{$proposalId}/cek-komitmen")
        ->assertRedirect();

    // Panitia tidak boleh menyetujui usulan seleksi
    $this->actingAs($panitia)
        ->post("/approval/seleksi/{$proposalId}/approve", ['passphrase' => 'rahasia123'])
        ->assertForbidden();

    $this->actingAs($pimpinan)
        ->post("/approval/seleksi/{$proposalId}/approve", ['passphrase' => 'rahasia123'])
        ->assertRedirect();

    expect(DB::table('selection_proposals')->where('id', $proposalId)->value('status'))->toBe('approved');
    expect(DB::table('audit_logs')->where('event', 'selection_proposal.approved')->exists())->toBeTrue();
});

it('enforces finance sbm cap, private multi-receipt upload, ceiling commitment, transition machine, and spj export', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $activity = Activity::where('status', 'open')->firstOrFail();

    // Exceeds SBM cap (2.500.000)
    $this->actingAs($peserta)
        ->post("/kegiatan/{$activity->id}/keuangan/klaim", ['amount' => 3000000])
        ->assertStatus(422);

    // Valid claim with private receipt
    $this->actingAs($peserta)
        ->post("/kegiatan/{$activity->id}/keuangan/klaim", [
            'amount' => 500000,
            'routes' => [['from' => 'Garut', 'to' => 'Bandung']],
            'receipts' => [UploadedFile::fake()->create('tiket.pdf', 50, 'application/pdf')],
        ])
        ->assertRedirect();

    $claim = DB::table('financial_claims')->where('activity_id', $activity->id)->orderByDesc('id')->first();

    // Owner can download receipt
    $this->actingAs($peserta)
        ->get("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}/bukti/0")
        ->assertOk();

    // Cannot skip directly to paid
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}", ['status' => 'paid'])
        ->assertStatus(422);

    // Sequential transition machine: draft -> verified -> paid
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}", ['status' => 'verified'])->assertRedirect();

    // Bukti bayar/referensi wajib sebelum klaim ditandai lunas.
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}", ['status' => 'paid'])->assertStatus(422);
    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}/bukti-bayar", ['payment_reference' => 'SP2D-CLAIM-001'])
        ->assertRedirect();
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claim->id}", ['status' => 'paid'])->assertRedirect();

    expect(DB::table('financial_claims')->where('id', $claim->id)->value('status'))->toBe('paid');
    expect((float) DB::table('budget_lines')->where('activity_id', $activity->id)->value('realized'))->toBeGreaterThan(0);

    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan/export")->assertOk();
    expect(DB::table('audit_logs')->where('event', 'spj.exported')->exists())->toBeTrue();
});

it('enforces certificate lifecycle, qr verification, rtl deadline, and assigned facilitator review', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $fasilitator = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();
    $otherFacilitator = User::factory()->create(['is_active' => true]);
    $otherFacilitator->roles()->create(['role' => 'fasilitator']);
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();

    $app = Application::where('user_id', $peserta->id)->firstOrFail();
    $app->update(['status' => 'passed']);
    $app->activity->update(['graduation_finalized_at' => now(), 'graduation_finalized_by' => $pimpinan->id]);

    $this->actingAs($peserta)->post("/sertifikat/{$app->id}/terbitkan")->assertForbidden();
    $this->actingAs($admin)->post("/sertifikat/{$app->id}/terbitkan")->assertRedirect();
    $cert = DB::table('tte_documents')->where('application_id', $app->id)->where('doc_type', 'sertifikat')->firstOrFail();
    expect($cert->tte_status)->toBe('pending_tte');
    expect($cert->render_status)->toBe('rendered');

    $this->actingAs($pimpinan)
        ->patch("/sertifikat/{$cert->id}/tandatangani", ['passphrase' => 'tte-aman-123'])
        ->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $cert->id)->value('tte_status'))->toBe('signed');

    foreach (DB::table('assessments')->where('activity_id', $app->activity_id)->where('type', 'survey')->pluck('id') as $surveyId) {
        DB::table('survey_completions')->insertOrIgnore([
            'assessment_id' => $surveyId,
            'activity_id' => $app->activity_id,
            'user_id' => $peserta->id,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Public QR token verification and certificate download
    $this->get('/sertifikat/verifikasi/'.$cert->verification_code)->assertOk();
    $this->actingAs($peserta)->get("/sertifikat/{$cert->id}/unduh")->assertOk();
    $otherPeserta = User::factory()->create(['is_active' => true]);
    $otherPeserta->roles()->create(['role' => 'peserta']);
    $this->actingAs($otherPeserta)->get("/sertifikat/{$cert->id}/unduh")->assertForbidden();

    // RTL report is materialized when the certificate is signed
    $rtl = DB::table('evaluations_and_tasks')
        ->where('task_type', 'rtl')
        ->where('user_id', $peserta->id)
        ->where('activity_id', $app->activity_id)
        ->firstOrFail();
    expect($rtl->status)->toBe('draft');

    $this->actingAs($peserta)->get("/pendaftaran/{$app->id}/rtl")->assertRedirect("/rtl/{$rtl->id}");

    $payload = [
        'title' => 'Tindak lanjut modul ajar',
        'plan_text' => 'Rencana penerapan',
        'implementation_text' => 'Pelaksanaan di kelas',
        'result_text' => 'Hasil peningkatan',
    ];
    $this->actingAs($peserta)->post("/rtl/{$rtl->id}/ajukan", $payload)->assertRedirect();
    expect(DB::table('evaluations_and_tasks')->where('id', $rtl->id)->value('status'))->toBe('submitted');

    // Assigned facilitator grades RTL; unassigned facilitator is forbidden
    $this->actingAs($otherFacilitator)
        ->post("/fasilitator/rtl/{$rtl->id}/nilai", ['score' => 90, 'feedback' => 'Tidak berhak'])
        ->assertForbidden();

    $this->actingAs($fasilitator)
        ->post("/fasilitator/rtl/{$rtl->id}/nilai", ['score' => 92, 'feedback' => 'Bagus'])
        ->assertRedirect();
    expect(DB::table('evaluations_and_tasks')->where('id', $rtl->id)->value('status'))->toBe('graded');

    // Graded RTL report is locked for participants
    $this->actingAs($peserta)->post("/rtl/{$rtl->id}/ajukan", $payload)->assertStatus(422);
});
