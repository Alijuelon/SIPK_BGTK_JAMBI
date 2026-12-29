<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function dinamisPanitia(string $position = 'ketua', string $name = 'Panitia Uji'): User
{
    $user = User::factory()->create(['is_active' => true, 'name' => $name]);
    $user->roles()->create(['role' => 'panitia']);

    return $user;
}

function dinamisAssign(Activity $activity, User $user, string $position, array $st = []): void
{
    DB::table('activity_committees')->insert(array_merge([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'position' => $position,
        'nomor_st' => null,
        'tgl_st' => null,
        'file_st_url' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $st));
}

it('shows cross-role dashboard, active activity cards, and read-only history', function () {
    $ketua = dinamisPanitia('ketua', 'Budi Santoso');
    $active = Activity::factory()->create(['status' => 'ongoing', 'title' => 'Kegiatan Aktif Uji']);
    $archived = Activity::factory()->create([
        'status' => 'completed',
        'title' => 'Kegiatan Arsip Uji',
        'starts_at' => '2025-02-10',
        'ends_at' => '2025-02-12',
    ]);

    dinamisAssign($active, $ketua, 'ketua', [
        'nomor_st' => '0421/B7.10/KP.07.01/2026',
        'tgl_st' => '2026-05-01',
        'file_st_url' => 'https://example.test/st.pdf',
    ]);
    dinamisAssign($archived, $ketua, 'anggota', [
        'nomor_st' => '0112/B7.10/KP.07.01/2025',
        'tgl_st' => '2025-02-01',
        'file_st_url' => 'https://example.test/st-lama.pdf',
    ]);

    $this->actingAs($ketua)->get('/panitia')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Dashboard')
            ->where('stats.active_activities', 1)
            ->where('stats.completed_activities', 1)
            ->where('stats.role_counts', fn ($roles) => collect($roles)->pluck('count', 'key')->all() === [
                'pj' => 0,
                'ketua' => 1,
                'anggota' => 1,
                'keuangan' => 0,
            ]));

    $this->actingAs($ketua)->get('/panitia/kegiatan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Kegiatan')
            ->has('activities', 1)
            ->where('activities.0.id', $active->id)
            ->where('activities.0.position', 'ketua')
            ->where('activities.0.nomor_st', '0421/B7.10/KP.07.01/2026')
            ->where('activities.0.file_st_url', 'https://example.test/st.pdf')
            ->where('counts', ['all' => 1, 'pj' => 0, 'ketua' => 1, 'anggota' => 0, 'keuangan' => 0]));

    $this->actingAs($ketua)->get('/panitia/kegiatan?peran=anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Kegiatan')
            ->has('activities', 0)
            ->where('counts.all', 1)
            ->where('counts.ketua', 1));

    $this->actingAs($ketua)->get('/panitia/riwayat')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 1)
            ->where('activities.0.id', $archived->id)
            ->where('activities.0.position', 'anggota')
            ->where('counts', ['all' => 1, 'pj' => 0, 'ketua' => 0, 'anggota' => 1, 'keuangan' => 0])
            ->where('years', [2025]));

    $this->actingAs($ketua)->get('/panitia/riwayat?peran=ketua')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 0)
            ->where('counts.all', 1)
            ->where('counts.anggota', 1));

    $this->actingAs($ketua)->get('/panitia/riwayat?tahun=2024')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 0)
            ->where('counts.all', 0));

    $this->actingAs($ketua)->get('/panitia/riwayat?dari=2025-01-01&sampai=2025-12-31')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 1)
            ->where('filters.dari', '2025-01-01')
            ->where('filters.sampai', '2025-12-31'));

    $this->actingAs($ketua)->get('/panitia/riwayat?dari=2026-01-01')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 0)
            ->where('filters.dari', '2026-01-01'));
});

it('prints completed panitia history as pdf and blocks other activities', function () {
    $ketua = dinamisPanitia('ketua', 'Budi Santoso');
    $other = dinamisPanitia('ketua', 'Orang Lain');
    $archived = Activity::factory()->create(['status' => 'completed', 'title' => 'Kegiatan Arsip PDF']);
    $active = Activity::factory()->create(['status' => 'ongoing']);
    dinamisAssign($archived, $ketua, 'ketua');
    dinamisAssign($active, $ketua, 'ketua');

    $response = $this->actingAs($ketua)->get("/panitia/riwayat/{$archived->id}/pdf?peran=ketua");
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect(DB::table('audit_logs')
        ->where('event', 'panitia.riwayat_pdf_exported')
        ->where('user_id', $ketua->id)
        ->exists())->toBeTrue();

    $this->actingAs($ketua)->get("/panitia/riwayat/{$active->id}/pdf")->assertNotFound();
    $this->actingAs($other)->get("/panitia/riwayat/{$archived->id}/pdf")->assertNotFound();

    $peserta = User::factory()->create(['is_active' => true]);
    $peserta->roles()->create(['role' => 'peserta']);
    $this->actingAs($peserta)->get("/panitia/riwayat/{$archived->id}/pdf")->assertForbidden();
});

it('scopes riwayat fields to the position held in each activity', function () {
    $user = dinamisPanitia('keuangan', 'Rina Keuangan');
    $asKeuangan = Activity::factory()->create(['status' => 'completed', 'starts_at' => '2025-03-01', 'ends_at' => '2025-03-03']);
    $asAnggota = Activity::factory()->create(['status' => 'archived', 'starts_at' => '2025-04-01', 'ends_at' => '2025-04-03']);
    dinamisAssign($asKeuangan, $user, 'keuangan');
    dinamisAssign($asAnggota, $user, 'anggota');

    $pendaftar = User::factory()->create(['is_active' => true]);
    foreach ([$asKeuangan, $asAnggota] as $activity) {
        DB::table('applications')->insert([
            'activity_id' => $activity->id,
            'user_id' => $pendaftar->id,
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('financial_claims')->insert([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'amount' => 50000,
            'status' => 'verified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($user)->get('/panitia/riwayat')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Riwayat')
            ->has('activities', 2)
            ->where('activities.0.id', $asAnggota->id)
            ->where('activities.0.position', 'anggota')
            ->where('activities.0.applicants_count', 1)
            ->where('activities.0.draft_claims', 0)
            ->where('activities.0.verified_claims', 0)
            ->where('activities.0.nominative_status', null)
            ->where('activities.1.id', $asKeuangan->id)
            ->where('activities.1.position', 'keuangan')
            ->where('activities.1.applicants_count', 0)
            ->where('activities.1.selected_count', 0)
            ->where('activities.1.verified_claims', 1));

    $this->actingAs($user)->get("/panitia/riwayat/{$asKeuangan->id}/pdf?peran=keuangan")->assertOk();
});

it('stores surat tugas metadata on committee assignments', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->create(['role' => 'admin_bgtk']);
    $pj = dinamisPanitia('pj', 'PJ Uji');
    $activity = Activity::factory()->create(['created_by' => $admin->id, 'status' => 'draft']);

    app(ActivityService::class)->update($activity, [
        'title' => $activity->title,
        'type' => $activity->type,
        'mode' => $activity->mode,
        'description' => $activity->description,
        'location' => $activity->location,
        'starts_at' => $activity->starts_at->toDateString(),
        'ends_at' => $activity->ends_at->toDateString(),
        'registration_opens_at' => $activity->registration_opens_at->toDateString(),
        'registration_closes_at' => $activity->registration_closes_at->toDateString(),
        'quota' => 30,
        'minimum_attendance' => 80,
        'passing_score' => 70,
        'targets' => [[
            'level' => $activity->level,
            'region' => $activity->region,
            'gtk_type' => $activity->gtk_type,
        ]],
        'requirements' => [['name' => 'Surat Tugas', 'required' => true, 'notes' => '']],
        'committee' => [[
            'user_id' => $pj->id,
            'position' => 'pj',
            'nomor_st' => '0999/B7.10/KP.07.01/2026',
            'tgl_st' => '2026-06-01',
            'file_st_url' => 'https://example.test/st-0999.pdf',
        ]],
    ], $admin);

    $row = DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $pj->id)->first();
    expect($row->nomor_st)->toBe('0999/B7.10/KP.07.01/2026')
        ->and($row->tgl_st)->toBe('2026-06-01')
        ->and($row->file_st_url)->toBe('https://example.test/st-0999.pdf');

    $detail = app(ActivityService::class)->detailPayload($activity->fresh(), $admin);
    expect($detail['activity']['committee'][0]['nomor_st'])->toBe('0999/B7.10/KP.07.01/2026')
        ->and($detail['activity']['committee'][0]['file_st_url'])->toBe('https://example.test/st-0999.pdf');
});
