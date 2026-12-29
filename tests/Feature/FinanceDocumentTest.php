<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\FinanceDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('renders official spj templates for spd, kuitansi, daftar hadir, and nominatif', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertRedirect("/kegiatan/{$activity->id}/keuangan/nominatif");

    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();
    $items = DB::table('nominative_items')->where('list_id', $list->id)->get();
    $service = app(FinanceDocumentService::class);

    $spd = $service->render('spd', $activity, $list, $items);
    expect($spd)
        ->toContain('KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH')
        ->toContain('BALAI GURU DAN TENAGA KEPENDIDIKAN PROVINSI')
        ->toContain('SURAT PERJALANAN DINAS (SPD)')
        ->toContain('LEMBAR II')
        ->toContain('PENGESAHAN TIBA / BERANGKAT')
        ->toContain('Surat Tugas Nomor')
        ->toContain('PERHATIAN:')
        ->toContain('B7.');

    $kuitansi = $service->render('kuitansi', $activity, $list, $items);
    expect($kuitansi)
        ->toContain('KUITANSI / BUKTI PEMBAYARAN')
        ->toContain('RINCIAN BIAYA PERJALANAN DINAS')
        ->toContain('PERHITUNGAN SPD RAMPUNG')
        ->toContain('Terbilang')
        ->toContain('rupiah')
        ->toContain('Lunas dibayar tanggal');

    $hadir = $service->render('daftar_hadir', $activity, $list, $items);
    expect($hadir)
        ->toContain('DAFTAR HADIR PESERTA')
        ->toContain('Nama Lengkap &amp; Gelar')
        ->toContain('Instansi / Asal Kab/Kota')
        ->toContain('Ketua Panitia / Penanggung Jawab Kegiatan');

    $nominatif = $service->render('nominatif', $activity, $list, $items);
    expect($nominatif)
        ->toContain('DAFTAR NOMINATIF PENERIMAAN')
        ->toContain('JUMLAH TOTAL')
        ->toContain('Potongan PPh (Rp)')
        ->toContain('No. Rekening &amp; Nama Bank')
        ->toContain('Setuju dibayar');
});

it('serves the nominative document formats as pdf and rejects unknown formats', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertRedirect();

    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    foreach (['spd', 'kuitansi', 'daftar_hadir', 'nominatif'] as $format) {
        $response = $this->actingAs($keuangan)
            ->get("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/dokumen/{$format}");
        $response->assertOk();
        expect($response->headers->get('content-type'))->toContain('application/pdf');
    }

    $this->actingAs($keuangan)
        ->get("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/dokumen/unknown")
        ->assertNotFound();
});

it('stores the transfer date with nominative payment evidence', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();

    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/keuangan/nominatif")->assertRedirect();
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/bukti-bayar", [
            'payment_reference' => 'SP2D-TEST-001',
            'transfer_date' => '2026-12-29',
        ])
        ->assertRedirect();

    expect(DB::table('nominative_lists')->where('id', $list->id)->value('transfer_date'))
        ->toBe('2026-12-29');
});

it('lets assigned finance verify a participant document and rejects other activities', function () {
    $this->seed(DatabaseSeeder::class);
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $applicationId = DB::table('applications')->where('activity_id', $activity->id)->value('id');
    $documentId = DB::table('application_documents')->insertGetId([
        'application_id' => $applicationId,
        'type' => 'Surat Tugas',
        'path' => 'applications/test.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'sha256' => str_repeat('a', 64),
        'status' => 'uploaded',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/dokumen/{$documentId}/verifikasi", [
            'status' => 'needs_revision',
            'note' => 'Lampirkan SPD yang terbaca.',
        ])
        ->assertRedirect();

    expect(DB::table('application_documents')->where('id', $documentId)->value('review_note'))
        ->toBe('Lampirkan SPD yang terbaca.');
    $this->actingAs($keuangan)
        ->get("/pendaftaran/{$applicationId}/dokumen/{$documentId}")
        ->assertForbidden();

    $otherActivityId = Activity::where('id', '!=', $activity->id)->value('id');
    if ($otherActivityId) {
        $this->actingAs($keuangan)
            ->patch("/kegiatan/{$otherActivityId}/keuangan/dokumen/{$documentId}/verifikasi", [
                'status' => 'valid',
            ])
            ->assertNotFound();
    }
});

it('requires a transfer date before recording nominative payment proof', function () {
    $this->seed(DatabaseSeeder::class);
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/keuangan/nominatif")->assertRedirect();
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}/bukti-bayar", [
            'payment_reference' => 'SP2D-TEST-002',
        ])
        ->assertSessionHasErrors('transfer_date');
});

it('shows saved participant document review in the finance activity payload', function () {
    $this->seed(DatabaseSeeder::class);
    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $applicationId = DB::table('applications')->where('activity_id', $activity->id)->value('id');
    $documentId = DB::table('application_documents')->insertGetId([
        'application_id' => $applicationId,
        'type' => 'Surat Tugas',
        'path' => 'applications/test.pdf',
        'mime' => 'application/pdf',
        'size' => 12,
        'sha256' => str_repeat('b', 64),
        'status' => 'needs_revision',
        'verification_status' => 'needs_revision',
        'review_note' => 'Lampirkan SPD yang terbaca.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan")
        ->assertInertia(fn ($page) => $page
            ->component('Finance/Index')
            ->where('participantDocuments', fn ($documents) => collect($documents)->contains(
                fn ($document) => $document['id'] === $documentId
                    && $document['review_note'] === 'Lampirkan SPD yang terbaca.'
                    && $document['verification_status'] === 'needs_revision',
            )));
});
