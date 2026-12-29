<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\TaskDefinition;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('renders ketua activity list grouped with stage and detail page with authorization', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $activity = Activity::whereHas('committees', fn ($q) => $q->where('user_id', $ketua->id)->where('position', 'ketua'))
        ->firstOrFail();

    $this->actingAs($ketua)
        ->get('/panitia/ketua/kegiatan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Ketua/Kegiatan')
            ->has('activities.0.stage'));

    $this->actingAs($ketua)
        ->get("/panitia/ketua/kegiatan/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Ketua/KegiatanDetail')
            ->where('activities.0.id', $activity->id));

    $other = Activity::whereDoesntHave('committees', fn ($q) => $q->where('user_id', $ketua->id)->where('position', 'ketua'))
        ->first();
    if ($other) {
        $this->actingAs($ketua)->get("/panitia/ketua/kegiatan/{$other->id}")->assertForbidden();
    }

    $this->actingAs($pj)->get("/panitia/ketua/kegiatan/{$activity->id}")->assertForbidden();
});

it('handles bulk attendance route before record route and scopes export csv', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $fac1 = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();
    $fac2 = User::factory()->create(['is_active' => true]);
    $fac2->roles()->create(['role' => 'fasilitator']);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $c1 = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Alpha']);
    $c2 = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Beta']);

    $s1 = ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $c1->id,
        'facilitator_id' => $fac1->id,
        'title' => 'Sesi Alpha',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 2,
        'qr_interval_seconds' => 30,
        'qr_open_before_minutes' => 15,
        'qr_open_after_minutes' => 15,
        'qr_secret_encrypted' => bin2hex(random_bytes(8)),
    ]);

    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $c2->id,
        'facilitator_id' => $fac2->id,
        'title' => 'Sesi Beta',
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(2)->addHours(2),
        'total_jp' => 2,
        'qr_interval_seconds' => 30,
        'qr_open_before_minutes' => 15,
        'qr_open_after_minutes' => 15,
        'qr_secret_encrypted' => bin2hex(random_bytes(8)),
    ]);

    $anggota = User::factory()->create(['is_active' => true]);
    $anggota->roles()->create(['role' => 'panitia']);
    $activity->committees()->create(['user_id' => $anggota->id, 'position' => 'anggota']);

    $this->actingAs($ketua)
        ->patch("/sesi/{$s1->id}/presensi/bulk", ['action' => 'validate', 'record_ids' => []])
        ->assertForbidden();
    $this->actingAs($anggota)
        ->patch("/sesi/{$s1->id}/presensi/bulk", ['action' => 'validate', 'record_ids' => []])
        ->assertSessionHasErrors('record_ids');

    $csvResponse = $this->actingAs($fac1)->get("/kegiatan/{$activity->id}/presensi/rekap/export");
    $csvResponse->assertOk();
    $csv = $csvResponse->getContent();
    expect($csv)->toContain('Kelas Alpha');
    expect($csv)->not->toContain('Kelas Beta');
});

it('prevents deleting class with sessions or tasks and supports task update', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $facilitator = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();
    $anggota = User::where('email', 'panitia.anggota@sipk.test')->firstOrFail();
    $activity = Activity::whereHas('committees', fn ($q) => $q->where('user_id', $ketua->id)->where('position', 'ketua'))
        ->firstOrFail();

    $classWithSession = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Bersesi']);
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classWithSession->id,
        'facilitator_id' => $facilitator->id,
        'title' => 'Sesi Terikat',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'total_jp' => 1,
        'qr_interval_seconds' => 30,
        'qr_open_before_minutes' => 15,
        'qr_open_after_minutes' => 15,
        'qr_secret_encrypted' => bin2hex(random_bytes(8)),
    ]);
    $this->actingAs($facilitator)->delete("/panitia/kelas/{$classWithSession->id}")->assertForbidden();
    $this->actingAs($anggota)->delete("/panitia/kelas/{$classWithSession->id}")->assertStatus(422);

    $classWithTask = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas Bertugas']);
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classWithTask->id,
        'facilitator_id' => $facilitator->id,
        'title' => 'Sesi Bertugas',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'total_jp' => 1,
        'qr_interval_seconds' => 30,
        'qr_open_before_minutes' => 15,
        'qr_open_after_minutes' => 15,
        'qr_secret_encrypted' => bin2hex(random_bytes(8)),
    ]);
    $task = TaskDefinition::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $classWithTask->id,
        'created_by' => $ketua->id,
        'title' => 'Tugas Awal',
        'instructions' => 'Instruksi awal',
        'due_at' => now()->addDays(2),
        'status' => 'published',
    ]);
    $this->actingAs($anggota)->delete("/panitia/kelas/{$classWithTask->id}")->assertStatus(422);

    $this->actingAs($facilitator)
        ->patch("/panitia/tugas-definisi/{$task->id}", [
            'title' => 'Tugas Revisi',
            'instructions' => 'Instruksi diperbarui',
            'due_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
        ])
        ->assertRedirect();
    expect($task->fresh()->title)->toBe('Tugas Revisi');
});

it('scopes classless session facilitator grading and supports final report revision loop', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $fac = User::where('email', 'fasilitator.1@sipk.test')->firstOrFail();

    $activity = Activity::whereHas('committees', fn ($q) => $q->where('user_id', $ketua->id)->where('position', 'ketua'))
        ->firstOrFail();
    $activity->update(['status' => 'completed']);

    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $otherPeserta = User::factory()->create(['is_active' => true]);
    $otherPeserta->roles()->create(['role' => 'peserta']);

    $session = ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => null,
        'facilitator_id' => $fac->id,
        'title' => 'Sesi Tanpa Kelas',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(),
        'total_jp' => 1,
        'qr_interval_seconds' => 30,
        'qr_open_before_minutes' => 15,
        'qr_open_after_minutes' => 15,
        'qr_secret_encrypted' => bin2hex(random_bytes(8)),
    ]);

    $application = Application::firstOrCreate(
        ['activity_id' => $activity->id, 'user_id' => $peserta->id],
        ['status' => 'active_participant'],
    );
    DB::table('class_session_participants')->insert([
        'class_session_id' => $session->id,
        'application_id' => $application->id,
        'user_id' => $peserta->id,
        'status' => 'active_participant',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ownEval = EvaluationTask::create([
        'activity_id' => $activity->id,
        'class_session_id' => $session->id,
        'user_id' => $peserta->id,
        'evaluation_type' => 'task',
        'status' => 'submitted',
        'started_at' => now()->subHour(),
        'submitted_at' => now(),
    ]);
    EvaluationTask::create([
        'activity_id' => $activity->id,
        'class_session_id' => null,
        'user_id' => $otherPeserta->id,
        'evaluation_type' => 'task',
        'status' => 'submitted',
        'started_at' => now()->subHour(),
        'submitted_at' => now(),
    ]);

    $this->actingAs($fac)->post("/fasilitator/penilaian/{$ownEval->id}", ['score' => 88])->assertRedirect();
    expect((float) $ownEval->fresh()->score)->toBe(88.0);

    $this->actingAs($fac)
        ->get("/fasilitator/kegiatan/{$activity->id}/penilaian")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('evaluations', fn ($items) => collect($items)->contains('id', $ownEval->id)
                && ! collect($items)->contains('user_id', $otherPeserta->id)));

    // Final report return & resubmit loop
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/laporan-akhir/ajukan")->assertRedirect();
    expect($activity->fresh()->final_report_status)->toBe('submitted');

    $this->actingAs($pj)
        ->post("/kegiatan/{$activity->id}/laporan-akhir/kembalikan", ['note' => 'Lengkapi lampiran presensi.'])
        ->assertRedirect();
    $activity->refresh();
    expect($activity->final_report_status)->toBe('revision');
    expect($activity->final_report_note)->toBe('Lengkapi lampiran presensi.');

    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/laporan-akhir/ajukan")->assertRedirect();
    expect($activity->fresh()->final_report_status)->toBe('submitted');
});
