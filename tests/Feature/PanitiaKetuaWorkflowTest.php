<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows the three requested tabs for PJ in an activity', function () {
    $this->seed(DatabaseSeeder::class);
    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    $this->actingAs($pj)->get("/panitia/kegiatan/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('menus', 3)
            ->where('menus.0.label', 'Ringkasan & Persetujuan Awal')
            ->where('menus.1.label', 'Monitoring Pelaksanaan')
            ->where('menus.2.label', 'Pengesahan Akhir'));
});

it('shows the Ketua workflows in one activity navigation', function () {
    $this->seed(DatabaseSeeder::class);
    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    DB::table('activity_committees')->updateOrInsert(
        ['activity_id' => $activity->id, 'user_id' => $ketua->id],
        ['position' => 'ketua', 'created_at' => now(), 'updated_at' => now()],
    );

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}?menu=pengaturan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('menu', 'pengaturan')
            ->where('sectionKey', 'rencana')
            ->has('menus', 4)
            ->where('menus.0.key', 'pengaturan')
            ->where('menus.1.key', 'peserta')
            ->where('menus.2.key', 'monitoring-kelas')
            ->where('menus.3.key', 'pengesahan'));

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}?menu=tim")
        ->assertInertia(fn (Assert $page) => $page
            ->has('section.committees')
            ->has('section.sessions')
            ->where('section.proposedFacilitators', []));

    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/rab", [
        'description' => 'Bahan kelas', 'volume' => 2, 'unit_price' => 10000,
    ])->assertRedirect();
    expect(DB::table('activity_rab_items')->where('activity_id', $activity->id)->count())->toBe(1);

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}?menu=pengaturan")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/ActivityDetail')
            ->where('section.activity.quota', $activity->quota)
            ->where('section.rabTotal', 20000)
            ->where('section.canManageRab', true));

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}?menu=peserta")
        ->assertInertia(fn (Assert $page) => $page->where('section.canManageParticipants', true));
});
