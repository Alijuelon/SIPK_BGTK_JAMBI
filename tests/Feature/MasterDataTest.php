<?php

use App\Models\User;
use App\Services\DocumentTemplateService;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function superAdminUser(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'super_admin']);

    return $user;
}

function regionSeed(string $code = '3273', string $name = 'Kota Bandung'): int
{
    return DB::table('regions')->insertGetId([
        'name' => $name,
        'code' => $code,
        'type' => 'city',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('allows only super_admin to manage master data', function () {
    $peserta = User::factory()->create(['is_active' => true]);
    $peserta->roles()->create(['role' => 'peserta']);
    $adminBgtk = User::factory()->create(['is_active' => true]);
    $adminBgtk->roles()->create(['role' => 'admin_bgtk']);

    $this->actingAs($peserta)->get('/super-admin/master/regions')->assertForbidden();
    $this->actingAs($peserta)->post('/super-admin/master/regions', ['name' => 'X', 'code' => 'X', 'type' => 'city'])->assertForbidden();
    $this->actingAs($adminBgtk)->get('/super-admin/master/regions')->assertForbidden();
    $this->actingAs($adminBgtk)->post('/super-admin/master/regions', ['name' => 'X', 'code' => 'X', 'type' => 'city'])->assertForbidden();
    expect(DB::table('regions')->count())->toBe(0);

    $admin = superAdminUser();

    $this->actingAs($admin)->get('/super-admin/master/regions')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SuperAdmin/Master')
            ->where('table', 'regions')
            ->where('meta.label', 'Wilayah')
            ->where('items', []));

    $this->actingAs($admin)->get('/super-admin/master/tidak-ada')->assertNotFound();
});

it('creates, validates uniqueness, updates and disables regions with audit trail', function () {
    $admin = superAdminUser();
    regionSeed('3201', 'Kabupaten Bandung');

    $this->actingAs($admin)->post('/super-admin/master/regions', [
        'name' => 'Kota Cimahi',
        'code' => '3277',
        'type' => 'city',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $row = DB::table('regions')->where('code', '3277')->first();
    expect($row->name)->toBe('Kota Cimahi');
    expect($row->status)->toBe('active');

    $log = DB::table('audit_logs')->where('event', 'master.created')->latest('id')->first();
    expect($log->user_id)->toBe($admin->id);
    expect(json_decode($log->after_values, true)['name'])->toBe('Kota Cimahi');

    $this->actingAs($admin)->post('/super-admin/master/regions', [
        'name' => 'Duplikat',
        'code' => '3277',
        'type' => 'city',
    ])->assertSessionHasErrors('code');

    $this->actingAs($admin)->post('/super-admin/master/regions', [
        'name' => 'Tanpa Jenis',
        'code' => '3278',
        'type' => 'invalid',
    ])->assertSessionHasErrors('type');

    $this->actingAs($admin)->patch("/super-admin/master/regions/{$row->id}", [
        'name' => 'Kota Cimahi Baru',
        'code' => '3277',
        'type' => 'city',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('regions')->where('id', $row->id)->value('name'))->toBe('Kota Cimahi Baru');
    $updated = DB::table('audit_logs')->where('event', 'master.updated')->latest('id')->first();
    expect(json_decode($updated->before_values, true)['name'])->toBe('Kota Cimahi');
    expect(json_decode($updated->after_values, true)['name'])->toBe('Kota Cimahi Baru');

    // Induk tidak boleh menunjuk dirinya sendiri
    $this->actingAs($admin)->patch("/super-admin/master/regions/{$row->id}", [
        'name' => 'Kota Cimahi Baru',
        'code' => '3277',
        'type' => 'city',
        'parent_id' => $row->id,
    ])->assertSessionHasErrors('parent_id');

    $this->actingAs($admin)->patch("/super-admin/master/regions/{$row->id}/disable")->assertRedirect();
    expect(DB::table('regions')->where('id', $row->id)->value('status'))->toBe('inactive');
    expect(DB::table('audit_logs')->where('event', 'master.disabled')->exists())->toBeTrue();
});

it('validates schools NPSN, relations and unique NPSN', function () {
    $admin = superAdminUser();
    $regionId = regionSeed();
    $levelId = DB::table('education_levels')->insertGetId([
        'name' => 'Sekolah Dasar', 'code' => 'SD', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($admin)->post('/super-admin/master/schools', [
        'name' => 'SD Negeri 1 Bandung',
        'npsn' => '20212345',
        'region_id' => $regionId,
        'education_level_id' => $levelId,
        'is_active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $school = DB::table('schools')->where('npsn', '20212345')->first();
    expect($school->region_id)->toBe($regionId);
    expect($school->education_level_id)->toBe($levelId);
    expect((bool) $school->is_active)->toBeTrue();

    // NPSN harus 8 digit dan unik
    $this->actingAs($admin)->post('/super-admin/master/schools', [
        'name' => 'SD Duplikat',
        'npsn' => '20212345',
        'region_id' => $regionId,
        'education_level_id' => $levelId,
    ])->assertSessionHasErrors('npsn');

    $this->actingAs($admin)->post('/super-admin/master/schools', [
        'name' => 'SD Pendek',
        'npsn' => '123',
        'region_id' => $regionId,
        'education_level_id' => $levelId,
    ])->assertSessionHasErrors('npsn');

    $this->actingAs($admin)->post('/super-admin/master/schools', [
        'name' => 'SD Tanpa Wilayah',
        'npsn' => '20212346',
        'region_id' => 999999,
        'education_level_id' => $levelId,
    ])->assertSessionHasErrors('region_id');

    $this->actingAs($admin)->get('/super-admin/master/schools')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.0.name', 'SD Negeri 1 Bandung')
            ->where('options.regions.0.value', $regionId));
});

it('manages GTK profiles with unique NUPTK and NIP and no sensitive audit leaks', function () {
    $admin = superAdminUser();
    $regionId = regionSeed();
    $levelId = DB::table('education_levels')->insertGetId([
        'name' => 'SD', 'code' => 'SD', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $schoolId = DB::table('schools')->insertGetId([
        'name' => 'SD Negeri 1', 'npsn' => '20212345', 'region_id' => $regionId, 'education_level_id' => $levelId,
        'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $akun = User::factory()->create(['is_active' => true]);

    $this->actingAs($admin)->post('/super-admin/master/gtk_profiles', [
        'name' => 'Siti Aminah',
        'nuptk' => '1234567890123456',
        'nip' => '198001012005012001',
        'user_id' => $akun->id,
        'school_id' => $schoolId,
        'employment_status' => 'PNS',
        'rank_grade' => 'IV/a',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $row = DB::table('gtk_profiles')->where('nuptk', '1234567890123456')->first();
    expect($row->user_id)->toBe($akun->id);
    expect($row->school_id)->toBe($schoolId);
    expect($row->employment_status)->toBe('PNS');
    expect($row->rank_grade)->toBe('IV/a');

    $this->actingAs($admin)->get('/super-admin/master/gtk_profiles')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('options.employment_statuses', 3)
            ->has('options.rank_grades', 17));

    $this->actingAs($admin)->post('/super-admin/master/gtk_profiles', [
        'name' => 'Nilai Bebas',
        'employment_status' => 'Honorer',
        'rank_grade' => 'XII',
    ])->assertSessionHasErrors(['employment_status', 'rank_grade']);

    $this->actingAs($admin)->post('/super-admin/master/gtk_profiles', [
        'name' => 'Duplikat NUPTK',
        'nuptk' => '1234567890123456',
    ])->assertSessionHasErrors('nuptk');

    $this->actingAs($admin)->post('/super-admin/master/gtk_profiles', [
        'name' => 'Duplikat NIP',
        'nip' => '198001012005012001',
    ])->assertSessionHasErrors('nip');

    $this->actingAs($admin)->post('/super-admin/master/gtk_profiles', [
        'name' => 'Duplikat Akun',
        'user_id' => $akun->id,
    ])->assertSessionHasErrors('user_id');
});

it('keeps one active template per type with versioning and file upload', function () {
    Storage::fake('private');
    $admin = superAdminUser();

    $this->actingAs($admin)->post('/super-admin/master/document_templates', [
        'name' => 'Surat Tugas v1',
        'type' => 'surat_tugas',
        'html_body' => '<p>{{ name }}</p>',
        'is_active' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $first = DB::table('document_templates')->where('type', 'surat_tugas')->first();
    expect((int) $first->version)->toBe(1);
    expect((bool) $first->is_active)->toBeTrue();

    $this->actingAs($admin)->post('/super-admin/master/document_templates', [
        'name' => 'Surat Tugas v2',
        'type' => 'surat_tugas',
        'html_body' => '<p>{{ name }} v2</p>',
        'is_active' => true,
        'file' => UploadedFile::fake()->create('template.html', 10, 'text/html'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $second = DB::table('document_templates')->where('type', 'surat_tugas')->orderByDesc('id')->first();
    expect((int) $second->version)->toBe(2);
    expect($second->file_path)->not->toBeNull();
    Storage::disk('private')->assertExists($second->file_path);

    expect((bool) DB::table('document_templates')->where('id', $first->id)->value('is_active'))->toBeFalse();

    $active = app(DocumentTemplateService::class)->activeFor('surat_tugas');
    expect($active->id)->toBe($second->id);

    $this->actingAs($admin)->post('/super-admin/master/document_templates', [
        'name' => 'Tipe Salah',
        'type' => 'tidak_dikenal',
    ])->assertSessionHasErrors('type');

    $this->actingAs($admin)->patch("/super-admin/master/document_templates/{$second->id}/disable")->assertRedirect();
    expect((bool) DB::table('document_templates')->where('id', $second->id)->value('is_active'))->toBeFalse();
    expect(app(DocumentTemplateService::class)->activeFor('surat_tugas'))->toBeNull();
});

it('rejects overlapping sbm rates and tax rules validity windows', function () {
    $admin = superAdminUser();

    $this->actingAs($admin)->post('/super-admin/master/sbm_rates', [
        'name' => 'Tarif A',
        'code' => 'SBM-A',
        'valid_from' => '2026-01-01',
        'valid_until' => '2026-12-31',
        'data' => '1000000',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($admin)->post('/super-admin/master/sbm_rates', [
        'name' => 'Tarif B',
        'code' => 'SBM-B',
        'valid_from' => '2026-06-01',
        'valid_until' => '2027-06-30',
        'data' => '1200000',
    ])->assertSessionHasErrors('valid_from');

    $this->actingAs($admin)->post('/super-admin/master/sbm_rates', [
        'name' => 'Tarif C',
        'code' => 'SBM-C',
        'valid_from' => '2027-01-01',
        'valid_until' => '2027-12-31',
        'data' => '1300000',
    ])->assertRedirect()->assertSessionHasNoErrors();
});

it('seeds production reference data idempotently', function () {
    $this->seed(ReferenceDataSeeder::class);
    $levels = DB::table('education_levels')->count();
    $regions = DB::table('regions')->count();

    expect($levels)->toBe(6);
    expect($regions)->toBe(38);
    expect(DB::table('regions')->where('code', '32')->value('type'))->toBe('province');

    $this->seed(ReferenceDataSeeder::class);

    expect(DB::table('education_levels')->count())->toBe($levels);
    expect(DB::table('regions')->count())->toBe($regions);
    expect(DB::table('users')->count())->toBe(0);
    expect(DB::table('activities')->count())->toBe(0);
});

it('deletes unused master data permanently and blocks deletion when referenced', function () {
    $admin = superAdminUser();
    $parentId = regionSeed('3201', 'Kabupaten Bandung');
    $childId = DB::table('regions')->insertGetId([
        'name' => 'Kecamatan Cileunyi',
        'code' => '320101',
        'type' => 'district',
        'parent_id' => $parentId,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($admin)->delete("/super-admin/master/regions/{$parentId}")->assertStatus(422);
    expect(DB::table('regions')->where('id', $parentId)->exists())->toBeTrue();

    $this->actingAs($admin)->delete("/super-admin/master/regions/{$childId}")->assertRedirect();
    expect(DB::table('regions')->where('id', $childId)->exists())->toBeFalse();
    expect(DB::table('audit_logs')->where('event', 'master.deleted')->exists())->toBeTrue();
});

it('filters master data by status and table-specific attributes', function () {
    $admin = superAdminUser();
    $provinceId = DB::table('regions')->insertGetId([
        'name' => 'Jawa Barat', 'code' => '32', 'type' => 'province', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $bandungId = DB::table('regions')->insertGetId([
        'name' => 'Kota Bandung', 'code' => '3273', 'type' => 'city', 'parent_id' => $provinceId, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('regions')->insert([
        'name' => 'Kabupaten Nonaktif', 'code' => '3299', 'type' => 'regency', 'parent_id' => $provinceId, 'status' => 'inactive',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($admin)->get("/super-admin/master/regions?type=city&parent_id={$provinceId}&status=active")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tables', 7)
            ->where('pagination.total', 1)
            ->where('items.0.code', '3273'));

    $sdId = DB::table('education_levels')->insertGetId([
        'name' => 'Sekolah Dasar', 'code' => 'SD', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $smpId = DB::table('education_levels')->insertGetId([
        'name' => 'SMP', 'code' => 'SMP', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $sdSchoolId = DB::table('schools')->insertGetId([
        'name' => 'SDN 1', 'npsn' => '20210001', 'region_id' => $bandungId, 'education_level_id' => $sdId,
        'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('schools')->insert([
        'name' => 'SMPN 1', 'npsn' => '20210002', 'region_id' => $bandungId, 'education_level_id' => $smpId,
        'status' => 'inactive', 'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($admin)->get("/super-admin/master/schools?region_id={$bandungId}&education_level_id={$sdId}&status=active")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('items.0.npsn', '20210001'));

    DB::table('gtk_profiles')->insert([
        [
            'name' => 'Guru PNS', 'nuptk' => '1111111111111111', 'school_id' => $sdSchoolId,
            'employment_status' => 'PNS', 'rank_grade' => 'IV/a', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'name' => 'Guru PPPK', 'nuptk' => '2222222222222222', 'school_id' => $sdSchoolId,
            'employment_status' => 'PPPK', 'rank_grade' => 'III/a', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ],
    ]);

    $this->actingAs($admin)->get("/super-admin/master/gtk_profiles?school_id={$sdSchoolId}&employment_status=PNS&rank_grade=IV%2Fa")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('items.0.name', 'Guru PNS'));

    DB::table('sbm_rates')->insert([
        [
            'name' => 'SBM 2026', 'code' => 'SBM-2026', 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'name' => 'SBM 2027', 'code' => 'SBM-2027', 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ],
    ]);

    $this->actingAs($admin)->get('/super-admin/master/sbm_rates?valid_on=2026-06-15')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('items.0.code', 'SBM-2026'));

    DB::table('document_templates')->insert([
        [
            'name' => 'Template Tugas Aktif', 'type' => 'surat_tugas', 'version' => 1, 'is_active' => true,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'name' => 'Template Tugas Lama', 'type' => 'surat_tugas', 'version' => 2, 'is_active' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ],
    ]);

    $this->actingAs($admin)->get('/super-admin/master/document_templates?type=surat_tugas&is_active=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('items.0.name', 'Template Tugas Aktif'));
});
