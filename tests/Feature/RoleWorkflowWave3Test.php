<?php

use App\Models\Activity;
use App\Models\FinancialProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function w3User(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

function w3SignedDocument(Activity $activity, User $recipient, string $number = 'SURAT/UJI/2026', string $status = 'signed'): int
{
    return DB::table('tte_documents')->insertGetId([
        'activity_id' => $activity->id,
        'user_id' => $recipient->id,
        'doc_type' => 'surat_tugas',
        'document_number' => $number,
        'verification_code' => 'VER-'.strtoupper(substr(md5($number), 0, 12)),
        'tte_status' => $status,
        'file_path' => 'tte/'.$number.'.pdf',
        'signed_at' => $status === 'signed' ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('peserta views and downloads own signed letters and personal SPD', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $peserta = w3User('peserta@sipk.test');
    $other = w3User('panitia.anggota@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    Storage::disk('private')->put('tte/SURAT-UJI.pdf', '%PDF-1.4 surat');
    $ownDoc = w3SignedDocument($activity, $peserta, 'SURAT-UJI');
    $otherDoc = w3SignedDocument($activity, $other, 'SURAT-LAIN');

    $this->actingAs($peserta)->get('/surat-saya')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OfficialDocuments/Mine')
            ->where('documents.0.id', $ownDoc)
            ->where('documents', fn ($rows) => collect($rows)->count() === 1));

    $this->actingAs($peserta)->get('/surat/'.$ownDoc.'/unduh')->assertOk();
    $this->actingAs($peserta)->get('/surat/'.$ownDoc.'/preview')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    // Dokumen milik orang lain tidak dapat diunduh atau dipratinjau peserta.
    $this->actingAs($peserta)->get('/surat/'.$otherDoc.'/unduh')->assertForbidden();
    $this->actingAs($peserta)->get('/surat/'.$otherDoc.'/preview')->assertForbidden();

    // SPD pribadi dari daftar nominatif kegiatan.
    $listId = DB::table('nominative_lists')->insertGetId([
        'activity_id' => $activity->id,
        'created_by' => w3User('admin.bgtk@sipk.test')->id,
        'status' => 'verified',
        'total_gross' => 500000,
        'total_tax' => 0,
        'total_net' => 500000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('nominative_items')->insert([
        'list_id' => $listId,
        'user_id' => $peserta->id,
        'recipient_type' => 'peserta',
        'name' => $peserta->name,
        'components' => json_encode([['name' => 'Uang harian', 'amount' => 500000]]),
        'tax_pct' => 0,
        'gross_amount' => 500000,
        'tax_amount' => 0,
        'net_amount' => 500000,
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($peserta)->get('/surat-saya')
        ->assertInertia(fn (Assert $page) => $page->has('spdItems', 1));

    $this->actingAs($peserta)->get('/kegiatan/'.$activity->id.'/spd-saya')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($other)->get('/kegiatan/'.$activity->id.'/spd-saya')->assertForbidden();
});

it('admin bgtk registers SINDE number and signed PDF for a TTE document', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $operator = w3User('admin.bgtk@sipk.test');
    $peserta = w3User('peserta@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $draftDoc = w3SignedDocument($activity, $peserta, 'SURAT-DRAFT', 'draft');
    $signedDoc = w3SignedDocument($activity, $peserta, 'SURAT-SIGNED', 'signed');

    $this->actingAs($operator)
        ->post('/surat/'.$draftDoc.'/registrasi-sinde', ['sinde_number' => 'SINDE-DRAFT'])
        ->assertStatus(422);

    $this->actingAs($peserta)
        ->post('/surat/'.$signedDoc.'/registrasi-sinde', ['sinde_number' => 'SINDE-1'])
        ->assertForbidden();

    $this->actingAs($operator)->post('/surat/'.$signedDoc.'/registrasi-sinde', [
        'sinde_number' => 'SINDE-2026-001',
        'file' => UploadedFile::fake()->create('sinde.pdf', 60, 'application/pdf'),
    ])->assertRedirect();

    $doc = DB::table('tte_documents')->where('id', $signedDoc)->first();
    expect($doc->sinde_number)->toBe('SINDE-2026-001');
    expect($doc->sinde_registered_at)->not->toBeNull();
    expect($doc->sinde_file_path)->not->toBeNull();
    expect(Storage::disk('private')->exists($doc->sinde_file_path))->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'official_document.sinde_registered')->exists())->toBeTrue();
});

it('panitia uploads a final report draft and submission uses the uploaded file', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);
    $ketua = w3User('panitia.ketua@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();
    $activity->update(['status' => 'ongoing']);

    $this->actingAs($ketua)->post('/kegiatan/'.$activity->id.'/laporan-akhir/unggah', [
        'file' => UploadedFile::fake()->create('laporan-akhir.pdf', 120, 'application/pdf'),
        'note' => 'Draf manual',
    ])->assertRedirect();

    $activity->refresh();
    $uploaded = $activity->final_report_path;
    expect($uploaded)->not->toBeNull();
    expect(Storage::disk('private')->exists($uploaded))->toBeTrue();
    expect($activity->final_report_status)->toBe('draft');
    expect(DB::table('audit_logs')->where('event', 'activity.final_report_uploaded')->exists())->toBeTrue();

    $this->actingAs($ketua)->post('/kegiatan/'.$activity->id.'/laporan-akhir/ajukan')->assertRedirect();
    $activity->refresh();
    expect($activity->final_report_status)->toBe('submitted');
    expect($activity->final_report_path)->toBe($uploaded);

    // Sudah diajukan → unggah ulang ditolak.
    $this->actingAs($ketua)->post('/kegiatan/'.$activity->id.'/laporan-akhir/unggah', [
        'file' => UploadedFile::fake()->create('laporan-akhir-2.pdf', 60, 'application/pdf'),
    ])->assertStatus(422);
});

it('keuangan verifies claim receipts per item and blocks claim verification on invalid receipts', function () {
    $this->seed(DatabaseSeeder::class);
    $keuangan = w3User('panitia.keuangan@sipk.test');
    $peserta = w3User('peserta@sipk.test');
    $activity = Activity::where('status', 'open')->firstOrFail();

    $claimId = DB::table('financial_claims')->insertGetId([
        'activity_id' => $activity->id,
        'user_id' => $peserta->id,
        'amount' => 500000,
        'gross_amount' => 500000,
        'tax_amount' => 0,
        'net_amount' => 500000,
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $receiptId = DB::table('financial_claim_receipts')->insertGetId([
        'claim_id' => $claimId,
        'route_index' => 0,
        'route_from' => 'Garut',
        'route_to' => 'Bandung',
        'amount' => 500000,
        'path' => 'claims/bukti.pdf',
        'original_name' => 'bukti.pdf',
        'mime' => 'application/pdf',
        'size' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)->patch(
        '/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claimId.'/bukti/'.$receiptId.'/verifikasi',
        ['status' => 'kurang_bukti', 'note' => 'Tiket belum terbaca'],
    )->assertRedirect();

    $receipt = DB::table('financial_claim_receipts')->where('id', $receiptId)->first();
    expect($receipt->verification_status)->toBe('kurang_bukti');
    expect($receipt->verification_note)->toBe('Tiket belum terbaca');
    expect($receipt->verified_by)->toBe($keuangan->id);
    expect(DB::table('audit_logs')->where('event', 'claim.receipt_verified')->exists())->toBeTrue();

    // Verifikasi klaim diblokir bila masih ada bukti kurang_bukti/ditolak.
    $this->actingAs($keuangan)
        ->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claimId, ['status' => 'verified'])
        ->assertStatus(422);

    // Setelah bukti dinyatakan valid, verifikasi klaim berhasil.
    $this->actingAs($keuangan)->patch(
        '/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claimId.'/bukti/'.$receiptId.'/verifikasi',
        ['status' => 'valid'],
    )->assertRedirect();
    expect(DB::table('financial_claim_receipts')->where('id', $receiptId)->value('verification_status'))->toBe('valid');

    $this->actingAs($keuangan)
        ->patch('/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claimId, ['status' => 'verified'])
        ->assertRedirect();
    expect(DB::table('financial_claims')->where('id', $claimId)->value('status'))->toBe('verified');

    // Peserta tidak dapat memverifikasi bukti.
    $this->actingAs($peserta)->patch(
        '/kegiatan/'.$activity->id.'/keuangan/klaim/'.$claimId.'/bukti/'.$receiptId.'/verifikasi',
        ['status' => 'ditolak'],
    )->assertForbidden();
});

it('fasilitator saves payment profile encrypted and masked', function () {
    $this->seed(DatabaseSeeder::class);
    $fasilitator = w3User('fasilitator.1@sipk.test');

    $biodata = [
        'nip' => '199001012020011001',
        'birth_place' => 'Bandung',
        'birth_date' => '1990-01-01',
        'gender' => 'Laki-laki',
        'position' => 'Guru',
        'rank_grade' => 'III/a',
        'work_unit' => 'SMA Negeri 1 Bandung',
        'office_address' => 'Jl. Merdeka 1',
        'email' => 'fasilitator.1@sipk.test',
    ];

    $this->actingAs($fasilitator)->get('/fasilitator/pembayaran')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/PaymentProfile')
            ->where('profile', null)
            ->has('taxStatuses', 5));

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', [
        'bank_name' => 'Bank Uji',
        'account_number' => '1234567890',
        'account_holder' => 'Fasilitator Uji',
        'recipient_tax_status' => 'non-NPWP',
    ])->assertSessionHasErrors('recipient_tax_status');

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', array_merge($biodata, [
        'bank_name' => 'Bank Uji',
        'account_number' => '1234567890',
        'account_holder' => 'Fasilitator Uji',
        'npwp' => '987654321012345',
        'recipient_tax_status' => 'non_asn_non_npwp',
    ]))->assertRedirect();

    $profile = FinancialProfile::where('user_id', $fasilitator->id)->firstOrFail();
    expect(Crypt::decryptString($profile->account_number_encrypted))->toBe('1234567890');
    expect($profile->account_number_masked)->toBe('******7890');
    expect(Crypt::decryptString($profile->npwp_encrypted))->toBe('987654321012345');
    expect($profile->recipient_type)->toBe('fasilitator');
    expect($profile->verification_status)->toBe('unverified');
    expect(DB::table('financial_profiles')->where('user_id', $fasilitator->id)->value('account_number_encrypted'))->not->toContain('1234567890');
    expect(DB::table('audit_logs')->where('event', 'financial_profile.self_saved')->exists())->toBeTrue();

    $this->actingAs($fasilitator)->get('/fasilitator/pembayaran')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/PaymentProfile')
            ->where('profile.bank_name', 'Bank Uji')
            ->where('profile.account_masked', '******7890'));
});

it('fasilitator biodata saves and only payment changes reset verification', function () {
    $this->seed(DatabaseSeeder::class);
    $fasilitator = w3User('fasilitator.1@sipk.test');

    $payload = [
        'nip' => '198512102010011002',
        'birth_place' => 'Bandung',
        'birth_date' => '1985-12-10',
        'gender' => 'Perempuan',
        'position' => 'Guru',
        'rank_grade' => 'IV/a',
        'work_unit' => 'SMA Negeri 1 Bandung',
        'office_address' => 'Jl. Merdeka 1',
        'email' => 'fasilitator.1@sipk.test',
        'bank_name' => 'Bank Uji',
        'account_number' => '1234567890',
        'account_holder' => 'Fasilitator Uji',
        'recipient_tax_status' => 'asn_gol_4',
    ];

    // Biodata wajib diisi; nama lengkap diambil dari akun, bukan field form.
    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', ['bank_name' => 'Bank Uji'])
        ->assertSessionHasErrors(['nip', 'birth_place', 'birth_date', 'gender', 'position', 'rank_grade', 'work_unit', 'office_address', 'email']);

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', array_merge($payload, ['gender' => 'Lainnya']))
        ->assertSessionHasErrors('gender');

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', array_merge($payload, ['birth_date' => now()->addYear()->toDateString()]))
        ->assertSessionHasErrors('birth_date');

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', $payload)->assertRedirect();

    $profile = FinancialProfile::where('user_id', $fasilitator->id)->firstOrFail();
    expect($profile->nip)->toBe('198512102010011002');
    expect($profile->birth_place)->toBe('Bandung');
    expect($profile->birth_date)->toBe('1985-12-10');
    expect($profile->gender)->toBe('Perempuan');
    expect($profile->work_unit)->toBe('SMA Negeri 1 Bandung');
    expect($profile->verification_status)->toBe('unverified');

    // Keuangan sudah memverifikasi; ubah biodata saja tidak boleh membatalkan status.
    DB::table('financial_profiles')->where('id', $profile->id)->update(['verification_status' => 'valid']);

    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', array_merge($payload, ['work_unit' => 'SMA Negeri 2 Bandung']))
        ->assertRedirect();

    expect(FinancialProfile::find($profile->id)->work_unit)->toBe('SMA Negeri 2 Bandung');
    expect(DB::table('financial_profiles')->where('id', $profile->id)->value('verification_status'))->toBe('valid');

    // Nomor rekening berubah => verifikasi diulang.
    $this->actingAs($fasilitator)->post('/fasilitator/pembayaran', array_merge($payload, ['account_number' => '0987654321']))
        ->assertRedirect();

    expect(DB::table('financial_profiles')->where('id', $profile->id)->value('verification_status'))->toBe('unverified');

    $this->actingAs($fasilitator)->get('/fasilitator/pembayaran')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/PaymentProfile')
            ->where('profile.nip', '198512102010011002')
            ->has('genders', 2));
});
