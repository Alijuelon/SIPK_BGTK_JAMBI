<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\User;
use App\Services\RtlService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function rtlUser(string $role, array $attrs = []): User
{
    $user = User::factory()->create(array_merge([
        'is_active' => true,
        'two_factor_confirmed_at' => now(),
    ], $attrs));
    $user->roles()->create(['role' => $role]);

    return $user;
}

function rtlSeedBase(): array
{
    (new DatabaseSeeder)->run();

    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
    $panitia = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $fasilitator = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $activity = Activity::where('title', 'Pelatihan Pembelajaran Mendalam SD')->firstOrFail();
    $app = Application::where('activity_id', $activity->id)->where('user_id', $peserta->id)->firstOrFail();

    return compact('admin', 'panitia', 'pimpinan', 'fasilitator', 'peserta', 'activity', 'app');
}

function rtlMakeActivity(User $admin, ?string $dueDate, ?string $endsAt = null): Activity
{
    $ends = $endsAt ?? now()->subDays(3)->toDateString();
    $id = DB::table('activities')->insertGetId([
        'title' => 'Kegiatan RTL '.uniqid(),
        'type' => 'Pelatihan',
        'mode' => 'Luring',
        'description' => 'Kegiatan uji RTL',
        'location' => 'Aula',
        'level' => 'SD',
        'region' => 'Kota Bandung',
        'gtk_type' => 'Guru Kelas',
        'starts_at' => now()->subDays(6)->toDateString(),
        'ends_at' => $ends,
        'rtl_due_date' => $dueDate,
        'registration_opens_at' => now()->subDays(20)->toDateString(),
        'registration_closes_at' => now()->subDays(7)->toDateString(),
        'quota' => 40,
        'minimum_attendance' => 80,
        'passing_score' => 70,
        'status' => 'ongoing',
        'approval_status' => 'approved',
        'required_documents' => json_encode(['Surat Tugas']),
        'created_by' => $admin->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Activity::findOrFail($id);
}

function rtlIssueCertificate(Activity $activity, User $user, Application $app): int
{
    $docId = DB::table('tte_documents')->insertGetId([
        'activity_id' => $activity->id,
        'application_id' => $app->id,
        'user_id' => $user->id,
        'doc_type' => 'sertifikat',
        'document_number' => 'BGTK/SERT/'.uniqid(),
        'verification_code' => bin2hex(random_bytes(20)),
        'tte_status' => 'signed',
        'signed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $docId;
}

/** @return array{0: User, 1: Application, 2: EvaluationTask|null} */
function rtlParticipant(Activity $activity, ?int $classId = null, string $name = 'Peserta RTL'): array
{
    $user = rtlUser('peserta', ['name' => $name]);
    $app = Application::create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'status' => 'passed',
        'submitted_at' => now()->subDays(5),
    ]);
    if ($classId) {
        DB::table('activity_class_members')->insert([
            'activity_class_id' => $classId,
            'activity_id' => $activity->id,
            'application_id' => $app->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    rtlIssueCertificate($activity, $user, $app);
    $service = app(RtlService::class);
    $service->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $app->id)->value('id')
    );
    $report = EvaluationTask::where('task_type', 'rtl')
        ->where('user_id', $user->id)
        ->where('activity_id', $activity->id)
        ->first();

    return [$user, $app, $report];
}

function rtlPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Tindak lanjut modul ajar',
        'plan_text' => 'Rencana penerapan di kelas.',
        'implementation_text' => 'Pelaksanaan pembelajaran berbasis proyek.',
        'result_text' => 'Peserta didik lebih aktif.',
    ], $overrides);
}

it('materializes RTL reports only for issued certificates when the activity has a due date', function () {
    $ctx = rtlSeedBase();
    $service = app(RtlService::class);

    // Open seeded activity has an RTL due date and materializes on signing via service
    $docId = rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = $service->ensureForCertificate($docId);
    expect($report)->not->toBeNull();
    expect($report->status)->toBe('draft');
    expect(EvaluationTask::where('task_type', 'rtl')->where('user_id', $ctx['peserta']->id)->count())->toBe(1);

    // Activity without due date: no report
    $noDue = rtlMakeActivity($ctx['admin'], null);
    [$userNoDue, $appNoDue] = rtlParticipant($noDue, null, 'Tanpa Tenggat');
    $reportNoDue = EvaluationTask::where('task_type', 'rtl')->where('user_id', $userNoDue->id)->where('activity_id', $noDue->id)->first();
    // rtlParticipant creates its cert directly; ensureForCertificate should not create a report without due date
    expect($reportNoDue)->toBeNull();

    // Revoked certificate is not eligible
    $docIdPending = DB::table('tte_documents')->where('application_id', $appNoDue->id)->value('id');
    DB::table('tte_documents')->where('id', $docIdPending)->update(['tte_status' => 'revoked']);
    expect($service->ensureForCertificate((int) $docIdPending))->toBeNull();

    // Setting due date later backfills signed certificates through monitoring endpoint
    DB::table('activity_committees')->insert([
        'activity_id' => $noDue->id,
        'user_id' => $ctx['panitia']->id,
        'position' => 'ketua',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tte_documents')->where('id', $docIdPending)->update(['tte_status' => 'signed']);

    $this->actingAs($ctx['panitia'])
        ->patch("/panitia/kegiatan/{$noDue->id}/rtl/tenggat", ['rtl_due_date' => now()->addDays(10)->toDateString()])
        ->assertRedirect();
    expect(EvaluationTask::where('task_type', 'rtl')->where('user_id', $userNoDue->id)->where('activity_id', $noDue->id)->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'rtl.due_date_updated')->exists())->toBeTrue();

    // Due date before end date is rejected
    $this->actingAs($ctx['panitia'])
        ->patch("/panitia/kegiatan/{$noDue->id}/rtl/tenggat", ['rtl_due_date' => now()->subDays(10)->toDateString()])
        ->assertSessionHasErrors('rtl_due_date');
});

it('lets a participant save draft, submit on time, and blocks other participants', function () {
    $ctx = rtlSeedBase();
    rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = app(RtlService::class)->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $ctx['app']->id)->value('id')
    );

    $this->actingAs($ctx['peserta'])
        ->get('/rtl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Rtl/Index')->has('reports', 1));

    $this->actingAs($ctx['peserta'])
        ->get("/rtl/{$report->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Rtl/Show')->where('report.state', 'belum_dikirim'));

    // Draft save stores editable fields without submitting
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/draf", rtlPayload(['title' => 'Draf awal']))
        ->assertRedirect();
    $report->refresh();
    expect($report->title)->toBe('Draf awal');
    expect($report->status)->toBe('draft');

    // Submit requires all fields
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/ajukan", ['title' => 'Belum lengkap'])
        ->assertSessionHasErrors(['plan_text', 'implementation_text', 'result_text']);
    expect($report->fresh()->status)->toBe('draft');

    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/ajukan", rtlPayload())
        ->assertRedirect();
    $report->refresh();
    expect($report->status)->toBe('submitted');
    expect($report->is_late)->toBeFalse();
    expect($report->submitted_at)->not->toBeNull();
    expect(app(RtlService::class)->stateFor($report, $ctx['activity']))->toBe('terkirim');
    expect(DB::table('audit_logs')->where('event', 'rtl.submitted')->exists())->toBeTrue();

    // Another participant cannot view, edit, or list this report
    $other = rtlUser('peserta');
    $this->actingAs($other)->get("/rtl/{$report->id}")->assertForbidden();
    $this->actingAs($other)->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertForbidden();
    $this->actingAs($other)->post("/rtl/{$report->id}/draf", rtlPayload())->assertForbidden();

    // Participant cannot access facilitator or panitia endpoints
    $this->actingAs($ctx['peserta'])->get('/fasilitator/rtl')->assertForbidden();
    $this->actingAs($ctx['peserta'])->get("/panitia/kegiatan/{$ctx['activity']->id}/rtl")->assertForbidden();
});

it('flags submissions after the deadline as late', function () {
    $ctx = rtlSeedBase();
    $activity = rtlMakeActivity($ctx['admin'], now()->subDay()->toDateString(), now()->subDays(5)->toDateString());
    [$user, , $report] = rtlParticipant($activity);

    $this->actingAs($user)->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertRedirect();
    $report->refresh();

    expect($report->status)->toBe('submitted');
    expect($report->is_late)->toBeTrue();
    expect(app(RtlService::class)->stateFor($report, $activity))->toBe('terlambat');

    $this->actingAs($user)
        ->get("/rtl/{$report->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.state', 'terlambat')->where('report.is_late', true));
});

it('grades within 0-100, locks after grading, and audits grade changes after final', function () {
    $ctx = rtlSeedBase();
    rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = app(RtlService::class)->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $ctx['app']->id)->value('id')
    );
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertRedirect();

    // Non-facilitator roles and unrelated facilitators are rejected
    $otherFacilitator = rtlUser('fasilitator');
    $this->actingAs($otherFacilitator)
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 90, 'feedback' => 'Tidak berhak'])
        ->assertForbidden();
    $this->actingAs($ctx['peserta'])
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 90, 'feedback' => 'Tidak berhak'])
        ->assertForbidden();
    $this->actingAs($ctx['panitia'])
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 90, 'feedback' => 'Tidak berhak'])
        ->assertForbidden();

    // Validation on score range and required feedback
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 120, 'feedback' => ''])
        ->assertSessionHasErrors(['score', 'feedback']);
    expect($report->fresh()->status)->toBe('submitted');

    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 88.5, 'feedback' => 'Sesuai rencana'])
        ->assertRedirect();
    $report->refresh();
    expect($report->status)->toBe('graded');
    expect($report->score)->toBe(88.5);
    expect($report->graded_by)->toBe($ctx['fasilitator']->id);
    expect($report->finalized_at)->not->toBeNull();
    expect(DB::table('notifications')->where('type', 'rtl.graded')->where('user_id', $ctx['peserta']->id)->exists())->toBeTrue();

    $finalizedAt = $report->finalized_at;

    // Regrade after final keeps finalized_at and records before/after values
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/nilai", ['score' => 91.25, 'feedback' => 'Revisi penilaian', 'reason' => 'Koreksi rubrik'])
        ->assertRedirect();
    $report->refresh();
    expect($report->score)->toBe(91.25);
    expect($report->feedback)->toBe('Revisi penilaian');
    expect($report->finalized_at->equalTo($finalizedAt))->toBeTrue();

    $audit = DB::table('audit_logs')->where('event', 'rtl.grade_changed')->latest('id')->first();
    expect($audit)->not->toBeNull();
    expect(json_decode($audit->before_values, true)['score'])->toEqual(88.5);
    expect(json_decode($audit->after_values, true)['score'])->toEqual(91.25);

    // Locked after grading: participant cannot edit, resubmit, upload, or delete
    Storage::fake('private');
    $file = UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf');
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/draf", rtlPayload(['title' => 'Ubah']))->assertStatus(422);
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertStatus(422);
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/bukti", ['file' => $file])->assertStatus(422);

    // Required attempts after grading are rejected
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/minta-revisi", [
            'feedback' => 'Revisi',
            'revision_due_at' => now()->addDays(3)->toDateString(),
        ])
        ->assertStatus(422);

    // State is graded and visible on participant page
    expect(app(RtlService::class)->stateFor($report, $ctx['activity']))->toBe('dinilai');
    $this->actingAs($ctx['peserta'])
        ->get("/rtl/{$report->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.state', 'dinilai')->where('report.score_label', '91,25'));
});

it('allows one revision round with a revision deadline and locks after it passes', function () {
    $ctx = rtlSeedBase();
    rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = app(RtlService::class)->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $ctx['app']->id)->value('id')
    );
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertRedirect();

    // Cannot request revision for a draft
    $draft = rtlParticipant($ctx['activity'], null, 'Peserta Draft')[2];
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$draft->id}/minta-revisi", [
            'feedback' => 'Belum diajukan',
            'revision_due_at' => now()->addDays(3)->toDateString(),
        ])
        ->assertStatus(422);

    // Revision due date must be in the future
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/minta-revisi", [
            'feedback' => 'Perbaiki',
            'revision_due_at' => now()->subDay()->toDateString(),
        ])
        ->assertSessionHasErrors('revision_due_at');

    $due = now()->addDays(3)->toDateString();
    $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/minta-revisi", ['feedback' => 'Perbaiki hasil', 'revision_due_at' => $due])
        ->assertRedirect();
    $report->refresh();
    expect($report->status)->toBe('revision');
    expect($report->revision_count)->toBe(1);
    expect($report->revision_due_at)->not->toBeNull();
    expect(app(RtlService::class)->stateFor($report, $ctx['activity']))->toBe('perlu_revisi');
    expect(DB::table('notifications')->where('type', 'rtl.revision_requested')->where('user_id', $ctx['peserta']->id)->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'rtl.revision_requested')->exists())->toBeTrue();

    // Second revision request is not allowed
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload(['result_text' => 'Hasil diperbaiki']))->assertRedirect();
    expect($report->fresh()->status)->toBe('submitted');
    $resp = $this->actingAs($ctx['fasilitator'])
        ->post("/fasilitator/rtl/{$report->id}/minta-revisi", ['feedback' => 'Revisi kedua', 'revision_due_at' => $due])
        ->assertStatus(422);

    // Locked once the revision deadline passes in revision state
    EvaluationTask::whereKey($report->id)->update(['status' => 'revision', 'revision_due_at' => now()->subHour()]);
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertStatus(422);
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/draf", rtlPayload())->assertStatus(422);
});

it('validates and stores RTL evidence privately with policy-protected audited downloads', function () {
    Storage::fake('private');
    $ctx = rtlSeedBase();
    rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = app(RtlService::class)->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $ctx['app']->id)->value('id')
    );

    $valid = UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf');
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/bukti", ['file' => $valid])->assertRedirect();
    $attachment = DB::table('rtl_attachments')->where('evaluation_id', $report->id)->first();
    expect($attachment)->not->toBeNull();
    expect(Storage::disk('private')->exists($attachment->path))->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'rtl.attachment_uploaded')->exists())->toBeTrue();

    // Invalid extension and mismatched content are rejected
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/bukti", ['file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
        ->assertSessionHasErrors('file');
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/bukti", ['file' => UploadedFile::fake()->create('teks.pdf', 10, 'text/plain')])
        ->assertSessionHasErrors('file');

    // Oversized file rejected (limit 10 MB)
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/bukti", ['file' => UploadedFile::fake()->create('besar.pdf', 10241, 'application/pdf')])
        ->assertSessionHasErrors('file');

    // Max 5 files
    for ($i = 0; $i < 4; $i++) {
        $this->actingAs($ctx['peserta'])
            ->post("/rtl/{$report->id}/bukti", ['file' => UploadedFile::fake()->create("tambahan{$i}.pdf", 20, 'application/pdf')])
            ->assertRedirect();
    }
    expect(DB::table('rtl_attachments')->where('evaluation_id', $report->id)->count())->toBe(5);
    $this->actingAs($ctx['peserta'])
        ->post("/rtl/{$report->id}/bukti", ['file' => UploadedFile::fake()->create('keenam.pdf', 20, 'application/pdf')])
        ->assertStatus(422);

    // Download access: owner, assigned facilitator, committee member allowed; others forbidden
    $this->actingAs($ctx['peserta'])->get("/rtl/bukti/{$attachment->id}/unduh")->assertOk();
    expect(DB::table('audit_logs')->where('event', 'rtl.attachment_downloaded')->exists())->toBeTrue();

    $otherPeserta = rtlUser('peserta');
    $this->actingAs($otherPeserta)->get("/rtl/bukti/{$attachment->id}/unduh")->assertForbidden();

    $otherFacilitator = rtlUser('fasilitator');
    $this->actingAs($otherFacilitator)->get("/rtl/bukti/{$attachment->id}/unduh")->assertForbidden();
    $this->actingAs($ctx['fasilitator'])->get("/rtl/bukti/{$attachment->id}/unduh")->assertOk();
    $this->actingAs($ctx['panitia'])->get("/rtl/bukti/{$attachment->id}/unduh")->assertOk();

    // Delete removes the stored file and records audit
    $this->actingAs($ctx['peserta'])->delete("/rtl/{$report->id}/bukti/{$attachment->id}")->assertRedirect();
    expect(DB::table('rtl_attachments')->where('id', $attachment->id)->exists())->toBeFalse();
    expect(Storage::disk('private')->exists($attachment->path))->toBeFalse();
    expect(DB::table('audit_logs')->where('event', 'rtl.attachment_deleted')->exists())->toBeTrue();
});

it('scopes facilitator RTL queue and grading to their own classes and activities', function () {
    $ctx = rtlSeedBase();
    $activity = rtlMakeActivity($ctx['admin'], now()->addDays(10)->toDateString());
    $classA = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);
    $classB = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas B']);

    $facA = rtlUser('fasilitator', ['name' => 'Fasilitator A']);
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classA->id,
        'facilitator_id' => $facA->id,
        'title' => 'Sesi A',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-a',
    ]);
    $facB = rtlUser('fasilitator', ['name' => 'Fasilitator B']);
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classB->id,
        'facilitator_id' => $facB->id,
        'title' => 'Sesi B',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-b',
    ]);

    [$userA, , $reportA] = rtlParticipant($activity, $classA->id, 'Peserta Kelas A');
    [$userB, , $reportB] = rtlParticipant($activity, $classB->id, 'Peserta Kelas B');
    $this->actingAs($userA)->post("/rtl/{$reportA->id}/ajukan", rtlPayload())->assertRedirect();
    $this->actingAs($userB)->post("/rtl/{$reportB->id}/ajukan", rtlPayload())->assertRedirect();

    $this->actingAs($facA)
        ->get('/fasilitator/rtl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Rtl')
            ->has('reports', 1)
            ->where('reports.0.id', $reportA->id)
            ->where('counts.queue', 1));

    $this->actingAs($facA)
        ->post("/fasilitator/rtl/{$reportB->id}/nilai", ['score' => 80, 'feedback' => 'Bukan kelas saya'])
        ->assertForbidden();
    $this->actingAs($facB)
        ->post("/fasilitator/rtl/{$reportA->id}/nilai", ['score' => 80, 'feedback' => 'Bukan kelas saya'])
        ->assertForbidden();
    $this->actingAs($facA)
        ->post("/fasilitator/rtl/{$reportA->id}/nilai", ['score' => 80, 'feedback' => 'Kelas saya'])
        ->assertRedirect();
    expect($reportA->fresh()->status)->toBe('graded');
});

it('provides panitia compliance monitoring, filters, Excel export, and pimpinan stats', function () {
    $ctx = rtlSeedBase();
    $activity = rtlMakeActivity($ctx['admin'], now()->addDays(10)->toDateString());
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $ctx['panitia']->id,
        'position' => 'pj',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $classA = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);

    [$u1, , $r1] = rtlParticipant($activity, $classA->id, 'Belum Kirim');
    [$u2, , $r2] = rtlParticipant($activity, $classA->id, 'Sudah Kirim');
    [$u3, , $r3] = rtlParticipant($activity, $classA->id, 'Perlu Revisi');
    [$u4, , $r4] = rtlParticipant($activity, $classA->id, 'Sudah Dinilai');
    [$u5, , $r5] = rtlParticipant($activity, $classA->id, 'Terlambat');

    $this->actingAs($u2)->post("/rtl/{$r2->id}/ajukan", rtlPayload())->assertRedirect();
    $this->actingAs($u3)->post("/rtl/{$r3->id}/ajukan", rtlPayload())->assertRedirect();
    $this->actingAs($u4)->post("/rtl/{$r4->id}/ajukan", rtlPayload())->assertRedirect();
    $this->actingAs($u5)->post("/rtl/{$r5->id}/ajukan", rtlPayload())->assertRedirect();

    // Need a facilitator on the activity for revision/grading via service
    $fac = rtlUser('fasilitator');
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classA->id,
        'facilitator_id' => $fac->id,
        'title' => 'Sesi',
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret',
    ]);
    app(RtlService::class)->requestRevision($r3, 'Revisi', now()->addDays(3)->toDateString(), $fac);
    app(RtlService::class)->grade($r4, 85.5, 'Bagus', $fac, null);
    $r5->update(['is_late' => true]);

    $this->actingAs($ctx['panitia'])
        ->get("/panitia/kegiatan/{$activity->id}/rtl")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/RtlCompliance')
            ->has('rows', 5)
            ->where('summary.total', 5)
            ->where('summary.belum_dikirim', 1)
            ->where('summary.terkirim', 1)
            ->where('summary.perlu_revisi', 1)
            ->where('summary.dinilai', 1)
            ->where('summary.terlambat', 1));

    $this->actingAs($ctx['panitia'])
        ->get("/panitia/kegiatan/{$activity->id}/rtl?state=terkirim")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.id', $r2->id)
            ->where('rows.0.submitted_at', fn ($value) => is_string($value) && str_ends_with($value, '+00:00')));

    $this->actingAs($ctx['panitia'])
        ->get("/panitia/kegiatan/{$activity->id}/rtl?search=Sudah%20Dinilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.id', $r4->id));

    Excel::fake();
    $response = $this->actingAs($ctx['panitia'])->get("/panitia/kegiatan/{$activity->id}/rtl/export");
    $response->assertOk();
    Excel::assertDownloaded('rtl-kegiatan-'.$activity->id.'.xlsx', fn ($export) => $export->collection()->count() === 5);
    expect(DB::table('audit_logs')->where('event', 'rtl.exported')->exists())->toBeTrue();

    // Unrelated committee member cannot monitor or export
    $foreignPanitia = rtlUser('panitia');
    $this->actingAs($foreignPanitia)->get("/panitia/kegiatan/{$activity->id}/rtl")->assertForbidden();
    $this->actingAs($foreignPanitia)->get("/panitia/kegiatan/{$activity->id}/rtl/export")->assertForbidden();
    $this->actingAs($foreignPanitia)->patch("/panitia/kegiatan/{$activity->id}/rtl/tenggat", ['rtl_due_date' => now()->addDays(5)->toDateString()])->assertForbidden();
    $this->actingAs($ctx['fasilitator'])->get("/panitia/kegiatan/{$activity->id}/rtl")->assertForbidden();

    // Pimpinan dashboard receives RTL compliance stats
    $this->actingAs($ctx['pimpinan'])
        ->get('/pimpinan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Dashboard')->has('rtlStats'));
});

it('sends H-7, H-1, and overdue reminders in-app idempotently', function () {
    $ctx = rtlSeedBase();

    $h7 = rtlMakeActivity($ctx['admin'], now('Asia/Jakarta')->addDays(7)->toDateString());
    [, , $r7] = rtlParticipant($h7);
    $h1 = rtlMakeActivity($ctx['admin'], now('Asia/Jakarta')->addDays(1)->toDateString());
    [, , $r1] = rtlParticipant($h1);
    $overdue = rtlMakeActivity($ctx['admin'], now('Asia/Jakarta')->subDay()->toDateString());
    [, , $r0] = rtlParticipant($overdue);
    $far = rtlMakeActivity($ctx['admin'], now('Asia/Jakarta')->addDays(10)->toDateString());
    [, , $rFar] = rtlParticipant($far);
    $submitted = rtlMakeActivity($ctx['admin'], now('Asia/Jakarta')->addDays(1)->toDateString());
    [$subUser, , $rSub] = rtlParticipant($submitted);
    $this->actingAs($subUser)->post("/rtl/{$rSub->id}/ajukan", rtlPayload())->assertRedirect();

    expect($r7->status)->toBe('draft');
    expect($r1->status)->toBe('draft');
    expect($r0->status)->toBe('draft');

    $this->artisan('rtl:send-reminders')->assertSuccessful();

    expect(DB::table('notifications')->where('type', 'rtl.reminder.h7')->where('user_id', $r7->user_id)->count())->toBe(1);
    expect(DB::table('notifications')->where('type', 'rtl.reminder.h1')->where('user_id', $r1->user_id)->count())->toBe(1);
    expect(DB::table('notifications')->where('type', 'rtl.reminder.overdue')->where('user_id', $r0->user_id)->count())->toBe(1);
    expect(DB::table('notifications')->where('type', 'rtl.reminder.h7')->where('user_id', $rFar->user_id)->count())->toBe(0);
    expect(DB::table('notifications')->where('type', 'like', 'rtl.reminder.%')->where('user_id', $subUser->id)->count())->toBe(0);
    expect(DB::table('rtl_reminders')->count())->toBe(3);

    // Second run is idempotent
    $this->artisan('rtl:send-reminders')->assertSuccessful();
    expect(DB::table('rtl_reminders')->count())->toBe(3);
    expect(DB::table('notifications')->where('type', 'like', 'rtl.reminder.%')->count())->toBe(3);
});

it('prevents submission when the certificate has been revoked', function () {
    $ctx = rtlSeedBase();
    rtlIssueCertificate($ctx['activity'], $ctx['peserta'], $ctx['app']);
    $report = app(RtlService::class)->ensureForCertificate(
        (int) DB::table('tte_documents')->where('application_id', $ctx['app']->id)->value('id')
    );
    DB::table('tte_documents')->where('application_id', $ctx['app']->id)->update(['tte_status' => 'revoked']);

    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/ajukan", rtlPayload())->assertForbidden();
    $this->actingAs($ctx['peserta'])->post("/rtl/{$report->id}/draf", rtlPayload())->assertForbidden();
    expect($report->fresh()->status)->toBe('draft');
});
