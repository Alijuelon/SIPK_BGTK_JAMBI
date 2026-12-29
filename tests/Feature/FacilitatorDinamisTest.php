<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\LearningMaterial;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function fdUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

function fdSession(Activity $activity, User $facilitator, ?ActivityClass $class = null, array $attrs = []): ClassSession
{
    return ClassSession::create(array_merge([
        'activity_id' => $activity->id,
        'activity_class_id' => $class?->id,
        'title' => 'Sesi '.uniqid(),
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 4,
        'qr_secret_encrypted' => 'secret',
        'facilitator_id' => $facilitator->id,
    ], $attrs));
}

function fdAssignCommittee(Activity $activity, User $user, string $position): void
{
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'position' => $position,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('locks external accounts to the facilitator role from the account management screen', function () {
    $this->seed(DatabaseSeeder::class);
    $superAdmin = fdUser('super.admin@sipk.test');

    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts', [
            'name' => 'Narasumber Eksternal',
            'email' => 'nar@bgtk.test',
            'roles' => ['panitia', 'fasilitator'],
            'tipe_user' => 'eksternal',
        ])
        ->assertSessionHasErrors('roles');

    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts', [
            'name' => 'Narasumber Eksternal',
            'email' => 'nar@bgtk.test',
            'roles' => ['fasilitator'],
            'tipe_user' => 'eksternal',
        ])
        ->assertRedirect();

    $external = User::where('email', 'nar@bgtk.test')->firstOrFail();
    expect($external->tipe_user)->toBe('eksternal');
    expect($external->roles()->pluck('role')->all())->toBe(['fasilitator']);

    $this->actingAs($superAdmin)
        ->patch('/super-admin/accounts/'.$external->id.'/roles', ['roles' => ['panitia']])
        ->assertSessionHasErrors('roles');
    expect($external->fresh()->roles()->pluck('role')->all())->toBe(['fasilitator']);

    $external->forceFill(['must_change_password' => false])->save();
    $this->actingAs($external)
        ->post('/pilih-peran', ['role' => 'panitia'])
        ->assertForbidden();
});

it('hides facilitator mode from multi-role users without a teaching assignment', function () {
    $user = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
    $user->roles()->create(['role' => 'panitia']);
    $user->roles()->create(['role' => 'fasilitator']);

    $this->actingAs($user)
        ->post('/pilih-peran', ['role' => 'fasilitator'])
        ->assertForbidden();

    $this->actingAs($user)->get('/panitia')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.has_facilitator_assignment', false));
});

it('separates active classes from teaching history and scopes them to the assigned facilitator', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'fasilitator']);

    $active = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Aktif Uji']);
    $archived = Activity::factory()->create(['status' => 'completed', 'title' => 'Selesai Uji']);
    $activeClass = ActivityClass::create(['activity_id' => $active->id, 'name' => 'Kelas Aktif']);
    $archivedClass = ActivityClass::create(['activity_id' => $archived->id, 'name' => 'Kelas Selesai']);
    fdSession($active, $facilitator, $activeClass);
    fdSession($archived, $facilitator, $archivedClass);
    fdSession($active, $other);

    $this->actingAs($facilitator)->get('/fasilitator')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Dashboard'));

    $this->actingAs($facilitator)->get('/fasilitator/kelas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Classes')
            ->has('cards', 1)
            ->where('cards.0.activity_title', 'Aktif Uji')
            ->where('cards.0.class_name', 'Kelas Aktif')
            ->where('cards.0.total_jp', 4));

    $this->actingAs($facilitator)->get('/fasilitator/riwayat')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/History')
            ->has('cards', 1)
            ->where('cards.0.activity_title', 'Selesai Uji'));

    $this->actingAs($other)->get('/fasilitator/kelas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('cards', 1)
            ->where('cards.0.activity_title', 'Aktif Uji')
            ->where('cards.0.class_id', null));
});

it('opens a class detail for its facilitator and keeps finished classes read-only', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'fasilitator']);

    $active = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Aktif Detail']);
    $archived = Activity::factory()->create(['status' => 'completed', 'title' => 'Selesai Detail']);
    $activeClass = ActivityClass::create(['activity_id' => $active->id, 'name' => 'Kelas Aktif']);
    $archivedClass = ActivityClass::create(['activity_id' => $archived->id, 'name' => 'Kelas Selesai']);
    $activeSession = fdSession($active, $facilitator, $activeClass, ['title' => 'Sesi Aktif']);
    $archivedSession = fdSession($archived, $facilitator, $archivedClass, ['title' => 'Sesi Selesai']);
    fdSession($active, $other, $activeClass);

    $this->actingAs($facilitator)->get("/fasilitator/kelas/{$active->id}/{$activeClass->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/ClassDetail')
            ->where('read_only', false)
            ->where('class_info.name', 'Kelas Aktif')
            ->has('sessions', 1)
            ->where('sessions.0.id', $activeSession->id)
            ->where('sessions.0.title', 'Sesi Aktif'));

    $this->actingAs($facilitator)->get("/fasilitator/kelas/{$archived->id}/{$archivedClass->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/ClassDetail')
            ->where('read_only', true)
            ->has('sessions', 1)
            ->where('sessions.0.id', $archivedSession->id));

    $this->actingAs($facilitator)->get("/fasilitator/sesi/{$archivedSession->id}/materi")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Materials')
            ->where('readOnly', true));

    $this->actingAs($other)->get("/fasilitator/kelas/{$archived->id}/{$archivedClass->id}")
        ->assertForbidden();
});

it('serves the class detail popup as json and exports a printable pdf summary', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'fasilitator']);

    $activity = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Detail Popup']);
    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Popup']);
    fdSession($activity, $facilitator, $class, ['title' => 'Sesi Popup']);

    $this->actingAs($facilitator)->getJson("/fasilitator/kelas/{$activity->id}/{$class->id}")
        ->assertOk()
        ->assertJsonPath('class_info.name', 'Kelas Popup')
        ->assertJsonPath('read_only', false)
        ->assertJsonCount(1, 'sessions');

    $this->actingAs($other)->getJson("/fasilitator/kelas/{$activity->id}/{$class->id}")
        ->assertForbidden();

    $this->actingAs($facilitator)->get("/fasilitator/kelas/{$activity->id}/{$class->id}/ringkasan-pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($facilitator)->get("/fasilitator/kelas/{$activity->id}/{$class->id}/ringkasan-pdf?unduh=1")
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="detail-kelas-'.$activity->id.'-'.$class->id.'.pdf"');

    expect(DB::table('audit_logs')->where('event', 'fasilitator.kelas_pdf_exported')->count())->toBe(2);
});

it('lets an assigned facilitator submit a class recap and shows it to panitia', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'fasilitator']);
    $ketua = User::factory()->create(['is_active' => true]);
    $ketua->roles()->create(['role' => 'panitia']);

    $activity = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Kegiatan Rekap']);
    fdAssignCommittee($activity, $ketua, 'ketua');
    $classA = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);
    $classB = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas B']);
    fdSession($activity, $facilitator, $classA);
    fdSession($activity, $other, $classB);

    $this->actingAs($facilitator)
        ->post("/fasilitator/kegiatan/{$activity->id}/rekap-nilai/kirim", ['activity_class_id' => $classA->id])
        ->assertRedirect();
    expect(DB::table('facilitator_recap_submissions')
        ->where('activity_id', $activity->id)
        ->where('activity_class_id', $classA->id)
        ->where('user_id', $facilitator->id)
        ->exists())->toBeTrue();

    $this->actingAs($facilitator)
        ->post("/fasilitator/kegiatan/{$activity->id}/rekap-nilai/kirim", ['activity_class_id' => $classB->id])
        ->assertForbidden();

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/rekap-nilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/ScoreRecap')
            ->has('recapSubmissions', 1)
            ->where('recapSubmissions.0.class_name', 'Kelas A'));

    $this->actingAs($facilitator)->get("/fasilitator/kegiatan/{$activity->id}/rekap-nilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('recapTargets', 1)
            ->where('recapTargets.0.class_name', 'Kelas A')
            ->whereType('recapTargets.0.submitted_at', 'string'));

    $activity->update(['status' => 'completed']);
    $this->actingAs($facilitator)
        ->post("/fasilitator/kegiatan/{$activity->id}/rekap-nilai/kirim", ['activity_class_id' => $classA->id])
        ->assertStatus(422);
});

it('scopes a session-level facilitator recap to participants of their own sessions', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $activity = Activity::factory()->create(['status' => 'ongoing']);
    $session = fdSession($activity, $facilitator);
    $inSession = User::factory()->create(['is_active' => true]);
    $outside = User::factory()->create(['is_active' => true]);

    foreach ([$inSession, $outside] as $user) {
        $application = Application::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'status' => 'active_participant',
        ]);
        if ($user->is($inSession)) {
            DB::table('class_session_participants')->insert([
                'class_session_id' => $session->id,
                'user_id' => $user->id,
                'application_id' => $application->id,
                'status' => 'registered',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    $this->actingAs($facilitator)->get("/fasilitator/kegiatan/{$activity->id}/rekap-nilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.user_id', $inSession->id));
});

it('opens academic panitia routes for assigned facilitators only', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'fasilitator']);
    $activity = Activity::factory()->create(['status' => 'ongoing']);
    fdSession($activity, $facilitator);

    $this->actingAs($facilitator)->get("/panitia/kegiatan/{$activity->id}/bank-soal")->assertOk();
    $this->actingAs($facilitator)->get("/panitia/kegiatan/{$activity->id}/tugas")->assertOk();
    $this->actingAs($other)->get("/panitia/kegiatan/{$activity->id}/bank-soal")->assertForbidden();
    $this->actingAs($other)->get("/panitia/kegiatan/{$activity->id}/tugas")->assertForbidden();
});

it('includes full history details and signed teaching letters for completed classes', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('private');

    $facilitator = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
    $other->roles()->create(['role' => 'fasilitator']);
    $participant = User::factory()->create(['is_active' => true, 'name' => 'Peserta Riwayat']);

    $activity = Activity::factory()->create(['status' => 'completed', 'title' => 'Diklat Selesai']);
    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Riwayat']);
    $session = fdSession($activity, $facilitator, $class, ['title' => 'Sesi Riwayat']);

    $application = Application::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $participant->id,
        'status' => 'passed',
    ]);
    DB::table('activity_class_members')->insert([
        'activity_id' => $activity->id,
        'activity_class_id' => $class->id,
        'application_id' => $application->id,
        'user_id' => $participant->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    LearningMaterial::create([
        'class_session_id' => $session->id,
        'activity_class_id' => $class->id,
        'uploaded_by' => $facilitator->id,
        'material_type' => 'materi',
        'title' => 'Modul Sesi 1',
        'path' => 'learning-materials/modul-1.pdf',
        'mime' => 'application/pdf',
        'size' => 2048,
    ]);

    $assessment = Assessment::factory()->create([
        'activity_id' => $activity->id,
        'type' => 'pre_test',
        'title' => 'Pre-Test Riwayat',
    ]);
    EvaluationTask::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $class->id,
        'class_session_id' => $session->id,
        'assessment_id' => $assessment->id,
        'user_id' => $participant->id,
        'evaluation_type' => 'assessment',
        'status' => 'graded',
        'score' => 88,
        'feedback' => 'Sudah lengkap.',
        'started_at' => now()->subDays(2)->subMinutes(30),
        'submitted_at' => now()->subDays(2),
        'graded_at' => now()->subDay(),
    ]);

    $templateId = DB::table('document_templates')->where('type', 'surat_tugas')->where('is_active', true)->value('id');
    Storage::disk('private')->put('official-docs/st-1.pdf', '%PDF-1.4 test');
    $ownDocId = DB::table('tte_documents')->insertGetId([
        'activity_id' => $activity->id,
        'template_id' => $templateId,
        'user_id' => $facilitator->id,
        'recipient_type' => 'fasilitator',
        'source_type' => 'activity',
        'source_id' => $activity->id,
        'doc_type' => 'surat_tugas',
        'document_number' => 'BGTK/ST/2026/001',
        'verification_code' => 'code-own-st',
        'verification_url' => url('/cek-sertifikat?code=code-own-st'),
        'payload' => json_encode([]),
        'draft_values' => json_encode([]),
        'tte_status' => 'signed',
        'render_status' => 'ready',
        'file_path' => 'official-docs/st-1.pdf',
        'signed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $otherDocId = DB::table('tte_documents')->insertGetId([
        'activity_id' => $activity->id,
        'template_id' => $templateId,
        'user_id' => $other->id,
        'recipient_type' => 'fasilitator',
        'source_type' => 'activity',
        'source_id' => $activity->id,
        'doc_type' => 'surat_tugas',
        'document_number' => 'BGTK/ST/2026/002',
        'verification_code' => 'code-other-st',
        'verification_url' => url('/cek-sertifikat?code=code-other-st'),
        'payload' => json_encode([]),
        'draft_values' => json_encode([]),
        'tte_status' => 'signed',
        'render_status' => 'ready',
        'file_path' => 'official-docs/st-1.pdf',
        'signed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($facilitator)->get('/fasilitator/riwayat')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/History')
            ->has('cards', 1)
            ->has('cards.0.letters', 1)
            ->where('cards.0.letters.0.id', $ownDocId)
            ->where('cards.0.letters.0.document_number', 'BGTK/ST/2026/001'));

    $this->actingAs($facilitator)->get("/surat/{$ownDocId}/preview")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($facilitator)->get("/surat/{$otherDocId}/preview")
        ->assertForbidden();

    $this->actingAs($facilitator)->get("/fasilitator/kelas/{$activity->id}/{$class->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/ClassDetail')
            ->where('read_only', true)
            ->has('sessions.0.materials', 1)
            ->where('sessions.0.materials.0.title', 'Modul Sesi 1')
            ->has('evaluations', 1)
            ->where('evaluations.0.feedback', 'Sudah lengkap.')
            ->has('score_rows', 1)
            ->where('score_rows.0.name', 'Peserta Riwayat')
            ->where('score_rows.0.pretest', 88)
            ->where('score_rows.0.final_score', 88));
});

it('serves every class menu inside the single class page', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $activity = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Kelas Satu Halaman']);
    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Menu']);
    $session = fdSession($activity, $facilitator, $class, ['title' => 'Sesi Menu']);

    $base = "/fasilitator/kelas/{$activity->id}/{$class->id}";

    $this->actingAs($facilitator)->get($base)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/ClassDetail')
            ->where('menu', 'ringkasan')
            ->where('section', null));

    $this->actingAs($facilitator)->get($base.'?menu=kelas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'kelas')
            ->where('section.activity.id', $activity->id)
            ->where('section.canManage', false)
            ->has('section.classes', 1)
            ->has('section.sessions', 1));

    $this->actingAs($facilitator)->get($base.'?menu=materi')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/ClassDetail')
            ->where('menu', 'materi')
            ->where('section.session.id', $session->id)
            ->where('section.readOnly', false)
            ->has('section.materials', 0));

    $this->actingAs($facilitator)->get($base.'?menu=bank-soal')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'bank-soal')
            ->where('section.activity.id', $activity->id)
            ->where('section.canManage', true)
            ->has('section.assessments', 0));

    $this->actingAs($facilitator)->get($base.'?menu=tugas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'tugas')
            ->where('section.activity.id', $activity->id)
            ->where('section.canManage', true)
            ->has('section.tasks', 0));

    $this->actingAs($facilitator)->get($base.'?menu=penilaian')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'penilaian')
            ->where('section.activity.id', $activity->id)
            ->where('section.isFacilitatorRoute', true)
            ->has('section.evaluations', 0));

    $this->actingAs($facilitator)->get($base.'?menu=rekap-nilai')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'rekap-nilai')
            ->where('section.activity.id', $activity->id)
            ->where('section.isFacilitator', true)
            ->has('section.rows', 0));

    $this->actingAs($facilitator)->get($base.'?menu=rtl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'rtl')
            ->where('section.filters.activity_id', $activity->id)
            ->has('section.reports', 0));
});

it('selects a class session for materi and falls back for foreign or unknown menus', function () {
    $facilitator = User::factory()->create(['is_active' => true]);
    $facilitator->roles()->create(['role' => 'fasilitator']);
    $activity = Activity::factory()->create(['status' => 'ongoing']);
    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);
    $otherClass = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas B']);
    $first = fdSession($activity, $facilitator, $class, ['title' => 'Sesi Pertama']);
    $second = fdSession($activity, $facilitator, $class, ['title' => 'Sesi Kedua']);
    $foreign = fdSession($activity, $facilitator, $otherClass, ['title' => 'Sesi Kelas Lain']);

    $base = "/fasilitator/kelas/{$activity->id}/{$class->id}";

    $this->actingAs($facilitator)->get($base.'?menu=materi&session='.$second->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section.session.id', $second->id)
            ->where('section.session.title', 'Sesi Kedua'));

    $this->actingAs($facilitator)->get($base.'?menu=materi&session='.$foreign->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section.session.id', $first->id));

    $this->actingAs($facilitator)->get($base.'?menu=tidak-ada')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'ringkasan')
            ->where('section', null));
});
