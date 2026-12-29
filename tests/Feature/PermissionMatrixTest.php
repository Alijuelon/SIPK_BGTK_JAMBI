<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function matrixUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

function matrixRoleUser(string $role): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'must_change_password' => false,
        'otp_verified_at' => now(),
        'gtk_check_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->roles()->create(['role' => $role]);

    return $user;
}

it('enforces the permission matrix for persuratan, arsip, and final report', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $admin = matrixUser('admin.bgtk@sipk.test');
    $arsiparis = matrixRoleUser('arsiparis');
    $pimpinan = matrixUser('pimpinan.kasubbag@sipk.test');
    $ketua = matrixUser('panitia.ketua@sipk.test');
    $peserta = matrixUser('peserta@sipk.test');

    // Area persuratan hanya untuk admin BGTK.
    $this->actingAs($admin)->get('/persuratan')->assertOk();
    $this->actingAs($admin)->get('/persuratan?q=pelatihan&doc_type=surat_tugas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Persuratan/Index')
            ->where('filters.q', 'pelatihan')
            ->where('filters.doc_type', 'surat_tugas'));
    $this->actingAs($admin)->get('/arsip')->assertOk();
    $this->actingAs($arsiparis)->get('/arsip')->assertOk();
    $this->actingAs($arsiparis)->get('/persuratan')->assertForbidden();
    $this->actingAs($ketua)->get('/persuratan')->assertForbidden();
    $this->actingAs($ketua)->get('/arsip')->assertForbidden();
    $this->actingAs($pimpinan)->get('/persuratan')->assertForbidden();
    $this->actingAs($pimpinan)->get('/arsip')->assertOk();
    $this->actingAs($peserta)->get('/persuratan')->assertForbidden();

    // B2: paraf berjenjang sebelum pengajuan TTE.
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'surat_permohonan_narasumber',
            'user_id' => $peserta->id,
        ])
        ->assertSessionHasErrors('user_id');
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'surat_permohonan_narasumber',
            'user_id' => matrixRoleUser('fasilitator')->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $doc = DB::table('tte_documents')->where('activity_id', $activity->id)->latest('id')->firstOrFail();
    expect($doc->doc_type)->toBe('surat_permohonan_narasumber');

    $this->actingAs($ketua)->post("/surat/{$doc->id}/ajukan-tte")->assertStatus(422);
    $this->actingAs($ketua)->post("/surat/{$doc->id}/tinjauan", ['review_status' => 'approved'])->assertForbidden();
    $this->actingAs($admin)->post("/surat/{$doc->id}/tinjauan", ['review_status' => 'approved'])->assertRedirect();
    $this->actingAs($admin)->post("/surat/{$doc->id}/paraf", [])->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $doc->id)->value('paraf_at'))->not->toBeNull();
    $this->actingAs($ketua)->post("/surat/{$doc->id}/ajukan-tte")->assertRedirect();

    // B4: nomor surat keluar tercatat di buku agenda.
    expect(DB::table('outgoing_mail_registers')->where('tte_document_id', $doc->id)->exists())->toBeTrue();

    // Distribusi surat setelah TTE ditandatangani.
    $this->actingAs($admin)->post("/surat/{$doc->id}/distribusi")->assertStatus(422);
    DB::table('tte_documents')->where('id', $doc->id)->update(['tte_status' => 'signed', 'signed_at' => now()]);
    $this->actingAs($ketua)->post("/surat/{$doc->id}/distribusi")->assertForbidden();
    $this->actingAs($admin)->post("/surat/{$doc->id}/distribusi", ['distribution_note' => 'Dikirim via SINDE'])->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $doc->id)->value('distributed_at'))->not->toBeNull();

    // F3: laporan akhir diajukan panitia dan disahkan pimpinan.
    $completed = Activity::where('code', 'KEG-2026-006')->firstOrFail();
    $this->actingAs($peserta)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertForbidden();
    $this->actingAs($pimpinan)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertForbidden();
    $this->actingAs($ketua)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('submitted');
    $pj = matrixUser('panitia.pj@sipk.test');
    $this->actingAs($ketua)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertForbidden();
    $this->actingAs($pimpinan)->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")->assertStatus(422);
    $this->actingAs($pj)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('internally_approved');
    $this->actingAs($ketua)->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")->assertForbidden();
    $this->actingAs($pimpinan)->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")->assertRedirect();
    expect($completed->fresh()->final_report_approved_at)->not->toBeNull();
});

it('separates panitia positions by feature area', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $pj = matrixUser('panitia.pj@sipk.test');
    $ketua = matrixUser('panitia.ketua@sipk.test');
    $anggota = matrixUser('panitia.anggota@sipk.test');
    $keuangan = matrixUser('panitia.keuangan@sipk.test');

    // Keuangan tidak mengakses area pendaftar, pembelajaran, penilaian, RTL, surat, dan rencana program,
    // tetapi boleh melihat dokumen & operasional untuk kebutuhan SPJ.
    foreach ([
        "/panitia/kegiatan/{$activity->id}/pendaftar",
        "/panitia/kegiatan/{$activity->id}/pembelajaran",
        "/panitia/kegiatan/{$activity->id}/bank-soal",
        "/panitia/kegiatan/{$activity->id}/tugas",
        "/panitia/kegiatan/{$activity->id}/penilaian",
        "/panitia/kegiatan/{$activity->id}/rekap-nilai",
        "/panitia/kegiatan/{$activity->id}/rtl",
        "/kegiatan/{$activity->id}/surat",
    ] as $url) {
        $this->actingAs($keuangan)->get($url)->assertForbidden();
    }
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('canManageSpj', true));

    // Anggota: boleh pendaftar & operasional, tetapi tidak surat atau keuangan.
    $this->actingAs($anggota)->get("/panitia/kegiatan/{$activity->id}/pendaftar")->assertOk();
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/operasional")->assertOk();
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/surat")->assertForbidden();
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/keuangan")->assertForbidden();

    // PJ hanya melihat pendaftar (tidak membuat sesi pembelajaran), tetapi boleh surat dan melihat keuangan.
    $this->actingAs($pj)->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true));
    $this->actingAs($pj)->post("/panitia/kegiatan/{$activity->id}/sesi", [])->assertForbidden();
    $this->actingAs($pj)->get("/kegiatan/{$activity->id}/surat")->assertOk();
    $this->actingAs($pj)->get("/kegiatan/{$activity->id}/keuangan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canManageFoundation', false));

    // Ketua: boleh pembelajaran, penilaian, dan melihat keuangan secara read-only, tetapi tidak mengubah keuangan.
    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/pembelajaran")->assertOk();
    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/penilaian")->assertOk();
    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/keuangan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canManageFoundation', false));
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/keuangan/pagu", [])->assertForbidden();
});

it('shows panitia positions on the super admin accounts page', function () {
    $this->seed(DatabaseSeeder::class);

    $superAdmin = matrixUser('super.admin@sipk.test');

    $response = $this->actingAs($superAdmin)->get('/super-admin/accounts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SuperAdmin/Accounts'));

    $users = collect($response->viewData('page')['props']['users'])->keyBy('email');

    expect($users['panitia.keuangan@sipk.test']['positions'])->toBe(['keuangan']);
    expect($users['panitia.pj@sipk.test']['positions'])->toBe(['pj']);
    expect($users['admin.bgtk@sipk.test']['positions'])->toBe([]);
});

it('enforces the permission matrix for payment proof and archive verification', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $keuangan = matrixUser('panitia.keuangan@sipk.test');
    $pimpinan = matrixUser('pimpinan.kasubbag@sipk.test');
    $arsiparis = matrixRoleUser('arsiparis');
    $ketua = matrixUser('panitia.ketua@sipk.test');
    $peserta = matrixUser('peserta@sipk.test');

    // E2: bukti bayar hanya boleh diunggah panitia posisi keuangan.
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    DB::table('nominative_lists')->insert([
        'activity_id' => $activity->id,
        'status' => 'verified',
        'total_gross' => 100000,
        'total_tax' => 2000,
        'total_net' => 98000,
        'created_by' => $keuangan->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->latest('id')->first();

    $this->actingAs($pimpinan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/bukti-bayar", ['payment_reference' => 'SP2D-001'])
        ->assertForbidden();
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/bukti-bayar", ['payment_reference' => 'SP2D-001'])
        ->assertForbidden();
    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/bukti-bayar", ['payment_reference' => 'SP2D-001', 'transfer_date' => now()->toDateString()])
        ->assertRedirect();
    expect(DB::table('nominative_lists')->where('id', $list->id)->value('payment_reference'))->toBe('SP2D-001');

    // F2: verifikasi bundel arsip hanya oleh arsiparis.
    $bundleId = DB::table('archive_bundles')->insertGetId([
        'activity_id' => $activity->id,
        'created_by' => $ketua->id,
        'document_number' => 'ARSIP/TEST/2026',
        'archive_number' => 'ARSIP/005/2026/00001',
        'classification_code' => '005',
        'verification_status' => 'pending',
        'file_path' => 'archives/test.zip',
        'checksum' => str_repeat('a', 64),
        'manifest' => json_encode([]),
        'archived_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($pimpinan)->post("/arsip/{$bundleId}/verifikasi", ['verification_status' => 'verified'])->assertForbidden();
    $this->actingAs($peserta)->post("/arsip/{$bundleId}/verifikasi", ['verification_status' => 'verified'])->assertForbidden();
    $this->actingAs($arsiparis)->post("/arsip/{$bundleId}/verifikasi", ['verification_status' => 'verified'])->assertRedirect();
    expect(DB::table('archive_bundles')->where('id', $bundleId)->value('verification_status'))->toBe('verified');
});
