<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function adminAccessUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('shows all activities with detail page to every admin BGTK user', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = adminAccessUser('admin.bgtk@sipk.test');
    $otherAdmin = User::factory()->create(['is_active' => true]);
    $otherAdmin->roles()->create(['role' => 'admin_bgtk']);

    $activity = Activity::factory()->create([
        'title' => 'Kegiatan Buatan Admin Lain',
        'created_by' => $otherAdmin->id,
    ]);

    // Daftar kegiatan menampilkan kegiatan pembuat lain beserta nama pembuat.
    $this->actingAs($admin)->get('/admin-bgtk/activities?q=Admin Lain')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/Activities')
            ->where('pagination.total', 1)
            ->where('activities.0.id', $activity->id)
            ->where('activities.0.creator.name', $otherAdmin->name));

    // Detail dapat dibuka Admin BGTK lain beserta data sasaran, panitia, dan riwayat.
    $this->actingAs($admin)->get("/admin-bgtk/activities/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/ActivityDetail')
            ->where('activity.id', $activity->id)
            ->where('can.update', true)
            ->where('can.delete', true)
            ->where('can.submit', true)
            ->has('activity.targets')
            ->has('activity.committee')
            ->has('history'));
});

it('lets another admin BGTK update, submit, and delete a shared draft', function () {
    $creator = User::factory()->create(['is_active' => true]);
    $creator->roles()->create(['role' => 'admin_bgtk']);
    $otherAdmin = User::factory()->create(['is_active' => true]);
    $otherAdmin->roles()->create(['role' => 'admin_bgtk']);

    $activity = Activity::factory()->create([
        'title' => 'Draf Bersama',
        'created_by' => $creator->id,
        'status' => 'draft',
        'approval_status' => 'draft',
    ]);

    $panitia = collect(['pj', 'ketua', 'anggota', 'keuangan'])->map(function () {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->create(['role' => 'panitia']);

        return $user;
    });
    $committee = $panitia->map(fn (User $user, int $index) => [
        'user_id' => $user->id,
        'position' => ['pj', 'ketua', 'anggota', 'keuangan'][$index],
    ])->all();

    $this->actingAs($otherAdmin)->get("/admin-bgtk/activities/{$activity->id}/edit")->assertOk();

    $this->actingAs($otherAdmin)->patch("/admin-bgtk/activities/{$activity->id}", [
        'fiscal_year' => now()->year,
        'mak_code' => '013.01.01.1234',
        'sinde_reference' => 'SINDE-TEST-002',
        'registration_mode' => 'public',
        'title' => 'Draf Bersama Diperbarui',
        'type' => 'Pelatihan',
        'mode' => 'Luring',
        'description' => 'Dikelola admin BGTK lain.',
        'location' => 'Kota Bandung',
        'registration_opens_at' => now()->subDays(3)->toDateString(),
        'registration_closes_at' => now()->addDays(3)->toDateString(),
        'starts_at' => now()->addDays(10)->toDateString(),
        'ends_at' => now()->addDays(12)->toDateString(),
        'rtl_due_date' => now()->addDays(20)->toDateString(),
        'quota' => 30,
        'minimum_attendance' => 80,
        'passing_score' => 70,
        'targets' => [['level' => 'SD', 'region' => 'Kota Bandung', 'gtk_type' => 'Guru Kelas']],
        'requirements' => [['name' => 'Surat Tugas', 'required' => true, 'notes' => '']],
        'committee' => $committee,
    ])->assertRedirect('/admin-bgtk/activities')->assertSessionHasNoErrors();

    expect($activity->fresh()->title)->toBe('Draf Bersama Diperbarui');

    // Admin lain dapat menghapus draf yang dibuat pembuat berbeda.
    $this->actingAs($otherAdmin)->delete("/admin-bgtk/activities/{$activity->id}")
        ->assertRedirect('/admin-bgtk/activities');
    expect(DB::table('activities')->where('id', $activity->id)->exists())->toBeFalse();

    // Admin lain juga dapat mengajukan draf lengkap ke Kasubbag.
    $complete = Activity::factory()->create([
        'title' => 'Draf Siap Ajukan',
        'created_by' => $creator->id,
        'status' => 'draft',
        'approval_status' => 'draft',
        'fiscal_year' => now()->year,
        'mak_code' => '013.01.01.1234',
    ]);
    foreach ($committee as $member) {
        DB::table('activity_committees')->insert([
            'activity_id' => $complete->id,
            'user_id' => $member['user_id'],
            'position' => $member['position'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    $complete->update([
        'requirements' => [['name' => 'Surat Tugas', 'required' => true, 'notes' => '']],
        'required_documents' => ['Surat Tugas'],
        'budget_validated_at' => now(),
    ]);

    seedActivityPlanningDocuments($complete->id);
    $this->actingAs($otherAdmin)->post("/admin-bgtk/activities/{$complete->id}/submit")->assertRedirect();
    expect($complete->fresh()->approval_status)->toBe('pending_approval');
});

it('keeps non-draft activities read-only on the detail page and blocks other roles', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = adminAccessUser('admin.bgtk@sipk.test');
    $peserta = adminAccessUser('peserta@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $this->actingAs($admin)->get("/admin-bgtk/activities/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/ActivityDetail')
            ->where('activity.id', $activity->id)
            ->where('can.update', false)
            ->where('can.delete', false)
            ->where('can.submit', false));

    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activity->id}", ['title' => 'Tidak Boleh'])->assertForbidden();
    $this->actingAs($admin)->delete("/admin-bgtk/activities/{$activity->id}")->assertForbidden();
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")->assertForbidden();

    $this->actingAs($peserta)->get("/admin-bgtk/activities/{$activity->id}")->assertForbidden();
});

it('returns the activity attendance recap as modal data for admin monitoring', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->create(['role' => 'admin_bgtk']);
    $activity = Activity::factory()->create();

    $this->actingAs($admin)->get("/kegiatan/{$activity->id}/presensi/rekap?embedded=1")
        ->assertOk()
        ->assertJsonPath('activity.id', $activity->id)
        ->assertJsonStructure(['activity', 'classes', 'formulaNote']);
});
