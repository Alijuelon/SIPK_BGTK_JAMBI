<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ActivityClassMember;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\LearningMaterial;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Support\ParticipantStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function detailSetup(): array
{
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->create(['role' => 'admin_bgtk']);

    $activity = Activity::factory()->open()->create([
        'created_by' => $admin->id,
        'requirements' => [['name' => 'Surat Tugas', 'required' => true, 'notes' => '']],
    ]);

    $makeParticipant = function (string $status) use ($activity): array {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Peserta '.fake()->unique()->numerify('###')]);
        $user->roles()->create(['role' => 'peserta']);

        $app = Application::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'status' => $status,
        ]);

        return [$user, $app];
    };

    return [$activity, $admin, $makeParticipant];
}

it('shows a dedicated detail page per participant activity with a back link and blocks other users', function () {
    [$activity, $admin, $makeParticipant] = detailSetup();

    [$owner, $app] = $makeParticipant(ParticipantStatus::SELECTED);
    [$otherUser] = $makeParticipant(ParticipantStatus::SELECTED);

    // Initial list stays as a per-activity card list.
    $this->actingAs($owner)
        ->get('/kegiatan-saya')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Mine')
            ->where('applications.0.id', $app->id)
            ->where('applications.0.status_label', ParticipantStatus::label(ParticipantStatus::SELECTED)));

    // Detail page loads the same data for the owning participant.
    $this->actingAs($owner)
        ->get("/pendaftaran/{$app->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Detail')
            ->where('application.id', $app->id)
            ->where('application.activity.id', $activity->id)
            ->where('application.status', ParticipantStatus::SELECTED)
            ->where('application.status_label', ParticipantStatus::label(ParticipantStatus::SELECTED))
            ->where('application.can.confirm', true)
            ->where('application.can.withdraw', true)
            ->has('application.documents'));

    // Other participants and non-peserta roles cannot view the detail page.
    $this->actingAs($otherUser)->get("/pendaftaran/{$app->id}")->assertForbidden();
    $this->actingAs($admin)->get("/pendaftaran/{$app->id}")->assertForbidden();
});

it('scopes materials to the participant class and enriches the detail popup payload', function () {
    [$activity, $admin, $makeParticipant] = detailSetup();
    [$owner, $app] = $makeParticipant(ParticipantStatus::ACTIVE_PARTICIPANT);

    $otherActivity = Activity::factory()->open()->create(['created_by' => $admin->id]);
    $otherClass = ActivityClass::create(['activity_id' => $otherActivity->id, 'name' => 'Kelas Lain']);
    $otherSession = ClassSession::create([
        'activity_id' => $otherActivity->id,
        'activity_class_id' => $otherClass->id,
        'title' => 'Sesi Lain',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'total_jp' => 1,
        'qr_secret_encrypted' => 'secret-lain',
        'min_attendance_pct' => 80,
    ]);
    LearningMaterial::create([
        'class_session_id' => $otherSession->id,
        'activity_class_id' => $otherClass->id,
        'uploaded_by' => $admin->id,
        'title' => 'Materi Kegiatan Lain',
        'path' => 'materials/lain.pdf',
        'mime' => 'application/pdf',
        'size' => 1024,
        'material_type' => 'materi',
    ]);

    // Without a class or session, materials from other activities must not leak.
    $this->actingAs($owner)->get("/pendaftaran/{$app->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Detail')
            ->has('application.materials', 0));

    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);
    ActivityClassMember::create([
        'activity_class_id' => $class->id,
        'activity_id' => $activity->id,
        'application_id' => $app->id,
        'user_id' => $owner->id,
    ]);
    $session = ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $class->id,
        'title' => 'Sesi Kelas A',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'total_jp' => 1,
        'qr_secret_encrypted' => 'secret-a',
        'min_attendance_pct' => 80,
    ]);
    LearningMaterial::create([
        'class_session_id' => $session->id,
        'activity_class_id' => $class->id,
        'uploaded_by' => $admin->id,
        'title' => 'Materi Kelas A',
        'path' => 'materials/a.pdf',
        'mime' => 'application/pdf',
        'size' => 2048,
        'material_type' => 'materi',
    ]);
    DB::table('class_session_participants')->insert([
        'class_session_id' => $session->id,
        'user_id' => $owner->id,
        'application_id' => $app->id,
        'status' => 'present',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $classTaskId = DB::table('class_tasks')->insertGetId([
        'class_session_id' => $session->id,
        'title' => 'Tugas Sesi A',
        'instructions' => 'Unggah tugas sesi.',
        'due_at' => now()->addDays(2),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $sessionEvaluation = EvaluationTask::create([
        'user_id' => $owner->id,
        'activity_id' => $activity->id,
        'application_id' => $app->id,
        'activity_class_id' => $class->id,
        'class_session_id' => $session->id,
        'task_id' => $classTaskId,
        'evaluation_type' => 'task',
        'status' => 'in_progress',
        'started_at' => now(),
    ]);
    DB::table('attendance_records')->insert([
        'class_session_id' => $session->id,
        'user_id' => $owner->id,
        'checked_in_at' => now(),
        'status' => 'present',
        'validation_status' => 'validated',
        'method' => 'qr',
        'source' => 'qr',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tte_documents')->insert([
        'activity_id' => $activity->id,
        'application_id' => $app->id,
        'user_id' => $owner->id,
        'doc_type' => 'sertifikat',
        'document_number' => 'SERT-POPUP-1',
        'verification_code' => Str::random(32),
        'tte_status' => 'signed',
        'signed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('financial_claims')->insert([
        'activity_id' => $activity->id,
        'user_id' => $owner->id,
        'amount' => 150000,
        'status' => 'draft',
        'note' => 'Perjalanan dinas',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $task = TaskDefinition::factory()->create([
        'activity_id' => $activity->id,
        'activity_class_id' => $class->id,
        'created_by' => $admin->id,
        'due_at' => now()->addDay(),
    ]);
    DB::table('task_definitions')->where('id', $task->id)->update(['allowed_mimes' => json_encode(['pdf'])]);
    $report = EvaluationTask::create([
        'user_id' => $owner->id,
        'activity_id' => $activity->id,
        'application_id' => $app->id,
        'evaluation_type' => 'rtl',
        'task_type' => 'rtl',
        'status' => 'draft',
        'started_at' => now(),
        'title' => 'Rencana RTL',
        'plan_text' => 'Rencana tindak lanjut',
        'implementation_text' => 'Pelaksanaan',
        'result_text' => 'Hasil',
    ]);

    $this->actingAs($owner)->get("/pendaftaran/{$app->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Detail')
            ->has('application.sessions', 1)
            ->has('application.materials', 1)
            ->where('application.materials.0.title', 'Materi Kelas A')
            ->has('application.task_definitions', 1)
            ->where('application.task_definitions.0.id', $task->id)
            ->where('application.task_definitions.0.instructions', $task->instructions)
            ->where('application.task_definitions.0.allowed_mimes', ['pdf'])
            ->has('application.task_definitions.0.is_past_due')
            ->has('application.session_tasks', 1)
            ->where('application.session_tasks.0.task_id', $classTaskId)
            ->where('application.session_tasks.0.id', $sessionEvaluation->id)
            ->where('application.session_tasks.0.session_title', 'Sesi Kelas A')
            ->where('application.session_tasks.0.is_past_due', false)
            ->has('application.attendance_records', 1)
            ->where('application.attendance_records.0.session_title', 'Sesi Kelas A')
            ->where('application.attendance_records.0.validation_status', 'validated')
            ->has('application.scan_sessions', 1)
            ->where('application.scan_sessions.0.id', $session->id)
            ->has('application.certificates', 1)
            ->where('application.certificates.0.document_number', 'SERT-POPUP-1')
            ->where('application.certificates.0.preview_url', fn ($url) => str_contains($url, '/pratinjau'))
            ->has('application.claims', 1)
            ->where('application.claims.0.amount', 150000)
            ->where('application.claim_window.is_open', true)
            ->where('application.rtl_report.id', $report->id)
            ->where('application.rtl_report.title', 'Rencana RTL')
            ->where('application.rtl_report.plan_text', 'Rencana tindak lanjut')
            ->where('application.rtl_report.implementation_text', 'Pelaksanaan')
            ->where('application.rtl_report.result_text', 'Hasil'));

    $this->actingAs($owner)->get("/tugas/{$task->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/TaskDetail')
            ->where('backHref', "/pendaftaran/{$app->id}"));

    $this->actingAs($owner)->get("/rtl/{$report->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Rtl/Show')
            ->where('backHref', "/pendaftaran/{$app->id}"));
});
