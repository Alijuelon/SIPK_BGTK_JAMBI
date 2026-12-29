<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\User;
use App\Support\PanitiaWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** @return array{Activity, array<string, User>} */
function workspaceTeam(array $attributes = []): array
{
    $activity = Activity::factory()->create(['status' => 'ongoing', ...$attributes]);
    $team = [];
    foreach (['pj', 'ketua', 'anggota', 'keuangan'] as $position) {
        $team[$position] = User::factory()->create(['is_active' => true]);
        $team[$position]->roles()->create(['role' => 'panitia']);
        $activity->committees()->create(['user_id' => $team[$position]->id, 'position' => $position]);
    }

    return [$activity, $team];
}

function workspaceFacilitator(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'fasilitator']);

    return $user;
}

it('opens every tab and section for each committee position', function () {
    [$activity, $team] = workspaceTeam();
    $expectedTabs = ['pj' => 3, 'ketua' => 4, 'anggota' => 4, 'keuangan' => 4];

    foreach ($team as $position => $user) {
        $menus = PanitiaWorkspace::menus($position);
        expect($menus)->toHaveCount($expectedTabs[$position]);

        foreach ($menus as $tab) {
            foreach ($tab['sections'] as $section) {
                $this->actingAs($user)
                    ->get("/panitia/kegiatan/{$activity->id}?menu={$tab['key']}&bagian={$section['key']}")
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('Panitia/ActivityDetail')
                        ->where('position', $position)
                        ->where('menu', $tab['key'])
                        ->where('sectionKey', $section['key'])
                        ->has('section'));
            }
        }
    }
});

it('maps older links to the matching tab and never opens a tab of another position', function () {
    expect(PanitiaWorkspace::resolve('ketua', 'laporan-akhir'))->toBe(['pengesahan', 'laporan-akhir'])
        ->and(PanitiaWorkspace::resolve('anggota', 'pendaftar'))->toBe(['peserta', 'peserta'])
        ->and(PanitiaWorkspace::resolve('keuangan', 'keuangan'))->toBe(['rab', 'rab'])
        ->and(PanitiaWorkspace::resolve('anggota', 'pencairan'))->toBe(['info', 'info'])
        ->and(PanitiaWorkspace::resolve('pj', 'monitoring', 'tidak-ada'))->toBe(['monitoring', 'ringkasan']);

    [$activity] = workspaceTeam();
    [, $otherTeam] = workspaceTeam();
    $this->actingAs($otherTeam['ketua'])->get("/panitia/kegiatan/{$activity->id}")->assertForbidden();
});

it('lets anggota create the first class and session, then upload material for it', function () {
    Storage::fake('private');
    [$activity, $team] = workspaceTeam();
    $facilitator = workspaceFacilitator();

    $this->actingAs($team['anggota'])->post("/panitia/kegiatan/{$activity->id}/kelas", ['name' => 'Kelas A'])->assertSessionHasNoErrors();
    $class = ActivityClass::where('activity_id', $activity->id)->firstOrFail();

    $payload = [
        'title' => 'Sesi pertama',
        'activity_class_id' => $class->id,
        'facilitator_id' => $facilitator->id,
        'date' => $activity->starts_at->toDateString(),
        'starts_at' => '08:00',
        'ends_at' => '10:00',
        'total_jp' => 2,
    ];
    foreach (['pj', 'ketua', 'keuangan'] as $position) {
        $this->actingAs($team[$position])->post("/panitia/kegiatan/{$activity->id}/jadwal-sesi", $payload)->assertForbidden();
    }
    $this->actingAs($team['anggota'])->post("/panitia/kegiatan/{$activity->id}/jadwal-sesi", $payload)->assertSessionHasNoErrors();
    $session = ClassSession::where('activity_id', $activity->id)->firstOrFail();

    $upload = fn () => ['title' => 'Modul 1', 'file' => UploadedFile::fake()->create('modul.pdf', 20, 'application/pdf')];
    foreach (['pj', 'ketua', 'keuangan'] as $position) {
        $this->actingAs($team[$position])->post("/panitia/sesi/{$session->id}/materi", $upload())->assertForbidden();
    }
    $this->actingAs($team['anggota'])->get("/panitia/sesi/{$session->id}/materi")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Materials')->where('workspace', 'panitia'));
    $this->actingAs($team['anggota'])->post("/panitia/sesi/{$session->id}/materi", $upload())->assertSessionHasNoErrors();

    $material = DB::table('learning_materials')->where('class_session_id', $session->id)->first();
    expect($material->uploaded_by)->toBe($team['anggota']->id)
        ->and(DB::table('audit_logs')->where('event', 'learning_material.uploaded')->exists())->toBeTrue();

    // Fasilitator sesi tetap dapat mengelola materi; Anggota kegiatan lain tidak.
    [, $otherTeam] = workspaceTeam();
    $this->actingAs($otherTeam['anggota'])->delete("/panitia/sesi/{$session->id}/materi/{$material->id}")->assertForbidden();
    $this->actingAs($facilitator)->delete("/fasilitator/sesi/{$session->id}/materi/{$material->id}")->assertRedirect();
    expect(DB::table('learning_materials')->where('id', $material->id)->exists())->toBeFalse();
});

it('summarises quota, daily attendance and SPJ progress for PJ', function () {
    [$activity, $team] = workspaceTeam(['quota' => 10, 'budget_validated_at' => now()]);
    $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => 'Kelas A']);
    $session = fn (string $title, $start) => ClassSession::create([
        'activity_id' => $activity->id, 'activity_class_id' => $class->id, 'title' => $title,
        'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'total_jp' => 1, 'qr_secret_encrypted' => 'rahasia',
    ]);
    $past = $session('Sesi lalu', now()->subDay());
    $session('Sesi mendatang', now()->addDay());

    foreach (['active_participant' => 'validated', 'confirmed' => 'pending', 'valid' => null, 'draft' => null] as $status => $attendance) {
        $user = User::factory()->create();
        $application = Application::factory()->create(['activity_id' => $activity->id, 'user_id' => $user->id, 'status' => $status]);
        if ($attendance === null) {
            continue;
        }
        DB::table('class_session_participants')->insert(['class_session_id' => $past->id, 'user_id' => $user->id, 'application_id' => $application->id, 'status' => $status]);
        DB::table('attendance_records')->insert(['class_session_id' => $past->id, 'user_id' => $user->id, 'checked_in_at' => now()->subDay(), 'status' => 'present', 'validation_status' => $attendance, 'source' => 'qr']);
    }

    $this->actingAs($team['pj'])->get("/panitia/kegiatan/{$activity->id}?menu=monitoring")
        ->assertInertia(fn (Assert $page) => $page
            ->where('section.participants', ['quota' => 10, 'applicants' => 3, 'verified' => 1, 'accepted' => 2, 'waitlisted' => 0])
            ->has('section.attendance', 1)
            ->where('section.attendance.0.enrolled', 2)
            ->where('section.attendance.0.validated', 1)
            ->where('section.attendance.0.pending', 1)
            ->where('section.attendance.0.percentage', 50)
            ->where('section.spj.steps.0.done', true)
            ->where('section.spj.steps.1.done', false));

    $this->actingAs($team['anggota'])->get("/panitia/kegiatan/{$activity->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'info')
            ->where('section.tasks.1.count', 2)
            ->where('section.tasks.2.count', 1));
});
