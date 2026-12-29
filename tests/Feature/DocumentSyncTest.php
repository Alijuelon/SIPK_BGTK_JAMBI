<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\ArchiveService;
use App\Services\FinanceDocumentService;
use App\Services\OfficialDocumentService;
use App\Services\SystemSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => Storage::fake('private'));

/** @return array{Activity, array<string, User>} */
function filledActivity(): array
{
    [$activity, $team] = dummyFinanceActivity(['starts_at' => '2027-01-19', 'ends_at' => '2027-01-23', 'location' => 'Aula Uji', 'region' => 'Aceh', 'fiscal_year' => 2027]);
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    // Surat resmi berada di menu Ketua.
    fillPanitiaMenus($activity, $team['ketua'], 'ketua');
    test()->actingAs($team['keuangan']);

    return [$activity->fresh(), $team];
}

function letterHtml(int $activityId, string $type, ?string $userId = null): string
{
    $doc = DB::table('tte_documents')->where('activity_id', $activityId)->where('doc_type', $type)
        ->when($userId, fn ($q) => $q->where('user_id', $userId))->firstOrFail();

    return app(OfficialDocumentService::class)->html($doc);
}

function financeHtml(Activity $activity, string $format): string
{
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    return app(FinanceDocumentService::class)->render($format, $activity, $list, DB::table('nominative_items')->where('list_id', $list->id)->get());
}

it('prints every official letter with the real team, recipient, role, and schedule', function () {
    [$activity, $team] = filledActivity();
    DB::table('gtk_profiles')->insert(['user_id' => $team['ketua']->id, 'nip' => '198001012005011001', 'created_at' => now(), 'updated_at' => now()]);

    foreach (['surat_pemanggilan', 'surat_tugas', 'surat_undangan', 'sk_panitia', 'surat_permohonan_narasumber'] as $type) {
        expect(letterHtml($activity->id, $type))
            ->toContain(e($activity->title))->toContain('Aula Uji')->toContain('Provinsi Jambi')
            ->toContain('Draf, belum ditandatangani')->toContain('NIP. ')
            ->not->toContain('{{')->not->toContain('Aceh');
    }

    $sk = letterHtml($activity->id, 'sk_panitia');
    foreach ($team as $member) {
        expect($sk)->toContain(e($member->name));
    }
    expect($sk)->toContain('Penanggung Jawab')->toContain('Pengelola Keuangan')->toContain('Tahun Anggaran 2027');
    expect(letterHtml($activity->id, 'surat_tugas', $team['ketua']->id))
        ->toContain('Ketua Panitia')->toContain('198001012005011001')
        ->toContain('Selasa, 19 Januari 2027 s.d. Sabtu, 23 Januari 2027');
});

it('keeps the summoned participant, recipient type, and identity fields consistent', function () {
    [$activity, $team] = filledActivity();
    $application = Application::where('activity_id', $activity->id)->firstOrFail();
    $url = "/kegiatan/{$activity->id}/surat";

    // Penerima mengikuti pendaftaran walau user_id lain yang dikirim.
    $this->actingAs($team['ketua'])->post($url, ['type' => 'surat_pemanggilan', 'user_id' => $team['pj']->id, 'application_id' => $application->id, 'values' => ['name' => 'Nama Palsu']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $doc = DB::table('tte_documents')->latest('id')->first();
    expect($doc->user_id)->toBe($application->user_id)->and($doc->recipient_type)->toBe('peserta')
        ->and(app(OfficialDocumentService::class)->html($doc))->not->toContain('Nama Palsu');

    $this->post($url, ['type' => 'surat_pemanggilan', 'user_id' => $application->user_id])->assertSessionHasErrors('application_id');
    $this->post($url, ['type' => 'surat_permohonan_narasumber', 'user_id' => $application->user_id])->assertSessionHasErrors('user_id');
    $this->post($url, ['type' => 'surat_tugas', 'user_id' => User::factory()->create()->id])->assertSessionHasErrors('user_id');

    $facilitator = ClassSession::where('activity_id', $activity->id)->value('facilitator_id');
    $this->post($url, ['type' => 'surat_undangan', 'user_id' => $facilitator])->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('tte_documents')->latest('id')->value('recipient_type'))->toBe('fasilitator');
});

it('prints finance documents with the same totals and never reuses one person for every office', function () {
    [$activity, $team] = filledActivity();
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
    $net = 'Rp '.number_format((float) $list->total_net, 2, ',', '.');
    expect((float) DB::table('nominative_items')->where('list_id', $list->id)->sum('net_amount'))->toBe((float) $list->total_net);

    foreach (['nominatif', 'spp', 'spm'] as $format) {
        expect(financeHtml($activity, $format))->toContain($net)->toContain('PROVINSI JAMBI')->not->toContain('PROVINSI ACEH');
    }
    expect(financeHtml($activity, 'spp'))->toContain('SPP/2027/')->and(financeHtml($activity, 'spm'))->toContain('SPM/2027/');

    // PPK dan PPSPM kosong: garis tanda tangan, bukan nama Panitia Keuangan.
    expect(substr_count(financeHtml($activity, 'spm'), e($team['keuangan']->name)))->toBe(1)
        ->and(financeHtml($activity, 'spd'))->not->toContain(e($team['keuangan']->name))->toContain('Surat Pemanggilan Nomor BGTK/');

    SystemSettingService::set('bgtk_ppk_name', 'Pejabat PPK');
    SystemSettingService::set('bgtk_treasurer_name', 'Pejabat Bendahara');
    $receipt = financeHtml($activity, 'kuitansi');
    expect($receipt)->toContain('Pejabat PPK')->toContain('Pejabat Bendahara')->not->toContain(',00,-')
        ->toContain('Honorarium narasumber/fasilitator')->toContain('RINCIAN HONORARIUM');

    // Honor fasilitator memakai JP jadwal dan rekening yang tersimpan.
    $jp = (float) ClassSession::where('activity_id', $activity->id)->sum('total_jp');
    $facilitator = DB::table('nominative_items')->where('list_id', $list->id)->where('recipient_type', 'fasilitator')->first();
    expect(financeHtml($activity, 'nominatif'))->toContain($jp.' JP')
        ->toContain((string) DB::table('financial_profiles')->where('user_id', $facilitator->user_id)->value('account_number_masked'));
});

it('warns finance when another role changes data behind the nominative list', function () {
    [$activity, $team] = filledActivity();
    $url = "/panitia/kegiatan/{$activity->id}?menu=nominatif";
    $outdated = fn ($notices) => collect($notices)->contains(fn ($notice) => str_contains($notice, 'tidak sesuai data terbaru'));

    $this->actingAs($team['keuangan'])->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('section.documentNotices', fn ($notices) => ! $outdated($notices)));

    ClassSession::where('activity_id', $activity->id)->firstOrFail()->update(['total_jp' => 8]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('section.documentNotices', fn ($notices) => $outdated($notices)));

    $this->patch("/kegiatan/{$activity->id}/keuangan/nominatif/".DB::table('nominative_lists')->value('id'), ['status' => 'returned'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("/kegiatan/{$activity->id}/keuangan/nominatif")->assertRedirect()->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('section.documentNotices', fn ($notices) => ! $outdated($notices)));
});

it('hands work from one role to the next without losing data', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}";

    // Anggota memvalidasi pendaftar, Ketua melihatnya siap ditetapkan.
    fillPanitiaMenus($activity, $team['anggota'], 'anggota');
    $applicant = Application::where('activity_id', $activity->id)->where('status', 'submitted')->firstOrFail();
    $this->post("/panitia/pendaftaran/{$applicant->id}/review", ['status' => 'valid'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($team['ketua'])->post("/panitia/pendaftaran/{$applicant->id}/seleksi", ['status' => 'selected'])->assertRedirect()->assertSessionHasNoErrors();
    expect($applicant->fresh()->status)->toBe('selected');

    // KAK dari Ketua disetujui PJ, lalu Keuangan dapat memvalidasi pagu.
    fillPanitiaMenus($activity, $team['ketua'], 'ketua');
    $this->actingAs($team['keuangan'])->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertSessionHasErrors('budget');
    $kak = DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', 'kak')->value('id');
    $this->actingAs($team['pj'])->post("/kegiatan/{$activity->id}/dokumen/{$kak}/tinjauan", ['review_status' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($team['keuangan'])->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertRedirect()->assertSessionHasNoErrors();
    expect($activity->fresh()->budget_validated_at)->not->toBeNull();

    // Peserta yang ditetapkan Ketua ikut terhitung di nominatif Keuangan.
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    expect(DB::table('nominative_items')->where('application_id', $applicant->id)->exists())->toBeTrue();
});

it('writes the final report in Indonesian terms and refreshes the generated copy', function () {
    [$activity, $team] = filledActivity();
    $html = app(ArchiveService::class)->finalReportHtml($activity);

    expect($html)->toContain('Peserta Aktif')->toContain('Surat Pemanggilan')->toContain('Draf')->toContain('19 Januari 2027 08:00 - 12:00')
        ->not->toContain('active_participant')->not->toContain('surat_tugas')->not->toContain('>ketua<');

    $activity->update(['status' => 'ongoing']);
    $path = app(ArchiveService::class)->generateFinalReport($activity);
    Storage::disk('private')->put($path, 'usang');
    $this->actingAs($team['ketua'])->post("/kegiatan/{$activity->id}/laporan-akhir/ajukan")->assertRedirect()->assertSessionHasNoErrors();
    expect(Storage::disk('private')->get($path))->toStartWith('%PDF');

    $this->get("/kegiatan/{$activity->id}/kelulusan/berita-acara")->assertOk();
});

it('stores schedule times as local time so every role reads the same hour', function () {
    [$activity, $team] = filledActivity();
    $class = DB::table('activity_classes')->where('activity_id', $activity->id)->value('id');
    $this->actingAs($team['anggota'])->post("/panitia/kegiatan/{$activity->id}/jadwal-sesi", [
        'title' => 'Sesi WIB', 'activity_class_id' => $class, 'date' => '2027-01-20', 'starts_at' => '08:00', 'ends_at' => '10:00', 'total_jp' => 2,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $session = ClassSession::where('title', 'Sesi WIB')->firstOrFail();
    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and($session->toArray()['starts_at'])->toStartWith('2027-01-20T01:00:00');
});

it('lets only super admin change the office identity', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->create(['role' => 'super_admin']);
    $other = User::factory()->create(['is_active' => true]);
    $other->roles()->create(['role' => 'admin_bgtk']);
    $data = ['province' => 'Jambi', 'city' => 'Kota Jambi', 'head_name' => 'Kepala Uji', 'head_nip' => '19800101 200501 1 001'];

    $this->actingAs($other)->post('/super-admin/identitas-balai', $data)->assertForbidden();
    $this->actingAs($admin)->get('/super-admin/identitas-balai')->assertOk();
    $this->post('/super-admin/identitas-balai', [...$data, 'head_nip' => 'abc'])->assertSessionHasErrors('head_nip');
    $this->post('/super-admin/identitas-balai', $data)->assertRedirect()->assertSessionHasNoErrors();
    expect(SystemSettingService::get('bgtk_head_name'))->toBe('Kepala Uji')
        ->and(DB::table('audit_logs')->where('event', 'super_admin.office_updated')->exists())->toBeTrue();
});
