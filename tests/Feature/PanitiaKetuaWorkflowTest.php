<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows only the six requested menus for PJ in an activity', function () {
    $this->seed(DatabaseSeeder::class);
    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    $this->actingAs($pj)->get("/panitia/kegiatan/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('menus', 6)
            ->where('menus.0.label', 'Daftar Semua Kegiatan')
            ->where('menus.1.label', 'Monitoring Kinerja Panitia')
            ->where('menus.2.label', 'Validasi Rencana Kegiatan')
            ->where('menus.3.label', 'Paraf / Validasi Kelulusan & Laporan')
            ->where('menus.4.label', 'Rekap Evaluasi Penyelenggaraan')
            ->where('menus.5.label', 'Arsip Kegiatan'));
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
            ->has('menus', 7)
            ->where('menus.0.key', 'pengaturan')
            ->where('menus.1.key', 'tim')
            ->where('menus.2.key', 'peserta')
            ->where('menus.3.key', 'pembelajaran')
            ->where('menus.4.key', 'kelulusan')
            ->where('menus.5.key', 'laporan-akhir')
            ->where('menus.6.key', 'presensi'));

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
            ->where('section.canManage', true));

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}?menu=peserta")
        ->assertInertia(fn (Assert $page) => $page->where('section.canManageParticipants', true));
});
