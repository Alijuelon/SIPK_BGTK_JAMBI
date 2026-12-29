<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function activityAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'admin_bgtk']);

    return $user;
}

function activityPanitia(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'panitia']);

    return $user;
}

/**
 * @return array<int, array{user_id: string, position: string}>
 */
function activityFullCommittee(): array
{
    return [
        ['user_id' => activityPanitia()->id, 'position' => 'pj'],
        ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
        ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
        ['user_id' => activityPanitia()->id, 'position' => 'keuangan'],
    ];
}

function activityFinanceTariffs(): void
{
    foreach ([['uang_harian', 100000], ['transport', 100000], ['akomodasi', 100000]] as [$type, $amount]) {
        DB::table('tariff_rates')->insert([
            'component_type' => $type,
            'region_scope' => 'Nasional',
            'unit' => 'OH',
            'amount' => $amount,
            'effective_from' => now()->subYear()->toDateString(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function activityPayload(array $overrides = []): array
{
    return array_merge([
        'fiscal_year' => now()->year,
        'mak_code' => '013.01.01.1234',
        'sinde_reference' => 'SINDE-TEST-001',
        'registration_mode' => 'public',
        'title' => 'Pelatihan Kurikulum',
        'type' => 'Pelatihan',
        'mode' => 'Luring',
        'description' => 'Pelatihan peningkatan kompetensi guru.',
        'location' => 'Kota Bandung',
        'work_team' => 'Tim Kerja Mutu',
        'registration_opens_at' => now()->subDays(3)->toDateString(),
        'registration_closes_at' => now()->addDays(3)->toDateString(),
        'starts_at' => now()->addDays(10)->toDateString(),
        'ends_at' => now()->addDays(12)->toDateString(),
        'rtl_due_date' => now()->addDays(20)->toDateString(),
        'quota' => 30,
        'minimum_attendance' => 80,
        'passing_score' => 70,
        'targets' => [
            ['level' => 'SD', 'region' => 'Kota Bandung', 'gtk_type' => 'Guru Kelas'],
        ],
        'requirements' => [
            ['name' => 'Surat Tugas', 'required' => true, 'notes' => 'Dari kepala sekolah'],
            ['name' => 'KTP', 'required' => false, 'notes' => ''],
        ],
        'committee' => activityFullCommittee(),
    ], $overrides);
}

it('creates, lists, updates and deletes draft activities with structured data and audit trail', function () {
    $admin = activityAdmin();
    $otherAdmin = activityAdmin();

    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload())
        ->assertRedirect('/admin-bgtk/activities')
        ->assertSessionHasNoErrors();

    $activity = Activity::firstOrFail();
    expect($activity->status)->toBe('draft');
    expect($activity->approval_status)->toBe('draft');
    expect($activity->work_team)->toBe('Tim Kerja Mutu');
    expect($activity->code)->toStartWith('KEG-');
    expect($activity->targets)->toHaveCount(1);
    expect($activity->requirements)->toHaveCount(2);
    expect($activity->required_documents)->toBe(['Surat Tugas']);
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->count())->toBe(4);
    expect(DB::table('audit_logs')->where('event', 'activity.created')->exists())->toBeTrue();

    $this->actingAs($admin)->get('/admin-bgtk/activities')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/Activities')
            ->where('activities.0.id', $activity->id)
            ->where('pagination.total', 1)
            ->has('filters'));

    $this->actingAs($admin)->get('/admin-bgtk/activities?q=kurikulum&status=draft')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1));

    $this->actingAs($admin)->get('/admin-bgtk/activities?q=tidak-ada')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pagination.total', 0));

    $this->actingAs($admin)->get("/admin-bgtk/activities/{$activity->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/ActivityForm')
            ->where('activity.id', $activity->id)
            ->has('activity.committee', 4)
            ->has('options.panitia'));

    // Admin BGTK lain dapat melihat detail dan membuka form ubah draf yang sama.
    $this->actingAs($otherAdmin)->get("/admin-bgtk/activities/{$activity->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('AdminBgtk/ActivityDetail')
            ->where('activity.id', $activity->id)
            ->where('can.update', true)
            ->where('can.delete', true));
    $this->actingAs($otherAdmin)->get("/admin-bgtk/activities/{$activity->id}/edit")->assertOk();

    $newPanitia = activityPanitia();
    $updatedPayload = activityPayload([
        'title' => 'Pelatihan Kurikulum Revisi',
        'quota' => 45,
        'targets' => [
            ['level' => 'SMP', 'region' => 'Kota Cimahi', 'gtk_type' => 'Guru Mapel'],
            ['level' => 'SMA', 'region' => 'Kabupaten Bandung', 'gtk_type' => 'Guru BK'],
        ],
        'requirements' => [
            ['name' => 'Surat Tugas', 'required' => true, 'notes' => 'Terbaru'],
        ],
        'committee' => [
            ['user_id' => $newPanitia->id, 'position' => 'pj'],
            ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
            ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
            ['user_id' => activityPanitia()->id, 'position' => 'keuangan'],
        ],
    ]);

    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activity->id}", $updatedPayload)
        ->assertRedirect('/admin-bgtk/activities')
        ->assertSessionHasNoErrors();

    $activity->refresh();
    expect($activity->title)->toBe('Pelatihan Kurikulum Revisi');
    expect($activity->quota)->toBe(45);
    expect($activity->level)->toBe('SMP');
    expect($activity->region)->toBe('Kota Cimahi');
    expect($activity->gtk_type)->toBe('Guru Mapel');
    expect($activity->targets)->toHaveCount(2);
    expect($activity->required_documents)->toBe(['Surat Tugas']);
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $newPanitia->id)->value('position'))->toBe('pj');

    $updatedLog = DB::table('audit_logs')->where('event', 'activity.updated')->latest('id')->first();
    expect(json_decode($updatedLog->before_values, true)['title'])->toBe('Pelatihan Kurikulum');
    expect(json_decode($updatedLog->after_values, true)['title'])->toBe('Pelatihan Kurikulum Revisi');

    // Hapus draf yang belum punya pendaftar berhasil.
    $this->actingAs($admin)->delete("/admin-bgtk/activities/{$activity->id}")->assertRedirect('/admin-bgtk/activities');
    expect(DB::table('activities')->where('id', $activity->id)->exists())->toBeFalse();
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->count())->toBe(0);
    expect(DB::table('audit_logs')->where('event', 'activity.deleted')->exists())->toBeTrue();

    // Draf dengan pendaftar tidak dapat dihapus.
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['title' => 'Draf Berpendaftar']));
    $withApplicant = Activity::where('title', 'Draf Berpendaftar')->firstOrFail();
    Application::factory()->create(['activity_id' => $withApplicant->id]);
    $this->actingAs($admin)->delete("/admin-bgtk/activities/{$withApplicant->id}")->assertStatus(422);
});

it('rejects duplicate activity titles regardless of case and surrounding whitespace', function () {
    $admin = activityAdmin();
    $payload = activityPayload(['title' => 'Pelatihan Kurikulum']);

    $this->actingAs($admin)->post('/admin-bgtk/activities', $payload)
        ->assertRedirect('/admin-bgtk/activities')
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['title' => '  PELATIHAN KURIKULUM  ']))
        ->assertSessionHasErrors('title');

    expect(Activity::count())->toBe(1);
});

it('allows an activity to keep its own title when edited', function () {
    $admin = activityAdmin();
    $activityId = app(ActivityService::class)->create(activityPayload(), $admin);

    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activityId}", activityPayload())
        ->assertRedirect('/admin-bgtk/activities')
        ->assertSessionHasNoErrors();
});

it('validates payloads, committee eligibility and completeness before submission', function () {
    $admin = activityAdmin();
    $panitia = activityPanitia();
    $nonPanitia = User::factory()->create(['is_active' => true]);
    $nonPanitia->roles()->create(['role' => 'peserta']);
    $inactivePanitia = activityPanitia();
    $inactivePanitia->update(['is_active' => false]);

    // Peran pengguna & middleware
    $this->actingAs($panitia)->get('/admin-bgtk/activities')->assertForbidden();
    $this->actingAs($panitia)->post('/admin-bgtk/activities', activityPayload())->assertForbidden();

    // Sasaran & syarat wajib
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['targets' => []]))->assertSessionHasErrors('targets');
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['requirements' => []]))->assertSessionHasErrors('requirements');

    // Jadwal & kuota
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'registration_closes_at' => now()->addDays(15)->toDateString(),
        'quota' => 0,
    ]))->assertSessionHasErrors(['registration_closes_at', 'quota']);

    // Posisi tidak dikenal
    $invalidPosition = activityFullCommittee();
    $invalidPosition[0]['position'] = 'operator_persuratan';
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['committee' => $invalidPosition]))
        ->assertSessionHasErrors('committee.0.position');

    // Bukan pengguna ber-role panitia
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [['user_id' => $nonPanitia->id, 'position' => 'pj']],
    ]))->assertSessionHasErrors('committee.0.user_id');

    // Panitia nonaktif
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [['user_id' => $inactivePanitia->id, 'position' => 'pj']],
    ]))->assertSessionHasErrors('committee.0.user_id');

    // Pengguna ganda dalam satu kegiatan
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [
            ['user_id' => $panitia->id, 'position' => 'pj'],
            ['user_id' => $panitia->id, 'position' => 'ketua'],
        ],
    ]))->assertSessionHasErrors('committee.0.user_id');

    expect(DB::table('activities')->count())->toBe(0);

    // Draf boleh belum lengkap posisi panitia.
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [['user_id' => $panitia->id, 'position' => 'pj']],
    ]))->assertRedirect('/admin-bgtk/activities')->assertSessionHasNoErrors();

    $activity = Activity::firstOrFail();
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")
        ->assertSessionHasErrors(['committee', 'documents']);
    expect($activity->fresh()->approval_status)->toBe('draft');

    // Lengkapi panitia dan dokumen, tetapi validasi keuangan tetap wajib.
    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activity->id}", activityPayload())
        ->assertRedirect('/admin-bgtk/activities');
    seedActivityPlanningDocuments($activity->id);
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")
        ->assertSessionHasErrors('budget');
    expect($activity->fresh()->approval_status)->toBe('draft');

    DB::table('activities')->where('id', $activity->id)->update(['budget_validated_at' => now()]);
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")->assertRedirect();

    $activity->refresh();
    expect($activity->status)->toBe('pending_approval');
    expect($activity->approval_status)->toBe('pending_approval');
    expect($activity->submitted_at)->not->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'activity.submitted')->exists())->toBeTrue();

    // Tidak bisa ajukan dua kali / kegiatan non-draf.
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")->assertForbidden();
    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activity->id}", activityPayload())->assertForbidden();
    $this->actingAs($admin)->delete("/admin-bgtk/activities/{$activity->id}")->assertForbidden();
});

it('notifies active pimpinan when admin submits an activity', function () {
    $admin = activityAdmin();
    $pimpinan = User::factory()->create(['is_active' => true]);
    $pimpinan->roles()->create(['role' => 'pimpinan']);

    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload())->assertRedirect();
    $activity = Activity::firstOrFail();
    seedActivityPlanningDocuments($activity->id);
    DB::table('activities')->where('id', $activity->id)->update(['budget_validated_at' => now()]);

    $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")->assertRedirect();

    expect(DB::table('notifications')->where('user_id', $pimpinan->id)->where('type', 'alert.activity.submitted')->exists())->toBeTrue();
});

it('automatically submits a complete draft after finance validates its budget', function () {
    $admin = activityAdmin();
    $keuangan = activityPanitia();
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [
            ['user_id' => activityPanitia()->id, 'position' => 'pj'],
            ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
            ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
            ['user_id' => $keuangan->id, 'position' => 'keuangan'],
        ],
    ]))->assertRedirect('/admin-bgtk/activities');
    $activity = Activity::firstOrFail();
    seedActivityPlanningDocuments($activity->id);
    DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', 'kak')->update([
        'review_status' => 'approved',
        'reviewed_by' => DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', 'pj')->value('user_id'),
        'reviewed_at' => now(),
    ]);
    DB::table('budget_lines')->insert([
        'activity_id' => $activity->id,
        'account_code' => '013.01.01.1234',
        'description' => 'Pagu kegiatan',
        'ceiling' => 100000000,
        'committed' => 0,
        'realized' => 0,
        'locked' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    activityFinanceTariffs();

    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertRedirect();

    expect($activity->fresh()->approval_status)->toBe('pending_approval');
    expect(DB::table('audit_logs')->where('event', 'activity.submitted')->exists())->toBeTrue();
});

it('does not approve a budget when an applicable tariff is missing', function () {
    $admin = activityAdmin();
    $keuangan = activityPanitia();
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [
            ['user_id' => activityPanitia()->id, 'position' => 'pj'],
            ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
            ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
            ['user_id' => $keuangan->id, 'position' => 'keuangan'],
        ],
    ]))->assertRedirect('/admin-bgtk/activities');
    $activity = Activity::firstOrFail();
    seedActivityPlanningDocuments($activity->id);
    DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', 'kak')->update([
        'review_status' => 'approved',
        'reviewed_by' => DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', 'pj')->value('user_id'),
        'reviewed_at' => now(),
    ]);
    DB::table('budget_lines')->insert([
        'activity_id' => $activity->id,
        'account_code' => '013.01.01.1234',
        'description' => 'Pagu kegiatan',
        'ceiling' => 100000000,
        'committed' => 0,
        'realized' => 0,
        'locked' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/validasi-anggaran")
        ->assertSessionHasErrors('budget');

    expect($activity->fresh()->budget_validated_at)->toBeNull();
});

it('blocks finance budget validation until the assigned PJ approves the KAK', function () {
    $admin = activityAdmin();
    $pj = activityPanitia();
    $keuangan = activityPanitia();
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload([
        'committee' => [
            ['user_id' => $pj->id, 'position' => 'pj'],
            ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
            ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
            ['user_id' => $keuangan->id, 'position' => 'keuangan'],
        ],
    ]))->assertRedirect('/admin-bgtk/activities');
    $activity = Activity::firstOrFail();
    DB::table('budget_lines')->insert([
        'activity_id' => $activity->id, 'account_code' => '013.01.01.1234',
        'description' => 'Pagu kegiatan', 'ceiling' => 100000000,
        'committed' => 0, 'realized' => 0, 'locked' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    activityFinanceTariffs();

    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertSessionHasErrors('budget');

    DB::table('activity_documents')->insert([
        'activity_id' => $activity->id, 'category' => 'kak', 'title' => 'KAK',
        'path' => 'test/kak.pdf', 'original_name' => 'kak.pdf', 'size' => 1,
        'uploaded_by' => $admin->id, 'review_status' => 'approved',
        'reviewed_by' => $pj->id, 'reviewed_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertRedirect();
});

it('approves or returns activities only by authorized kasubbag with passphrase', function () {
    $admin = activityAdmin();
    $panitia = activityPanitia();

    $kasubbag = User::factory()->create(['is_active' => true, 'leadership_position' => 'kasubbag']);
    $kasubbag->roles()->create(['role' => 'pimpinan']);

    $createAndSubmit = function (string $title) use ($admin) {
        $payload = activityPayload([
            'title' => $title,
            'committee' => [
                ['user_id' => activityPanitia()->id, 'position' => 'pj'],
                ['user_id' => activityPanitia()->id, 'position' => 'ketua'],
                ['user_id' => activityPanitia()->id, 'position' => 'anggota'],
                ['user_id' => activityPanitia()->id, 'position' => 'keuangan'],
            ],
        ]);

        $this->actingAs($admin)->post('/admin-bgtk/activities', $payload)->assertRedirect('/admin-bgtk/activities');
        $activity = Activity::where('title', $title)->firstOrFail();
        seedActivityPlanningDocuments($activity->id);
        DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', 'kak')->update([
            'review_status' => 'approved',
            'reviewed_by' => DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', 'pj')->value('user_id'),
            'reviewed_at' => now(),
        ]);
        DB::table('activities')->where('id', $activity->id)->update(['budget_validated_at' => now()]);
        $this->actingAs($admin)->post("/admin-bgtk/activities/{$activity->id}/submit")->assertRedirect();

        return $activity->fresh();
    };

    $validateBudget = function (Activity $target) {
        DB::table('activity_documents')->where('activity_id', $target->id)->where('category', 'kak')->update([
            'review_status' => 'approved',
            'reviewed_by' => DB::table('activity_committees')->where('activity_id', $target->id)->where('position', 'pj')->value('user_id'),
            'reviewed_at' => now(),
        ]);
        DB::table('budget_lines')->insert([
            'activity_id' => $target->id,
            'account_code' => '013.01.01.1234',
            'description' => 'Pagu kegiatan',
            'ceiling' => 100000000,
            'committed' => 0,
            'realized' => 0,
            'locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        activityFinanceTariffs();
        $keuanganId = DB::table('activity_committees')
            ->where('activity_id', $target->id)
            ->where('position', 'keuangan')
            ->value('user_id');
        $this->actingAs(User::findOrFail($keuanganId))
            ->post("/kegiatan/{$target->id}/validasi-anggaran")
            ->assertRedirect();
    };

    $activity = $createAndSubmit('Kegiatan Proses Approval');

    // Hanya pimpinan yang boleh mengakses halaman approval.
    $this->actingAs($admin)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])->assertForbidden();
    $this->actingAs($panitia)->get('/approval/activities')->assertForbidden();

    // Hanya pimpinan kasubbag yang boleh menyetujui kegiatan.
    $this->actingAs($panitia)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])->assertForbidden();

    DB::table('activities')->where('id', $activity->id)->update(['budget_validated_at' => null]);
    // Passphrase wajib minimal 6 karakter.
    $this->actingAs($kasubbag)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => '123'])
        ->assertSessionHasErrors('passphrase');
    expect($activity->fresh()->approval_status)->toBe('pending_approval');

    // Belum divalidasi pagu -> ditolak.
    $this->actingAs($kasubbag)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])
        ->assertStatus(422);
    expect($activity->fresh()->approval_status)->toBe('pending_approval');

    $validateBudget($activity);

    // Kasubbag menyetujui dengan passphrase valid.
    $this->actingAs($kasubbag)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])
        ->assertRedirect();
    $approved = $activity->fresh();
    expect($approved->approval_status)->toBe('approved');
    expect($approved->status)->toBe('open');
    expect($approved->approved_by)->toBe($kasubbag->id);
    expect($approved->approved_at)->not->toBeNull();
    expect(DB::table('activity_approval_histories')->where('activity_id', $activity->id)->where('action', 'approved')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'activity.approved')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'activity_approved')->count())->toBeGreaterThanOrEqual(2);

    // Tidak bisa approve lagi setelah status bukan pending.
    $this->actingAs($kasubbag)->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])->assertForbidden();

    // Pengembalian oleh Kasubbag dengan catatan.
    $returnable = $createAndSubmit('Kegiatan Dikembalikan');
    $this->actingAs($kasubbag)->post("/approval/activities/{$returnable->id}/return", ['note' => ''])
        ->assertSessionHasErrors('note');

    $this->actingAs($kasubbag)->post("/approval/activities/{$returnable->id}/return", ['note' => 'Lengkapi jadwal sesi dan panitia keuangan.'])
        ->assertRedirect();
    $returned = $returnable->fresh();
    expect($returned->approval_status)->toBe('draft');
    expect($returned->status)->toBe('draft');
    expect($returned->return_reason)->toBe('Lengkapi jadwal sesi dan panitia keuangan.');
    expect($returned->returned_at)->not->toBeNull();
    expect(DB::table('activity_approval_histories')->where('activity_id', $returnable->id)->where('action', 'returned')->exists())->toBeTrue();

    // Draf hasil pengembalian dapat diperbaiki dan diajukan ulang.
    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$returnable->id}", activityPayload([
        'title' => 'Kegiatan Dikembalikan',
        'quota' => 50,
    ]))->assertRedirect('/admin-bgtk/activities')->assertSessionHasNoErrors();
    seedActivityPlanningDocuments($returnable->id);
    $this->actingAs($admin)->post("/admin-bgtk/activities/{$returnable->id}/submit")->assertRedirect();
    expect($returnable->fresh()->approval_status)->toBe('pending_approval');

    // Kasubbag dapat menyetujui ulang setelah perbaikan; jejak Plh selalu false.
    $validateBudget($returnable);
    $this->actingAs($kasubbag)->post("/approval/activities/{$returnable->id}/approve", ['passphrase' => 'rahasia123'])->assertRedirect();
    expect($returnable->fresh()->approval_status)->toBe('approved');
    $history = DB::table('activity_approval_histories')->where('activity_id', $returnable->id)->where('action', 'approved')->latest('id')->first();
    expect((bool) $history->acted_as_plh)->toBeFalse();
});

it('enforces quota locking and waitlists overflow applications', function () {
    $admin = activityAdmin();
    $panitia = activityPanitia();
    $foreignPanitia = activityPanitia();

    $activity = Activity::factory()->create([
        'status' => 'open',
        'approval_status' => 'approved',
        'quota' => 2,
        'created_by' => $admin->id,
    ]);
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $panitia->id,
        'position' => 'ketua',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $applications = Application::factory()->count(3)->create([
        'activity_id' => $activity->id,
        'status' => 'valid',
    ]);

    $select = fn (User $actor, Application $app, string $status) => $this->actingAs($actor)
        ->post("/panitia/pendaftaran/{$app->id}/seleksi", ['status' => $status]);

    // Panitia kegiatan lain & admin tidak boleh menetapkan.
    $select($foreignPanitia, $applications[0], 'selected')->assertForbidden();
    $select($admin, $applications[0], 'selected')->assertForbidden();

    $select($panitia, $applications[0], 'selected')->assertRedirect();
    expect($applications[0]->fresh()->status)->toBe('selected');

    $select($panitia, $applications[1], 'selected')->assertRedirect();
    expect($applications[1]->fresh()->status)->toBe('selected');

    // Kuota penuh: pendaftar ketiga otomatis menjadi cadangan.
    $select($panitia, $applications[2], 'selected')->assertRedirect();
    expect($applications[2]->fresh()->status)->toBe('waitlisted');
    expect(DB::table('applications')->where('activity_id', $activity->id)->whereIn('status', QuotaService::CAPACITY_STATUSES)->count())->toBe(2);
    expect(DB::table('audit_logs')->where('event', 'application.quota_full_waitlisted')->exists())->toBeTrue();

    $history = DB::table('participant_status_histories')->where('application_id', $applications[2]->id)->latest('id')->first();
    expect($history->from_status)->toBe('valid');
    expect($history->to_status)->toBe('waitlisted');
    expect($history->note)->toContain('Kuota kegiatan penuh');

    // Peserta yang sudah menempati kursi tetap bisa dikonfirmasi meski kuota penuh.
    $select($panitia, $applications[1], 'confirmed')->assertRedirect();
    expect($applications[1]->fresh()->status)->toBe('confirmed');
    expect(DB::table('applications')->where('activity_id', $activity->id)->whereIn('status', QuotaService::CAPACITY_STATUSES)->count())->toBe(2);

    // Cadangan tidak bisa naik langsung menjadi selected saat kuota penuh.
    $select($panitia, $applications[2], 'selected')->assertRedirect();
    expect($applications[2]->fresh()->status)->toBe('waitlisted');

    expect(app(QuotaService::class)->remainingSeats($activity->id))->toBe(0);
    expect(app(ActivityService::class)->formOptions()['positions'])->toHaveCount(4);
});

it('deletes a draft activity that has class task definitions linked to a class', function () {
    $admin = activityAdmin();
    $this->actingAs($admin)->post('/admin-bgtk/activities', activityPayload(['title' => 'Draf Bertugas']));
    $activity = Activity::where('title', 'Draf Bertugas')->firstOrFail();

    $classId = DB::table('activity_classes')->insertGetId([
        'activity_id' => $activity->id,
        'name' => 'Kelas A',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $taskId = DB::table('task_definitions')->insertGetId([
        'activity_id' => $activity->id,
        'activity_class_id' => $classId,
        'created_by' => $admin->id,
        'title' => 'Tugas Kelas A',
        'instructions' => 'Kerjakan tugas.',
        'due_at' => now()->addWeek(),
        'max_size_kb' => 10240,
        'status' => 'published',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)->delete("/admin-bgtk/activities/{$activity->id}")->assertRedirect('/admin-bgtk/activities');

    expect(DB::table('activities')->where('id', $activity->id)->exists())->toBeFalse();
    expect(DB::table('activity_classes')->where('activity_id', $activity->id)->count())->toBe(0);
    expect(DB::table('task_definitions')->where('id', $taskId)->exists())->toBeFalse();
});

it('filters activities by type, mode, level, region, gtk_type, registration_mode, and returned status', function () {
    $admin = activityAdmin();

    $match = Activity::factory()->create([
        'title' => 'Bimtek Numerasi SD',
        'type' => 'Bimtek',
        'mode' => 'Daring',
        'level' => 'SD',
        'region' => 'Kota Bandung',
        'gtk_type' => 'Guru Kelas',
        'registration_mode' => 'invitation',
        'location' => 'Zoom BGTK Jabar',
        'status' => 'draft',
        'approval_status' => 'returned',
        'created_by' => $admin->id,
    ]);

    Activity::factory()->create([
        'title' => 'Workshop Literasi SMA',
        'type' => 'Workshop',
        'mode' => 'Luring',
        'level' => 'SMA',
        'region' => 'Kota Cimahi',
        'gtk_type' => 'Guru Mapel',
        'registration_mode' => 'public',
        'location' => 'Aula Cimahi',
        'status' => 'open',
        'approval_status' => 'approved',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->get('/admin-bgtk/activities?type=Bimtek&mode=Daring&level=SD&region=Kota+Bandung&gtk_type=Guru+Kelas&registration_mode=invitation&status=returned&q=Zoom')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('activities.0.id', $match->id)
            ->has('filterOptions.types')
            ->has('filterOptions.modes')
            ->has('filterOptions.gtk_types')
            ->has('filterOptions.registration_modes'));
});
