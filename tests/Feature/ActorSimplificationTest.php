<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\SystemSettingService;
use App\Support\PanitiaPosition;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function actorUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('renders the unified panitia dashboard and blocks other positions', function () {
    $this->seed(DatabaseSeeder::class);

    $dashboard = fn (Assert $page) => $page->component('Panitia/Dashboard')
        ->has('stats.active_activities')
        ->has('stats.completed_activities')
        ->has('stats.role_counts')
        ->has('actions');

    $pj = actorUser('panitia.pj@sipk.test');
    $this->actingAs($pj)->get('/panitia')
        ->assertOk()
        ->assertInertia($dashboard);
    $this->actingAs($pj)->get('/panitia/pj')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Pj')
            ->where('position', 'pj')
            ->where('positionLabel', 'Penanggung Jawab')
            ->has('stats')
            ->has('actions')
            ->has('activities'));
    $this->actingAs($pj)->get('/panitia/keuangan')->assertForbidden();
    $this->actingAs($pj)->get('/panitia/ketua')->assertForbidden();

    $ketua = actorUser('panitia.ketua@sipk.test');
    $this->actingAs($ketua)->get('/panitia')
        ->assertOk()
        ->assertInertia($dashboard);
    $this->actingAs($ketua)->get('/panitia/ketua')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Ketua')->where('position', 'ketua'));
    $this->actingAs($ketua)->get('/panitia/anggota')->assertForbidden();

    $anggota = actorUser('panitia.anggota@sipk.test');
    $this->actingAs($anggota)->get('/panitia')
        ->assertOk()
        ->assertInertia($dashboard);
    $this->actingAs($anggota)->get('/panitia/anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Anggota')->where('position', 'anggota'));

    $keuangan = actorUser('panitia.keuangan@sipk.test');
    $this->actingAs($keuangan)->get('/panitia')
        ->assertOk()
        ->assertInertia($dashboard);
    $this->actingAs($keuangan)->get('/panitia/keuangan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Keuangan')
            ->where('position', 'keuangan')
            ->has('queue')
            ->has('activities')
            ->has('menuGroups', 4)
            ->where('menuGroups.0.title', 'Anggaran & Tarif')
            ->where('menuGroups.3.title', 'Laporan & Arsip'));
    $this->actingAs($keuangan)->get('/keuangan')->assertRedirect('/panitia/keuangan');
});

it('shows transport claim routes only from activities assigned to finance panitia', function () {
    $this->seed(DatabaseSeeder::class);

    $keuangan = actorUser('panitia.keuangan@sipk.test');
    $assignedActivityId = DB::table('activity_committees')
        ->where('user_id', $keuangan->id)
        ->where('position', 'keuangan')
        ->value('activity_id');
    $otherActivity = Activity::factory()->create(['status' => 'open']);
    $claimant = User::factory()->create(['is_active' => true]);
    $claim = fn (int $activityId, string $from) => DB::table('financial_claims')->insertGetId([
        'activity_id' => $activityId,
        'user_id' => $claimant->id,
        'amount' => 125000,
        'routes' => json_encode([['from' => $from, 'to' => 'Bandung', 'amount' => 125000]]),
        'status' => 'verified',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $visibleClaim = $claim((int) $assignedActivityId, 'Jakarta');
    $hiddenClaim = $claim((int) $otherActivity->id, 'Bogor');

    $this->actingAs($keuangan)->get('/panitia/keuangan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Keuangan')
            ->where('transportClaims', fn ($rows) => collect($rows)->contains(fn ($row) => (int) $row['claim_id'] === $visibleClaim && $row['from'] === 'Jakarta')
                && ! collect($rows)->contains(fn ($row) => (int) $row['claim_id'] === $hiddenClaim)));
});

it('shows the empty state for panitia without any committee assignment', function () {
    $this->seed(DatabaseSeeder::class);

    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'panitia']);

    $this->actingAs($user)->get('/panitia')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Empty'));
    $this->actingAs($user)->get('/panitia/pj')->assertForbidden();
});

it('exposes position tabs for a panitia holding multiple positions across activities', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = actorUser('panitia.ketua@sipk.test');
    $extraActivity = Activity::factory()->create(['status' => 'open']);
    DB::table('activity_committees')->insert([
        'activity_id' => $extraActivity->id,
        'user_id' => $ketua->id,
        'position' => 'keuangan',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(PanitiaPosition::positions($ketua))->toBe(['keuangan', 'ketua']);
    expect(PanitiaPosition::path(PanitiaPosition::current($ketua)))->toBe('/panitia/keuangan');

    $this->actingAs($ketua)->get('/panitia')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Dashboard'));
    $this->actingAs($ketua)->get('/panitia/keuangan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Keuangan')
            ->where('positions', fn ($positions) => collect($positions)->pluck('key')->all() === ['keuangan', 'ketua']));
    $this->actingAs($ketua)->get('/panitia/ketua')->assertOk();
});

it('renders each panitia menu item on its own page and guards other positions', function () {
    $this->seed(DatabaseSeeder::class);

    $cases = [
        'panitia.pj@sipk.test' => [
            'position' => 'pj',
            'sections' => [
                'kegiatan' => 'Panitia/Pj/Kegiatan',
                'monitoring' => 'Panitia/Pj/Monitoring',
                'persetujuan' => 'Panitia/Pj/Persetujuan',
            ],
            'foreign' => '/panitia/ketua/kegiatan',
        ],
        'panitia.ketua@sipk.test' => [
            'position' => 'ketua',
            'sections' => [
                'kegiatan' => 'Panitia/Ketua/Kegiatan',
                'peserta' => 'Participants/Index',
                'tim-panitia' => 'Panitia/Ketua/TimPanitia',
            ],
            'foreign' => '/panitia/pj/kegiatan',
        ],
        'panitia.anggota@sipk.test' => [
            'position' => 'anggota',
            'sections' => [
                'kegiatan' => 'Panitia/Anggota/Kegiatan',
                'peserta' => 'Participants/Index',
                'tugas-saya' => 'Panitia/Tasks',
            ],
            'foreign' => '/panitia/keuangan/transaksi',
        ],
        'panitia.keuangan@sipk.test' => [
            'position' => 'keuangan',
            'sections' => [
                'kegiatan' => 'Panitia/Keuangan/Kegiatan',
                'transaksi' => 'Finance/Index',
                'spj' => 'Panitia/Operations',
                'laporan-keuangan' => 'Panitia/Keuangan/LaporanKeuangan',
            ],
            'foreign' => '/panitia/anggota/tugas-saya',
        ],
    ];

    foreach ($cases as $email => $case) {
        $user = actorUser($email);

        foreach ($case['sections'] as $section => $component) {
            $this->actingAs($user)->get("/panitia/{$case['position']}/{$section}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('panitiaContext.position', $case['position'])
                    ->where('panitiaContext.section', $section)
                    ->where('panitiaContext.activities', fn ($activities) => count($activities) > 0)
                    ->has('panitiaContext.selectedActivityId'));
        }

        $this->actingAs($user)->get($case['foreign'])->assertForbidden();
        $this->actingAs($user)->get("/panitia/{$case['position']}/tidak-ada")->assertNotFound();
    }
});

it('renders feature content directly for panitia content sections and respects activity assignment', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $other = Activity::factory()->create(['status' => 'open']);
    $pj = actorUser('panitia.pj@sipk.test');
    $ketua = actorUser('panitia.ketua@sipk.test');
    $anggota = actorUser('panitia.anggota@sipk.test');
    $keuangan = actorUser('panitia.keuangan@sipk.test');

    $this->actingAs($ketua)->get("/panitia/ketua/peserta?kegiatan={$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Participants/Index')
            ->where('activity.id', $activity->id)
            ->where('panitiaContext.selectedActivityId', $activity->id)
            ->where('canManageParticipants', true));

    $this->actingAs($ketua)->get("/panitia/ketua/administrasi?kegiatan={$activity->id}")->assertNotFound();
    $this->actingAs($ketua)->get("/panitia/ketua/keuangan?kegiatan={$activity->id}")->assertNotFound();
    $this->actingAs($ketua)->get('/panitia/ketua')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Ketua')
            ->missing('stats.total_ceiling')
            ->missing('stats.total_committed')
            ->missing('stats.total_realized'));

    $this->actingAs($anggota)->get("/panitia/anggota/peserta?kegiatan={$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Participants/Index')
            ->where('isReadOnly', false)
            ->where('canManageParticipants', false));

    $this->actingAs($anggota)->get("/panitia/anggota/tugas-saya?kegiatan={$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Tasks')
            ->where('activity.id', $activity->id));

    $this->actingAs($anggota)->get("/panitia/kegiatan/{$activity->id}?menu=pembelajaran")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/ActivityDetail')
            ->where('menus.0.label', 'Verifikasi Pendaftaran')
            ->where('menus.1.label', 'Pembagian Kelas / Kelompok')
            ->where('menus.2.label', 'Presensi & Daftar Hadir')
            ->where('menus.3.label', 'Dokumentasi & Materi')
            ->where('menus.4.label', 'Tugas & Nilai')
            ->where('menus.5.label', 'Generate & Distribusi Sertifikat'));

    $this->actingAs($keuangan)->get("/panitia/keuangan/transaksi?kegiatan={$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Index')
            ->where('isReadOnly', false));

    $this->actingAs($keuangan)->get("/panitia/keuangan/spj?kegiatan={$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Operations')
            ->where('activity.id', $activity->id)
            ->where('canManageSpj', true));

    // Kegiatan yang bukan penugasan posisi ditolak, termasuk nilai tidak valid.
    $this->actingAs($pj)->get("/panitia/pj/kegiatan?kegiatan={$other->id}")->assertForbidden();
    $this->actingAs($ketua)->get("/panitia/ketua/peserta?kegiatan={$other->id}")->assertForbidden();
    $this->actingAs($ketua)->get('/panitia/ketua/peserta?kegiatan=bukan-angka')->assertForbidden();

    // Posisi kedua lintas kegiatan hanya menampilkan kegiatan yang ditugaskan untuk posisi itu.
    DB::table('activity_committees')->insert([
        'activity_id' => $other->id,
        'user_id' => $ketua->id,
        'position' => 'keuangan',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($ketua)->get('/panitia/keuangan/transaksi')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Index')
            ->where('activity.id', $other->id)
            ->where('panitiaContext.position', 'keuangan')
            ->where('panitiaContext.selectedActivityId', $other->id)
            ->has('panitiaContext.activities', 1)
            ->where('panitiaContext.activities.0.id', $other->id)
            ->where('isReadOnly', false));

    $this->actingAs($ketua)->get("/panitia/keuangan/transaksi?kegiatan={$activity->id}")->assertForbidden();
});

it('removes obsolete roles and delegation infrastructure', function () {
    $this->seed(DatabaseSeeder::class);

    $expected = [
        'super_admin',
        'admin_bgtk',
        'pimpinan',
        'panitia',
        'fasilitator',
        'peserta',
        'arsiparis',
    ];

    expect(RoleSeeder::ROLES)->toBe($expected)
        ->and(config('sipk.roles'))->toBe($expected)
        ->and(json_decode((string) SystemSettingService::get('roles'), true))->toEqualCanonicalizing($expected);

    $obsolete = ['plh_pimpinan', 'keuangan', 'staf_keuangan', 'ppk', 'ppspm', 'bendahara', 'operator_persuratan'];

    expect(DB::table('user_roles')->whereIn('role', $obsolete)->count())->toBe(0)
        ->and(Schema::hasTable('acting_delegations'))->toBeFalse()
        ->and(Schema::hasColumn('nominative_lists', 'ppk_approved_at'))->toBeFalse()
        ->and(Schema::hasColumn('nominative_lists', 'ppspm_approved_at'))->toBeFalse()
        ->and(Schema::hasColumn('nominative_lists', 'spp_number'))->toBeFalse()
        ->and(Schema::hasColumn('nominative_lists', 'spm_number'))->toBeFalse()
        ->and(Schema::hasColumn('financial_claims', 'ppk_approved_at'))->toBeFalse();

    // Tidak ada akun dengan email peran lama.
    foreach (['plh.pimpinan', 'ppk', 'ppspm', 'bendahara', 'staf.keuangan', 'operator.persuratan'] as $prefix) {
        expect(User::where('email', $prefix.'@sipk.test')->exists())->toBeFalse();
    }
});

it('rejects obsolete roles on account management and removed delegation routes', function () {
    $this->seed(DatabaseSeeder::class);

    $superAdmin = actorUser('super.admin@sipk.test');

    foreach (['keuangan', 'ppk', 'ppspm', 'bendahara', 'staf_keuangan', 'plh_pimpinan', 'operator_persuratan'] as $role) {
        $this->actingAs($superAdmin)
            ->post('/super-admin/accounts', ['name' => 'Uji', 'email' => $role.'@bgtk.test', 'roles' => [$role]])
            ->assertSessionHasErrors('roles.0');
    }

    $this->actingAs($superAdmin)->get('/super-admin/delegations')->assertNotFound();
    $this->actingAs($superAdmin)->post('/super-admin/delegations', [])->assertNotFound();
});

it('gives panitia posisi keuangan full claim flow and admin bgtk read-only', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $keuangan = actorUser('panitia.keuangan@sipk.test');
    $admin = actorUser('admin.bgtk@sipk.test');

    $claimId = DB::table('financial_claims')->insertGetId([
        'activity_id' => $activity->id,
        'user_id' => actorUser('peserta@sipk.test')->id,
        'amount' => 100000,
        'gross_amount' => 100000,
        'tax_amount' => 2000,
        'net_amount' => 98000,
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Admin BGTK hanya baca.
    $this->actingAs($admin)
        ->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claimId}", ['status' => 'verified'])
        ->assertForbidden();

    // Panitia non-keuangan ditolak.
    $this->actingAs(actorUser('panitia.ketua@sipk.test'))
        ->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claimId}", ['status' => 'verified'])
        ->assertForbidden();

    // Panitia posisi keuangan: draft -> verified -> paid.
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claimId}", ['status' => 'verified'])
        ->assertRedirect();
    DB::table('financial_claims')->where('id', $claimId)->update(['payment_reference' => 'TRX-ACTOR-001']);
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/klaim/{$claimId}", ['status' => 'paid'])
        ->assertRedirect();
    expect(DB::table('financial_claims')->where('id', $claimId)->value('status'))->toBe('paid');

    // Panitia posisi keuangan dapat membuka halaman finance activity.
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan")->assertOk();
    $this->actingAs($keuangan)->get('/nominatif')->assertOk();
});
