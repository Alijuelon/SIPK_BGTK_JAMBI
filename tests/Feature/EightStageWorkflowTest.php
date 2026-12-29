<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function eightStageUser(string $role, array $attrs = []): User
{
    $user = User::factory()->create(array_merge([
        'is_active' => true,
        'otp_verified_at' => now(),
        'gtk_check_verified_at' => now(),
    ], $attrs));
    $user->roles()->create(['role' => $role]);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function eightStageActivityPayload(array $overrides = []): array
{
    $pj = eightStageUser('panitia');
    $ketua = eightStageUser('panitia');
    $anggota = eightStageUser('panitia');
    $keuangan = eightStageUser('panitia');

    return array_merge([
        'title' => 'Kegiatan Uji Delapan Tahap',
        'type' => 'Pelatihan',
        'mode' => 'Luring',
        'description' => 'Kegiatan untuk menguji kelengkapan alur delapan tahap.',
        'location' => 'Aula BGTK',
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
            ['name' => 'Surat Tugas', 'required' => true, 'notes' => ''],
        ],
        'committee' => [
            ['user_id' => $pj->id, 'position' => 'pj'],
            ['user_id' => $ketua->id, 'position' => 'ketua'],
            ['user_id' => $anggota->id, 'position' => 'anggota'],
            ['user_id' => $keuangan->id, 'position' => 'keuangan'],
        ],
    ], $overrides);
}

it('requires fiscal year and MAK on submit and gates pimpinan approval on validated budget', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $kasubbag = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();

    // Kegiatan tanpa tahun anggaran & kode MAK tidak dapat diajukan.
    $this->actingAs($admin)
        ->post('/admin-bgtk/activities', eightStageActivityPayload())
        ->assertRedirect('/admin-bgtk/activities');

    $draft = Activity::where('title', 'Kegiatan Uji Delapan Tahap')->firstOrFail();
    expect($draft->fiscal_year)->toBeNull();
    expect($draft->mak_code)->toBeNull();

    $this->actingAs($admin)->post("/admin-bgtk/activities/{$draft->id}/submit")
        ->assertSessionHasErrors(['fiscal_year', 'mak_code']);

    // Kegiatan pending_approval: validasi pagu wajib sebelum persetujuan pimpinan.
    $pending = Activity::where('status', 'pending_approval')->firstOrFail();

    DB::table('activity_documents')->insert([
        'activity_id' => $pending->id, 'category' => 'kak', 'title' => 'KAK Uji',
        'path' => 'kak.pdf', 'original_name' => 'kak.pdf', 'size' => 0,
        'review_status' => 'approved',
        'reviewed_by' => DB::table('activity_committees')->where('activity_id', $pending->id)->where('position', 'pj')->value('user_id'),
        'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)->post("/kegiatan/{$pending->id}/validasi-anggaran")->assertSessionHasErrors('budget');

    DB::table('budget_lines')->insert([
        'activity_id' => $pending->id,
        'account_code' => '013.01.01.1234',
        'description' => 'Pagu kegiatan',
        'ceiling' => 500000000,
        'committed' => 0,
        'realized' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Tanpa tarif untuk wilayah kegiatan, validasi pagu ditolak.
    $this->actingAs($keuangan)->post("/kegiatan/{$pending->id}/validasi-anggaran")
        ->assertSessionHasErrors('budget');

    foreach (['uang_harian', 'transport', 'akomodasi'] as $component) {
        DB::table('tariff_rates')->insert([
            'component_type' => $component,
            'region_scope' => $pending->region,
            'unit' => 'OH',
            'amount' => 150000,
            'effective_from' => now()->subYear()->toDateString(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($keuangan)->post("/kegiatan/{$pending->id}/validasi-anggaran")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $pending->refresh();
    expect($pending->budget_validated_at)->not->toBeNull();
    expect($pending->budget_validated_by)->toBe($keuangan->id);
    expect(DB::table('audit_logs')->where('event', 'activity.budget_validated')->where('metadata', 'like', '%'.$pending->id.'%')->exists())->toBeTrue();

    $this->actingAs($kasubbag)
        ->post("/approval/activities/{$pending->id}/approve", ['passphrase' => 'rahasia123'])
        ->assertRedirect();

    expect($pending->fresh()->approval_status)->toBe('approved');
});

it('enforces invitation-only registration with personal and quota invitations', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $activity->update(['registration_mode' => 'invitation']);

    $invited = eightStageUser('peserta', ['email' => 'diundang@example.test']);
    $quotaUser = eightStageUser('peserta', ['email' => 'kuota@example.test']);
    $blocked = eightStageUser('peserta', ['email' => 'tanpa-undangan@example.test']);

    // Tanpa undangan diarahkan ke gate kode undangan.
    $this->actingAs($blocked)->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component('Applications/InvitationGate'));

    // Peserta tidak boleh mengelola undangan.
    $this->actingAs($blocked)
        ->post("/kegiatan/{$activity->id}/undangan", ['name' => 'X', 'email' => 'x@example.test'])
        ->assertForbidden();

    // Undangan melebihi kuota ditolak.
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/undangan", ['name' => 'Dinas', 'quota' => (int) $activity->quota + 1])
        ->assertStatus(422);

    // Undangan personal by-name.
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/undangan", [
            'name' => 'Peserta Diundang',
            'email' => 'diundang@example.test',
            'institution' => 'SDN 01',
        ])
        ->assertRedirect();

    $this->actingAs($invited)->get("/kegiatan/{$activity->id}/daftar")->assertOk();
    $row = DB::table('activity_invitations')->where('activity_id', $activity->id)->where('email', 'diundang@example.test')->first();
    expect($row->status)->toBe('used');
    expect($row->used_at)->not->toBeNull();

    // Undangan kuota Dinas tanpa email/identitas.
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/undangan", [
            'name' => 'Kuota Dinas Pendidikan',
            'institution' => 'Dinas Pendidikan',
            'quota' => 1,
        ])
        ->assertRedirect();

    $quotaRow = DB::table('activity_invitations')->where('activity_id', $activity->id)->where('identifier', 'KUOTA-DINAS')->first();
    expect($quotaRow)->not->toBeNull();
    expect((int) $quotaRow->quota)->toBe(1);

    $this->actingAs($quotaUser)->get("/kegiatan/{$activity->id}/daftar")->assertOk();
    expect((int) DB::table('activity_invitations')->where('id', $quotaRow->id)->value('used_count'))->toBe(1);
    expect(DB::table('activity_invitations')->where('id', $quotaRow->id)->value('status'))->toBe('used');

    // Kuota penuh: peserta lain tanpa undangan kembali ke gate kode undangan.
    $this->actingAs($blocked)->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component('Applications/InvitationGate'));
    expect(DB::table('audit_logs')->where('event', 'activity_invitation.created')->exists())->toBeTrue();
});

it('locks the final participant list and blocks participant changes until unlocked', function () {
    $this->seed(DatabaseSeeder::class);

    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $anggota = User::where('email', 'panitia.anggota@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    // Bersihkan status yang belum direview agar daftar final bisa dikunci.
    DB::table('applications')
        ->where('activity_id', $activity->id)
        ->whereIn('status', ['submitted', 'under_review', 'needs_revision'])
        ->update(['status' => 'rejected', 'updated_at' => now()]);

    $application = Application::where('activity_id', $activity->id)->where('user_id', $peserta->id)->firstOrFail();

    $this->actingAs($anggota)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertForbidden();

    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertRedirect();
    expect($activity->fresh()->participants_locked_at)->not->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'activity.participants_locked')->exists())->toBeTrue();

    // Prop lockedAt tampil di halaman peserta.
    $this->actingAs($ketua)
        ->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Participants/Index')
            ->where('lockedAt', fn ($value) => $value !== null)
            ->where('canLock', true));

    // Kunci ganda ditolak.
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertStatus(422);
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/buka-kunci-peserta", ['reason' => 'Coba buka'])->assertForbidden();

    // Perubahan saat terkunci ditolak.
    $this->actingAs($ketua)
        ->post("/panitia/pendaftaran/{$application->id}/mundur", ['reason' => 'Alasan mendesak'])
        ->assertStatus(422);

    $this->actingAs($anggota)
        ->post("/panitia/pendaftaran/{$application->id}/review", ['status' => 'valid'])
        ->assertStatus(422);

    // Buka kunci wajib beralasan.
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/buka-kunci-peserta", ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/buka-kunci-peserta", ['reason' => 'Ada peserta pengganti'])
        ->assertRedirect();

    expect($activity->fresh()->participants_locked_at)->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'activity.participants_unlocked')->exists())->toBeTrue();
});

it('stores validated online meeting links on sessions', function () {
    $this->seed(DatabaseSeeder::class);

    $anggota = User::where('email', 'panitia.anggota@sipk.test')->firstOrFail();
    $fasilitator = User::where('email', 'fasilitator.2@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    $session = DB::table('class_sessions')
        ->where('activity_id', $activity->id)
        ->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('attendance_records')->whereColumn('attendance_records.class_session_id', 'class_sessions.id');
        })
        ->first();
    expect($session)->not->toBeNull();

    DB::table('session_facilitators')->updateOrInsert(
        ['class_session_id' => $session->id, 'user_id' => $fasilitator->id],
        ['created_at' => now(), 'updated_at' => now()],
    );

    $payload = [
        'title' => $session->title,
        'activity_class_id' => $session->activity_class_id,
        'facilitator_id' => $fasilitator->id,
        'date' => Carbon::parse($session->starts_at)->toDateString(),
        'starts_at' => Carbon::parse($session->starts_at)->format('H:i'),
        'ends_at' => Carbon::parse($session->ends_at)->format('H:i'),
        'total_jp' => (int) $session->total_jp,
    ];

    // URL tidak valid ditolak.
    $this->actingAs($anggota)
        ->patch("/panitia/jadwal-sesi/{$session->id}", array_merge($payload, ['meeting_url' => 'bukan-url']))
        ->assertSessionHasErrors('meeting_url');

    $this->actingAs($anggota)
        ->patch("/panitia/jadwal-sesi/{$session->id}", array_merge($payload, ['meeting_url' => 'https://meet.example.test/abc-defg']))
        ->assertRedirect();

    expect(DB::table('class_sessions')->where('id', $session->id)->value('meeting_url'))->toBe('https://meet.example.test/abc-defg');
});

it('generates official document formats and stores SINDE numbers', function () {
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $application = Application::where('activity_id', $activity->id)->where('user_id', $peserta->id)->firstOrFail();

    // Rubrik penilaian baku untuk panitia.
    $response = $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/format/rubrik_penilaian");
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');

    // Format biodata peserta SPJ.
    $biodata = $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/format/biodata_peserta?application={$application->id}");
    $biodata->assertOk();
    expect($biodata->headers->get('content-type'))->toContain('application/pdf');

    // Peserta tidak boleh mengunduh format internal.
    $this->actingAs($peserta)->get("/kegiatan/{$activity->id}/format/rubrik_penilaian")->assertForbidden();

    // Surat resmi menyimpan nomor SINDE.
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'surat_tugas',
            'user_id' => $peserta->id,
            'sinde_number' => 'SINDE/123/2026',
        ])
        ->assertRedirect();

    $doc = DB::table('tte_documents')->where('activity_id', $activity->id)->latest('id')->first();
    expect($doc)->not->toBeNull();
    expect($doc->sinde_number)->toBe('SINDE/123/2026');

    // Tanpa input SINDE, jatuh ke referensi kegiatan.
    $activity->update(['sinde_reference' => 'SINDE-KEG-REF']);
    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'surat_tugas',
            'user_id' => $peserta->id,
        ])
        ->assertRedirect();

    expect(DB::table('tte_documents')->where('activity_id', $activity->id)->latest('id')->value('sinde_number'))->toBe('SINDE-KEG-REF');
    expect(DB::table('audit_logs')->where('event', 'official_document.format_downloaded')->exists())->toBeTrue();
});

it('gates certificate download on final survey and produces berita acara kelulusan', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $open = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    // Berita acara kelulusan untuk kegiatan yang sudah difinalisasi.
    $completed = Activity::where('code', 'KEG-2026-006')->firstOrFail();
    $ba = $this->actingAs($ketua)->get("/kegiatan/{$completed->id}/kelulusan/berita-acara");
    $ba->assertOk();
    expect($ba->headers->get('content-type'))->toContain('application/pdf');
    expect(DB::table('audit_logs')->where('event', 'graduation.berita_acara_downloaded')->exists())->toBeTrue();

    $this->actingAs($peserta)->get("/kegiatan/{$completed->id}/kelulusan/berita-acara")->assertForbidden();

    // Sertifikat kegiatan terbuka dengan survei aktif.
    $surveyIds = DB::table('assessments')
        ->where('activity_id', $open->id)
        ->where('type', 'survey')
        ->where('status', '!=', 'draft')
        ->pluck('id');

    Storage::disk('private')->put("certificates/test-{$open->id}.pdf", '%PDF-1.4 test');
    $docId = DB::table('tte_documents')->insertGetId([
        'activity_id' => $open->id,
        'user_id' => $peserta->id,
        'recipient_type' => 'peserta',
        'source_type' => 'graduation',
        'source_id' => 0,
        'doc_type' => 'sertifikat',
        'document_number' => 'CERT-'.$open->id.'-1',
        'verification_code' => str_repeat('a', 40),
        'verification_url' => url('/sertifikat/verifikasi/'.str_repeat('a', 40)),
        'payload' => '{}',
        'draft_values' => '{}',
        'tte_status' => 'signed',
        'render_status' => 'ready',
        'file_path' => "certificates/test-{$open->id}.pdf",
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($peserta)->get("/sertifikat/{$docId}/unduh")->assertStatus(422);

    if ($surveyIds->isNotEmpty()) {
        DB::table('survey_completions')->insert([
            'assessment_id' => $surveyIds->first(),
            'activity_id' => $open->id,
            'user_id' => $peserta->id,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->actingAs($peserta)->get("/sertifikat/{$docId}/unduh")->assertOk();
});

it('builds nominative list, approval chain, spj bundle, sakti export, and official templates', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    // Buat daftar nominatif dari peserta final dan tarif aktif.
    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertRedirect("/kegiatan/{$activity->id}/keuangan/nominatif");

    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
    expect($list)->not->toBeNull();
    expect($list->status)->toBe('draft');
    expect((float) $list->total_gross)->toBeGreaterThan(0);
    expect((float) $list->total_tax)->toBeGreaterThan(0);
    expect((float) $list->total_net)->toBe(round((float) $list->total_gross - (float) $list->total_tax, 2));

    $items = DB::table('nominative_items')->where('list_id', $list->id)->get();
    expect($items->where('recipient_type', 'peserta')->count())->toBe(1);
    expect($items->where('recipient_type', 'fasilitator')->count())->toBe(3);
    expect($items->where('recipient_type', 'fasilitator')->pluck('user_id')->all())->not->toContain($keuangan->id);
    expect((float) $items->where('recipient_type', 'fasilitator')->sum('gross_amount'))->toBeGreaterThan(0);
    expect($items->first()->components)->not->toBeEmpty();

    // Transisi tidak boleh dilompati / salah posisi.
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])
        ->assertStatus(422);
    $this->actingAs($ketua)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])
        ->assertForbidden();

    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])->assertRedirect();

    // Bukti bayar wajib sebelum lunas.
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])->assertStatus(422);

    DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => 'TRF-TEST-001']);
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])->assertRedirect();

    $paid = DB::table('nominative_lists')->where('id', $list->id)->first();
    expect($paid->status)->toBe('paid');
    expect($paid->locked_at)->not->toBeNull();
    expect(DB::table('nominative_items')->where('list_id', $list->id)->where('status', '!=', 'paid')->count())->toBe(0);

    // Daftar yang sudah dibayar tidak dapat dibuat ulang.
    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/keuangan/nominatif")->assertStatus(409);

    foreach (['spd', 'kuitansi', 'daftar_hadir'] as $format) {
        $doc = $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/dokumen/{$format}");
        $doc->assertOk();
        expect($doc->headers->get('content-type'))->toContain('application/pdf');
    }

    $sakti = $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan/nominatif/export-sakti");
    $sakti->assertOk();
    expect($sakti->headers->get('content-type'))->toContain('text/csv');
    expect($sakti->getContent())->toContain('kode_mak')->toContain('Peserta Aktif')->toContain('Fasilitator Utama');

    $bundle = $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan/spj/bundel");
    $bundle->assertOk();
    expect(Storage::disk('private')->exists("spj/{$activity->id}/spj-{$activity->id}.zip"))->toBeTrue();

    $zip = new ZipArchive;
    $zip->open(Storage::disk('private')->path("spj/{$activity->id}/spj-{$activity->id}.zip"));
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    $zip->close();
    expect($entries)->toContain('manifest.json')
        ->toContain('spd.pdf')
        ->toContain('kuitansi.pdf')
        ->toContain('daftar_hadir.pdf')
        ->toContain('nominatif.pdf');
    expect(DB::table('audit_logs')->where('event', 'nominative.generated')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'nominative.transitioned')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'nominative.sakti_exported')->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'spj.bundle_downloaded')->exists())->toBeTrue();
});

it('archives completed activities with final report and archive bundle', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $ketua = User::where('email', 'panitia.ketua@sipk.test')->firstOrFail();
    $completed = Activity::where('code', 'KEG-2026-006')->firstOrFail();
    $open = Activity::where('code', 'KEG-2026-001')->firstOrFail();

    // Tidak boleh arsip dari status selain completed.
    $this->actingAs($ketua)
        ->patch("/kegiatan/{$open->id}/status", ['status' => 'archived'])
        ->assertStatus(422);

    // Panitia anggota tidak berwenang mengubah status.
    $anggota = User::where('email', 'panitia.anggota@sipk.test')->firstOrFail();
    $this->actingAs($anggota)
        ->patch("/kegiatan/{$completed->id}/status", ['status' => 'archived'])
        ->assertForbidden();

    // F3/F4: arsip wajib setelah laporan akhir disahkan Pimpinan.
    $pimpinan = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
    $this->actingAs($ketua)
        ->patch("/kegiatan/{$completed->id}/status", ['status' => 'archived'])
        ->assertStatus(422);
    $pj = User::where('email', 'panitia.pj@sipk.test')->firstOrFail();
    $this->actingAs($ketua)
        ->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")
        ->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('submitted');
    $this->actingAs($pj)
        ->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")
        ->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('internally_approved');
    $this->actingAs($pimpinan)
        ->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")
        ->assertRedirect();
    expect($completed->fresh()->final_report_approved_at)->not->toBeNull();

    $this->actingAs($ketua)
        ->patch("/kegiatan/{$completed->id}/status", ['status' => 'archived'])
        ->assertRedirect();

    $archived = $completed->fresh();
    expect($archived->status)->toBe('archived');
    expect($archived->archived_at)->not->toBeNull();
    expect($archived->archived_by)->toBe($ketua->id);
    expect($archived->final_report_path)->not->toBeNull();
    expect(Storage::disk('private')->exists((string) $archived->final_report_path))->toBeTrue();

    $bundle = DB::table('archive_bundles')->where('activity_id', $completed->id)->latest('id')->first();
    expect($bundle)->not->toBeNull();
    expect($bundle->checksum)->toHaveLength(64);
    expect($bundle->document_number)->toStartWith('ARSIP/');
    expect(Storage::disk('private')->exists($bundle->file_path))->toBeTrue();

    // Laporan akhir dapat diunduh panitia.
    $this->actingAs($ketua)->get("/kegiatan/{$completed->id}/laporan-akhir")->assertOk();

    expect(DB::table('audit_logs')->where('event', 'activity.status_changed')->where('after_values', 'like', '%archived%')->exists())->toBeTrue();
});
