<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\FinancialProfile;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\NotificationDispatchService;
use App\Services\SystemSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function rcUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('super admin manages operational accounts and roles while admin bgtk keeps monitoring and announcements', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = rcUser('admin.bgtk@sipk.test');
    $superAdmin = rcUser('super.admin@sipk.test');

    // Admin BGTK no longer has access to account and master data features
    $this->actingAs($admin)->get('/super-admin/accounts')->assertForbidden();
    $this->actingAs($admin)->get('/super-admin/master/regions')->assertForbidden();
    $this->actingAs($admin)->get('/admin-bgtk/accounts')->assertNotFound();
    $this->actingAs($admin)->get('/admin-bgtk/master/regions')->assertNotFound();

    // Invalid role (super_admin) rejected
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts', ['name' => 'X', 'email' => 'x@bgtk.test', 'roles' => ['super_admin']])
        ->assertSessionHasErrors('roles.0');

    // Valid multi-role account creation exposes one-time password
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts', ['name' => 'Operator', 'email' => 'operator@bgtk.test', 'roles' => ['panitia', 'fasilitator']])
        ->assertRedirect()
        ->assertSessionHas('generated_password');
    $operator = User::where('email', 'operator@bgtk.test')->firstOrFail();
    expect($operator->must_change_password)->toBeTrue();
    expect($operator->roles()->pluck('role')->all())->toEqualCanonicalizing(['panitia', 'fasilitator']);
    expect(DB::table('audit_logs')->where('event', 'admin_account.created')->exists())->toBeTrue();

    // Cannot modify super admin account via accounts endpoint
    $this->actingAs($superAdmin)
        ->patch('/super-admin/accounts/'.$superAdmin->id.'/roles', ['roles' => ['panitia']])
        ->assertForbidden();

    // Update roles + reset password with custom password
    $this->actingAs($superAdmin)
        ->patch('/super-admin/accounts/'.$operator->id.'/roles', ['roles' => ['fasilitator']])
        ->assertRedirect();
    expect($operator->fresh()->roles()->pluck('role')->all())->toEqual(['fasilitator']);
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts/'.$operator->id.'/reset-password', [
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])
        ->assertSessionHasErrors('password');
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts/'.$operator->id.'/reset-password', [
            'password' => 'SandiBaruKustom123!',
            'password_confirmation' => 'SandiBaruKustom123!',
        ])
        ->assertRedirect()
        ->assertSessionMissing('generated_password');
    expect(Hash::check('SandiBaruKustom123!', $operator->fresh()->password))->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'admin_account.password_reset')->exists())->toBeTrue();

    // Permanent delete succeeds for clean account, blocked for account with activity history
    $cleanUser = User::factory()->create(['is_active' => true]);
    $cleanUser->roles()->create(['role' => 'panitia']);
    $this->actingAs($superAdmin)->delete('/super-admin/accounts/'.$cleanUser->id)->assertRedirect();
    expect(User::whereKey($cleanUser->id)->exists())->toBeFalse();
    expect(DB::table('audit_logs')->where('event', 'admin_account.deleted')->exists())->toBeTrue();

    $authorUser = rcUser('panitia.pj@sipk.test');
    $this->actingAs($superAdmin)->delete('/super-admin/accounts/'.$authorUser->id)->assertStatus(422);
    expect(User::whereKey($authorUser->id)->exists())->toBeTrue();

    // Monitoring is admin only and readable/exportable
    $this->actingAs($admin)->get('/admin-bgtk/monitoring')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('AdminBgtk/Monitoring')->has('summaries'));
    $this->actingAs($admin)->get('/admin-bgtk/monitoring?q=pelatihan&status=done')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('AdminBgtk/Monitoring')
            ->where('filters.q', 'pelatihan')
            ->where('filters.status', 'done'));
    $this->actingAs($admin)->get('/admin-bgtk/monitoring/export')->assertOk();
    expect(DB::table('audit_logs')->where('event', 'monitoring.exported')->exists())->toBeTrue();
    $monitoredActivity = DB::table('activities')->orderByDesc('id')->first();
    $this->actingAs($admin)->getJson('/admin-bgtk/monitoring/activities/'.$monitoredActivity->id)
        ->assertOk()
        ->assertJsonStructure(['activity' => ['id', 'title', 'status_category', 'applications'], 'participants']);
    $this->actingAs($admin)->get('/admin-bgtk/monitoring/activities/'.$monitoredActivity->id.'/pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect(DB::table('audit_logs')->where('event', 'monitoring.pdf_exported')->exists())->toBeTrue();
    $this->actingAs(rcUser('panitia.pj@sipk.test'))->get('/admin-bgtk/monitoring')->assertForbidden();
    $this->actingAs(rcUser('panitia.pj@sipk.test'))->get('/admin-bgtk/monitoring/activities/'.$monitoredActivity->id.'/pdf')->assertForbidden();

    // Announcement action audited
    $this->actingAs($admin)->post('/admin-bgtk/announcements', [
        'title' => 'Pengumuman Uji',
        'category' => 'Umum',
        'summary' => 'Ringkasan',
        'body' => 'Isi pengumuman',
        'status' => 'draft',
        'pinned' => false,
    ])->assertRedirect();
    expect(DB::table('audit_logs')->where('event', 'announcement.created')->exists())->toBeTrue();

    $this->actingAs($admin)->post('/admin-bgtk/announcements', [
        'title' => 'Kategori Bebas',
        'category' => 'Kategori Acak',
        'summary' => 'Ringkasan',
        'body' => 'Isi pengumuman',
        'status' => 'draft',
        'pinned' => false,
    ])->assertSessionHasErrors('category');
});

it('admin bgtk is read-only on finance and cannot run finance transitions', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = rcUser('admin.bgtk@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $this->actingAs($admin)->get('/kegiatan/'.$activity->id.'/keuangan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canManageFoundation', false));

    $this->actingAs($admin)->post('/kegiatan/'.$activity->id.'/keuangan/pagu', [
        'account_code' => 'X', 'description' => 'X', 'ceiling' => 1000,
    ])->assertForbidden();
    $claim = DB::table('financial_claims')->insertGetId([
        'activity_id' => $activity->id,
        'user_id' => rcUser('peserta@sipk.test')->id,
        'amount' => 1000, 'gross_amount' => 1000, 'tax_amount' => 20, 'net_amount' => 980,
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->actingAs($admin)->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claim, ['status' => 'verified'])->assertForbidden();
});

it('pimpinan dashboard is compact and report page supports filters and exports', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    $pimpinan = rcUser('pimpinan.kasubbag@sipk.test');

    $this->actingAs($pimpinan)->get('/pimpinan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Dashboard')
            ->has('stats')
            ->has('pendingActivities')
            ->has('pendingSelections')
            ->has('pendingEndorsements')
            ->has('regionBreakdown')
            ->has('levelBreakdown')
            ->has('rtlStats')
            ->has('macro')
            ->has('pendingTte')
            ->has('pendingDocumentReviews')
            ->missing('activityReports')
            ->missing('filters')
            ->missing('tteDocuments')
            ->missing('certificates'));

    $activity = Activity::where('status', 'open')->firstOrFail();
    $activity->update(['work_team' => 'Tim Kerja Uji']);

    $this->actingAs($pimpinan)->get('/pimpinan/monitoring?work_team=Tim+Kerja+Uji')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Monitoring')
            ->where('filters.work_team', 'Tim Kerja Uji')
            ->has('activities', 1)
            ->where('activities.0.id', $activity->id)
            ->where('activities.0.work_team', 'Tim Kerja Uji')
            ->has('filterOptions.work_teams')
            ->has('filterOptions.statuses'));

    $this->actingAs($pimpinan)->get('/pimpinan/persetujuan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Persetujuan')
            ->has('stats')
            ->has('pendingActivities')
            ->has('pendingSelections')
            ->has('pendingEndorsements')
            ->has('pendingTte')
            ->has('tteDocuments')
            ->has('tteModes')
            ->has('pendingDocumentReviews'));

    $this->actingAs($pimpinan)->get('/pimpinan/arsip')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Arsip')
            ->has('completedActivities')
            ->has('bundles')
            ->has('filterOptions.regions')
            ->has('filterOptions.levels'));

    $region = Activity::where('status', 'open')->value('region');
    $this->actingAs($pimpinan)->get('/pimpinan/laporan?region='.urlencode((string) $region))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Pimpinan/Laporan')
            ->where('filters.region', $region)
            ->where('stats.total_activities', Activity::where('region', $region)->count())
            ->has('activityReports')
            ->missing('regionBreakdown'));

    $this->actingAs($pimpinan)->get('/pimpinan/laporan/pratinjau?region='.urlencode((string) $region))
        ->assertOk()
        ->assertJsonPath('stats.total_activities', Activity::where('region', $region)->count())
        ->assertJsonStructure(['stats' => ['passed_participants', 'budget_ceiling'], 'activityReports']);

    $this->actingAs($pimpinan)->get('/pimpinan/laporan/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $this->actingAs($pimpinan)->get('/pimpinan/laporan/pdf')->assertOk();
    expect(DB::table('audit_logs')->where('event', 'pimpinan.report_exported')->count())->toBe(2);

    // Panitia tidak dapat membuka area pimpinan
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan')->assertForbidden();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan/laporan')->assertForbidden();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan/laporan/pratinjau')->assertForbidden();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan/monitoring')->assertForbidden();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan/arsip')->assertForbidden();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/pimpinan/persetujuan')->assertForbidden();
});

it('sums pimpinan budget absorption across all activities', function () {
    $this->seed(DatabaseSeeder::class);
    $pimpinan = rcUser('pimpinan.kasubbag@sipk.test');
    $existing = DB::table('budget_lines')
        ->selectRaw('COALESCE(SUM(ceiling),0) as ceiling, COALESCE(SUM(realized),0) as realized')
        ->first();

    $activities = Activity::factory()->count(2)->create(['fiscal_year' => 2025]);
    foreach ($activities as $index => $activity) {
        DB::table('budget_lines')->insert([
            'activity_id' => $activity->id,
            'account_code' => '524111',
            'description' => 'Uji serapan',
            'ceiling' => 10000000,
            'committed' => 0,
            'realized' => $index === 0 ? 1000000 : 2000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($pimpinan)->get('/pimpinan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('macro.budget_ceiling', (int) round((float) $existing->ceiling + 20000000))
            ->where('macro.budget_realized', (int) round((float) $existing->realized + 3000000)));
});

it('lists activity letters as JSON for the surat popup', function () {
    $this->seed(DatabaseSeeder::class);
    $ketua = rcUser('panitia.ketua@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $this->actingAs($ketua)->getJson("/kegiatan/{$activity->id}/surat")
        ->assertOk()
        ->assertJsonStructure(['documents']);
});

it('lets pimpinan preview and download pending TTE documents before signing', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    $pimpinan = rcUser('pimpinan.kasubbag@sipk.test');
    $ketua = rcUser('panitia.ketua@sipk.test');

    $activity = Activity::where('status', 'open')->firstOrFail();
    $peserta = rcUser('peserta@sipk.test');

    $insertDoc = fn (string $type, string $number) => DB::table('tte_documents')->insertGetId([
        'activity_id' => $activity->id,
        'user_id' => $peserta->id,
        'doc_type' => $type,
        'document_number' => $number,
        'verification_code' => 'VER-'.strtoupper(substr(md5($number), 0, 12)),
        'tte_status' => 'pending_tte',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $letterId = $insertDoc('surat_tugas', 'BGTK/UJI/SURAT/1');
    $certificateId = $insertDoc('sertifikat', 'BGTK/UJI/SERT/1');

    $this->actingAs($pimpinan)->get("/surat/{$letterId}/preview")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($pimpinan)->get("/surat/{$letterId}/unduh")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($pimpinan)->get("/sertifikat/{$certificateId}/pratinjau")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($pimpinan)->get("/sertifikat/{$certificateId}/unduh")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($ketua)->get("/surat/{$letterId}/unduh")->assertStatus(422);
    $this->actingAs($ketua)->get("/sertifikat/{$certificateId}/unduh")->assertStatus(422);
});

it('serves pimpinan monitoring detail panels and restricts them to leadership', function () {
    $this->seed(DatabaseSeeder::class);
    $pimpinan = rcUser('pimpinan.kasubbag@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/progres")
        ->assertOk()
        ->assertJsonStructure(['status_label', 'attendance', 'sessions', 'tte_pending', 'final_report_status_label']);
    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/sertifikat")
        ->assertOk()
        ->assertJsonStructure(['documents', 'modes']);
    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/tata-naskah")
        ->assertOk()
        ->assertJsonStructure(['documents', 'modes']);
    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/laporan-akhir")
        ->assertOk()
        ->assertJsonStructure(['status_label', 'can_approve']);
    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/spj")
        ->assertOk()
        ->assertJsonStructure(['spj_approved_at', 'nominative', 'documents', 'can_approve']);
    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/beban-staf")
        ->assertOk()
        ->assertJsonStructure(['members']);

    $this->actingAs($pimpinan)->getJson("/pimpinan/monitoring/{$activity->id}/detail/tidak-ada")->assertNotFound();
    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->getJson("/pimpinan/monitoring/{$activity->id}/detail/progres")->assertForbidden();
});

it('provides relevant charts on every role dashboard', function () {
    $this->seed(DatabaseSeeder::class);

    $this->actingAs(rcUser('pimpinan.kasubbag@sipk.test'))->get('/pimpinan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('regionBreakdown')->has('levelBreakdown')->has('rtlStats'));

    $this->actingAs(rcUser('admin.bgtk@sipk.test'))->get('/admin-bgtk')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('AdminBgtk/Dashboard')
            ->has('charts.activityStatus.labels')
            ->has('charts.applicantsByActivity.values')
            ->has('charts.levelBreakdown.labels'));

    $this->actingAs(rcUser('panitia.ketua@sipk.test'))->get('/panitia/ketua')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panitia/Ketua')
            ->has('charts.applicantsByActivity.labels')
            ->missing('charts.budgetAbsorption'));

    $this->actingAs(rcUser('fasilitator.1@sipk.test'))->get('/fasilitator')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Dashboard')
            ->has('stats.jp_year')
            ->has('upcoming_sessions'));

    $this->actingAs(rcUser('peserta@sipk.test'))->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard')
            ->has('charts.taskProgress.values', 2)
            ->has('charts.applicationStatus.labels'));
});

it('pimpinan certificate revoke and reissue work with reason and audit', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    $admin = rcUser('admin.bgtk@sipk.test');
    $pimpinan = rcUser('pimpinan.kasubbag@sipk.test');
    $app = Application::where('status', 'active_participant')->firstOrFail();

    $app->update(['status' => 'passed']);
    $app->activity->update(['graduation_finalized_at' => now(), 'graduation_finalized_by' => $pimpinan->id]);

    $this->actingAs($admin)->post('/sertifikat/'.$app->id.'/terbitkan')->assertRedirect();
    $doc = DB::table('tte_documents')->where('application_id', $app->id)->where('doc_type', 'sertifikat')->firstOrFail();

    $this->actingAs($pimpinan)->patch('/sertifikat/'.$doc->id.'/tandatangani', ['passphrase' => 'rahasia-tte-123'])->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $doc->id)->value('tte_status'))->toBe('signed');

    // Revoke requires reason
    $this->actingAs($pimpinan)->patch('/sertifikat/'.$doc->id.'/cabut', ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($pimpinan)->patch('/sertifikat/'.$doc->id.'/cabut', ['reason' => 'Kesalahan nama peserta'])->assertRedirect();
    expect(DB::table('tte_documents')->where('id', $doc->id)->value('tte_status'))->toBe('revoked');
    expect(DB::table('audit_logs')->where('event', 'certificate.revoked')->exists())->toBeTrue();

    // Reissue creates new official document
    $this->actingAs($pimpinan)
        ->post('/kegiatan/'.$app->activity_id.'/sertifikat/'.$doc->id.'/terbitkan-ulang', ['reason' => 'Perbaikan nama'])
        ->assertRedirect();
    expect(DB::table('tte_documents')->where('activity_id', $app->activity_id)->where('application_id', $app->id)->where('doc_type', 'sertifikat')->count())->toBe(2);
    expect(DB::table('audit_logs')->where('event', 'certificate.reissued')->exists())->toBeTrue();
});

it('enforces claim window, tariff cap, multi-route evidence, and reveal decryption without separation of duties', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    $peserta = rcUser('peserta@sipk.test');
    $keuangan = rcUser('panitia.keuangan@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    // Claim window closed rejects submission
    $activity->update(['claim_opens_at' => now()->addDay(), 'claim_closes_at' => now()->addDays(3)]);
    $this->actingAs($peserta)->post('/kegiatan/'.$activity->id.'/keuangan/klaim', ['amount' => 500000])->assertStatus(422);
    $activity->update(['claim_opens_at' => null, 'claim_closes_at' => null]);

    // Tariff cap from tariff_rates (Kota Bandung total 850k) rejects 900k
    $this->actingAs($peserta)->post('/kegiatan/'.$activity->id.'/keuangan/klaim', ['amount' => 900000])->assertStatus(422);

    // Routes amounts below claim amount rejected
    $this->actingAs($peserta)->post('/kegiatan/'.$activity->id.'/keuangan/klaim', [
        'amount' => 500000,
        'routes' => [['from' => 'Garut', 'to' => 'Bandung', 'amount' => 100000]],
    ])->assertSessionHasErrors('amount');

    // Valid claim
    $this->actingAs($peserta)->post('/kegiatan/'.$activity->id.'/keuangan/klaim', [
        'amount' => 500000,
        'routes' => [['from' => 'Garut', 'to' => 'Bandung', 'amount' => 500000]],
        'receipts' => [UploadedFile::fake()->create('tiket.pdf', 40, 'application/pdf')],
    ])->assertRedirect();
    $claim = DB::table('financial_claims')->where('activity_id', $activity->id)->latest('id')->firstOrFail();

    // Tanpa pemisahan tugas: panitia keuangan yang sama memverifikasi lalu menandai dibayar
    $this->actingAs($keuangan)->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claim->id, ['status' => 'verified'])->assertRedirect();
    expect(DB::table('financial_claims')->where('id', $claim->id)->value('status'))->toBe('verified');

    // Pembayaran tanpa bukti bayar ditolak
    $this->actingAs($keuangan)->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claim->id, ['status' => 'paid'])->assertStatus(422);
    DB::table('financial_claims')->where('id', $claim->id)->update(['payment_reference' => 'TRX-UJI-001']);
    $this->actingAs($keuangan)->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claim->id, ['status' => 'paid'])->assertRedirect();
    expect(DB::table('financial_claims')->where('id', $claim->id)->value('status'))->toBe('paid');

    // Klaim yang sudah lunas tidak bisa ditransisikan lagi
    $this->actingAs($keuangan)->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claim->id, ['status' => 'returned'])->assertStatus(422);

    // Reveal decrypts encrypted financial profile and writes audit
    $profile = FinancialProfile::updateOrCreate(['user_id' => $peserta->id], [
        'recipient_type' => 'peserta',
        'bank_name' => 'Bank Uji',
        'account_number_encrypted' => Crypt::encryptString('1234567890'),
        'account_number_masked' => '****7890',
        'account_holder' => 'Peserta Uji',
        'npwp_encrypted' => Crypt::encryptString('987654321'),
        'npwp_masked' => '****4321',
        'verification_status' => 'valid',
    ]);
    $response = $this->actingAs($keuangan)
        ->getJson('/kegiatan/'.$activity->id.'/keuangan/penerima/'.$profile->id.'/buka?reason=verifikasi')
        ->assertOk()
        ->assertJson(['account_number' => '1234567890', 'npwp' => '987654321']);
    expect($response->json('account_number'))->toBe('1234567890');
    expect(DB::table('audit_logs')->where('event', 'financial_profile.revealed')->exists())->toBeTrue();
});

it('super admin creates admin and operational accounts, filters them, configures security, integrations, audit, and recovery', function () {
    $this->seed(DatabaseSeeder::class);
    $superAdmin = rcUser('super.admin@sipk.test');

    // Legacy /super-admin/admins redirects to unified /super-admin/accounts?role=admin_bgtk
    $this->actingAs($superAdmin)->get('/super-admin/admins')
        ->assertRedirect('/super-admin/accounts?role=admin_bgtk');

    // Admin BGTK creation via unified accounts endpoint shows password once and audits
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts', ['name' => 'Admin Baru', 'email' => 'admin.baru@bgtk.test', 'roles' => ['admin_bgtk']])
        ->assertRedirect()
        ->assertSessionHas('generated_password');
    $created = User::where('email', 'admin.baru@bgtk.test')->firstOrFail();
    expect($created->must_change_password)->toBeTrue();
    expect($created->hasRole('admin_bgtk'))->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'admin_account.created')->exists())->toBeTrue();

    // Filters by role, status, and search query work on unified accounts page
    $this->actingAs($superAdmin)->get('/super-admin/accounts?role=admin_bgtk&status=active&q=admin.baru')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SuperAdmin/Accounts')
            ->has('users', 1)
            ->where('users.0.email', 'admin.baru@bgtk.test')
            ->where('filters.role', 'admin_bgtk')
            ->where('filters.status', 'active')
            ->where('filters.q', 'admin.baru'));

    $this->actingAs($superAdmin)->get('/super-admin/accounts?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SuperAdmin/Accounts')
            ->where('users', fn ($users) => collect($users)->every(fn ($u) => $u['is_active'] === false)));

    // Security settings persist to system_settings
    $this->actingAs($superAdmin)->post('/super-admin/security', [
        'enforce_2fa' => false,
        'two_factor_roles' => ['super_admin', 'admin_bgtk'],
        'password_min' => 14,
        'audit_retention_days' => 180,
        'session_lifetime_minutes' => 90,
    ])->assertRedirect();
    expect(SystemSettingService::get('password_min'))->toBe('14');
    expect(SystemSettingService::get('audit_retention_days'))->toBe('180');
    expect(SystemSettingService::getJson('two_factor_roles'))->toBe(['super_admin', 'admin_bgtk']);
    expect(DB::table('audit_logs')->where('event', 'super_admin.security_updated')->exists())->toBeTrue();

    // Integration status is read-only (connected when !manual_mode && credentials present)
    IntegrationSetting::updateOrCreate(['provider' => 'whatsapp'], [
        'manual_mode' => false,
        'credentials' => ['api_key' => 'rahasia-wa-123'],
    ]);
    IntegrationSetting::updateOrCreate(['provider' => 'dapodik'], [
        'manual_mode' => true,
        'credentials' => null,
    ]);

    $this->actingAs($superAdmin)->put('/super-admin/integrations/whatsapp', [
        'manual_mode' => true,
    ])->assertNotFound();
    $this->actingAs($superAdmin)->post('/super-admin/integrations/whatsapp/test')->assertNotFound();

    $this->actingAs($superAdmin)->get('/super-admin/integrations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SuperAdmin/Integrations')
            ->where('integrations', function ($items) {
                $wa = collect($items)->firstWhere('provider', 'whatsapp');
                $dapodik = collect($items)->firstWhere('provider', 'dapodik');

                return $wa['connected'] === true
                    && $dapodik['connected'] === false
                    && ! array_key_exists('credentials', $wa)
                    && ! array_key_exists('last_test_status', $wa);
            }));

    // Audit filters server-side with human-readable summary (no raw JSON/code) and export
    DB::table('audit_logs')->insert([
        ['user_id' => $superAdmin->id, 'event' => 'certificate.signed', 'ip_address' => '10.0.0.1', 'metadata' => '{"reason":"Terbit resmi"}', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)],
        ['user_id' => $created->id, 'event' => 'budget_line.updated', 'ip_address' => '10.0.0.2', 'metadata' => '{"y":2}', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->actingAs($superAdmin)->get('/super-admin/audit?event=certificate')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SuperAdmin/Audit')
            ->has('logs', 1)
            ->where('logs.0.event_label', 'Menandatangani sertifikat')
            ->where('logs.0.detail_items.0.label', 'Alasan')
            ->where('logs.0.detail_items.0.value', 'Terbit resmi')
            ->missing('logs.0.metadata')
            ->has('pagination')
            ->has('filters'));
    $this->actingAs($superAdmin)->get('/super-admin/audit/export?event=certificate')
        ->assertOk()
        ->assertSee('certificate.signed');
    expect(DB::table('audit_logs')->where('event', 'audit_logs.exported')->exists())->toBeTrue();

    // Delete single audit log and filtered/all audit logs
    $certLogId = DB::table('audit_logs')->where('event', 'certificate.signed')->value('id');
    $this->actingAs($superAdmin)->delete('/super-admin/audit/'.$certLogId)->assertRedirect();
    expect(DB::table('audit_logs')->where('id', $certLogId)->exists())->toBeFalse();

    $this->actingAs($superAdmin)->delete('/super-admin/audit?event=budget_line')->assertRedirect();
    expect(DB::table('audit_logs')->where('event', 'budget_line.updated')->exists())->toBeFalse();
    expect(DB::table('audit_logs')->where('event', 'audit_logs.exported')->exists())->toBeTrue();

    // Admin custom password reset + deletion guard via unified accounts endpoint
    $this->actingAs($superAdmin)
        ->post('/super-admin/accounts/'.$created->id.'/reset-password', [
            'password' => 'SandiAdminKustom1234!',
            'password_confirmation' => 'SandiAdminKustom1234!',
        ])
        ->assertRedirect()
        ->assertSessionMissing('generated_password');
    expect(Hash::check('SandiAdminKustom1234!', $created->fresh()->password))->toBeTrue();

    $deletableAdmin = User::factory()->create(['is_active' => true]);
    $deletableAdmin->roles()->create(['role' => 'admin_bgtk']);
    $this->actingAs($superAdmin)->delete('/super-admin/accounts/'.$deletableAdmin->id)->assertRedirect();
    expect(User::whereKey($deletableAdmin->id)->exists())->toBeFalse();

    // Account recovery resets 2FA, reactivates inactive user, and sets custom password
    $staff = rcUser('panitia.pj@sipk.test');
    $staff->forceFill(['is_active' => false, 'two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($superAdmin)->post('/super-admin/users/'.$staff->id.'/recover', [
        'password' => 'PulihAksesSandi1234!',
        'password_confirmation' => 'PulihAksesSandi1234!',
    ])
        ->assertRedirect()
        ->assertSessionMissing('generated_password');
    $staff->refresh();
    expect($staff->is_active)->toBeTrue();
    expect($staff->two_factor_secret)->toBeNull();
    expect($staff->two_factor_confirmed_at)->toBeNull();
    expect($staff->must_change_password)->toBeTrue();
    expect(Hash::check('PulihAksesSandi1234!', $staff->password))->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'super_admin.account_recovered')->exists())->toBeTrue();
});

it('writes notification channel logs and purges old audit logs safely', function () {
    $this->seed(DatabaseSeeder::class);
    $user = rcUser('peserta@sipk.test');

    IntegrationSetting::updateOrCreate(['provider' => 'whatsapp'], ['manual_mode' => false, 'credentials' => ['api_key' => 'x']]);
    app(NotificationDispatchService::class)->send([$user->id], null, 'test.notification', 'Judul', 'Isi');

    expect(DB::table('notifications')->where('user_id', $user->id)->where('type', 'test.notification')->exists())->toBeTrue();
    $logs = DB::table('notification_logs')->where('user_id', $user->id)->where('event', 'test.notification')->get();
    expect($logs->pluck('channel')->all())->toContain('in_app', 'whatsapp');
    expect($logs->firstWhere('channel', 'whatsapp')->status)->toBe('queued');

    $oldId = DB::table('audit_logs')->insertGetId([
        'user_id' => null, 'event' => 'old.event', 'metadata' => '{}',
        'created_at' => now()->subDays(400), 'updated_at' => now()->subDays(400),
    ]);
    $recentId = DB::table('audit_logs')->insertGetId([
        'user_id' => null, 'event' => 'recent.event', 'metadata' => '{}',
        'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
    ]);

    $this->artisan('audit:purge')->assertSuccessful();
    expect(DB::table('audit_logs')->where('id', $oldId)->exists())->toBeTrue();

    $this->artisan('audit:purge', ['--force' => true])->assertSuccessful();
    expect(DB::table('audit_logs')->where('id', $oldId)->exists())->toBeFalse();
    expect(DB::table('audit_logs')->where('id', $recentId)->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'audit_logs.purged')->exists())->toBeTrue();
});

it('attendance review stays view-only for facilitators while panitia validates with audits', function () {
    $this->seed(DatabaseSeeder::class);
    $fasilitator = rcUser('fasilitator.1@sipk.test');
    $outsider = rcUser('fasilitator.2@sipk.test');
    $ketua = rcUser('panitia.ketua@sipk.test');
    $anggota = rcUser('panitia.anggota@sipk.test');
    $peserta = rcUser('peserta@sipk.test');
    $record = DB::table('attendance_records')->where('user_id', $peserta->id)->orderBy('id')->firstOrFail();
    $session = DB::table('class_sessions')->where('id', $record->class_session_id)->firstOrFail();

    $this->actingAs($outsider)->get('/sesi/'.$session->id.'/presensi/review')->assertForbidden();

    $this->actingAs($fasilitator)->get('/sesi/'.$session->id.'/presensi/review')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Attendance/Review')
            ->has('records')
            ->where('canValidate', false)
            ->where('canCorrect', false));

    // Facilitator cannot validate or correct attendance
    $this->actingAs($fasilitator)->patch('/sesi/'.$session->id.'/presensi/'.$record->id, [
        'status' => 'rejected', 'reason' => 'Tidak sesuai daftar hadir', 'method' => 'validation',
    ])->assertForbidden();
    $this->actingAs($fasilitator)->post('/sesi/'.$session->id.'/presensi/manual', [
        'user_id' => $peserta->id, 'status' => 'present', 'reason' => 'Hadir fisik sesuai daftar hadir',
    ])->assertForbidden();

    // Ketua hanya memantau presensi (D84)
    $this->actingAs($ketua)->patch('/sesi/'.$session->id.'/presensi/'.$record->id, [
        'status' => 'rejected', 'reason' => 'Tidak sesuai daftar hadir', 'method' => 'validation',
    ])->assertForbidden();

    // Anggota panitia rejects with reason and audit
    $this->actingAs($anggota)->patch('/sesi/'.$session->id.'/presensi/'.$record->id, [
        'status' => 'rejected', 'reason' => 'Tidak sesuai daftar hadir', 'method' => 'validation',
    ])->assertRedirect();
    expect(DB::table('attendance_records')->where('id', $record->id)->value('validation_status'))->toBe('rejected');
    expect(DB::table('attendance_audits')->where('attendance_record_id', $record->id)->exists())->toBeTrue();

    // Anggota panitia manual correction with reason
    $this->actingAs($anggota)->post('/sesi/'.$session->id.'/presensi/manual', [
        'user_id' => $peserta->id, 'status' => 'present', 'reason' => 'Hadir fisik sesuai daftar hadir',
    ])->assertRedirect();
    expect(DB::table('attendance_records')->where('id', $record->id)->value('validation_status'))->toBe('validated');
    expect(DB::table('attendance_audits')->where('event', 'attendance.manual_corrected')->exists())->toBeTrue();
});
