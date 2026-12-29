<?php

use App\Models\Application;
use App\Models\FinancialProfile;
use App\Models\User;
use App\Services\PanitiaDummyDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => Storage::fake('private'));

it('fills all four finance menus and leaves the budget ready to validate', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}";

    $this->actingAs($team['keuangan'])->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertSessionHasErrors('budget');
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');

    $this->get("{$url}?menu=rab")->assertInertia(fn (Assert $page) => $page
        ->where('canFillDummy', true)
        ->has('section.rabItems', 4)->has('section.budget', 4)
        ->has('section.proposals', 1)->has('section.commitments', 4));
    $this->get("{$url}?menu=verifikasi-spj")->assertInertia(fn (Assert $page) => $page
        ->has('section.profiles', 5)->has('section.participantDocuments', 4)
        ->has('section.claims', 3)->has('section.attendees', 15));
    $this->get("{$url}?menu=nominatif")->assertInertia(fn (Assert $page) => $page
        ->has('section.items', 5)->where('section.list.status', 'verified'));
    $this->get("{$url}?menu=pencairan")->assertInertia(fn (Assert $page) => $page
        ->where('section.list.payment_reference', "SP2D-DUMMY-{$activity->id}"));

    Storage::disk('private')->assertExists(DB::table('application_documents')->value('path'));
    $listId = DB::table('nominative_lists')->value('id');
    foreach (['nominatif', 'kuitansi', 'spd', 'daftar_hadir', 'spp', 'spm'] as $format) {
        $this->get("/kegiatan/{$activity->id}/keuangan/nominatif/{$listId}/dokumen/{$format}")->assertOk();
    }
    $profile = FinancialProfile::firstOrFail();
    $this->get("/kegiatan/{$activity->id}/keuangan/penerima/{$profile->id}/buka")
        ->assertOk()->assertJsonPath('account_number', fn ($number) => str_starts_with((string) $number, '0000'));

    expect($activity->fresh()->budget_validated_at)->toBeNull();
    $this->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertRedirect()->assertSessionHasNoErrors();
    expect($activity->fresh()->budget_validated_at)->not->toBeNull();
    $this->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$listId}", ['status' => 'paid'])->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('nominative_lists')->value('status'))->toBe('paid');

    // Setelah dibayar, data dummy tidak boleh mengubah kegiatan lagi.
    $this->post("/panitia/kegiatan/{$activity->id}/data-dummy", ['menu' => 'rab'])->assertSessionHasErrors('dummy');
});

it('fills one finance menu at a time and asks for the previous menu first', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}/data-dummy";
    $fill = fn (string $menu) => $this->actingAs($team['keuangan'])->post($url, ['menu' => $menu]);
    $rows = fn () => collect(['budget_lines', 'attendance_records', 'financial_profiles', 'financial_claims', 'nominative_lists'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();

    // Tanpa menu, menu asing, atau melompati urutan: tidak ada yang tersimpan.
    $this->actingAs($team['keuangan'])->post($url)->assertSessionHasErrors('menu');
    $fill('peserta')->assertSessionHasErrors('menu');
    foreach (['verifikasi-spj' => 'Validasi RAB', 'nominatif' => 'Verifikasi SPJ', 'pencairan' => 'Nominatif & Kuitansi'] as $menu => $previous) {
        $fill($menu)->assertSessionHasErrors('dummy');
        expect(session('errors')->first('dummy'))->toContain($previous);
    }
    expect(array_sum($rows()))->toBe(0)->and(DB::table('applications')->count())->toBe(0);

    $fill('rab')->assertSessionHasNoErrors();
    expect($rows())->toBe(['budget_lines' => 4, 'attendance_records' => 0, 'financial_profiles' => 0, 'financial_claims' => 0, 'nominative_lists' => 0])
        ->and(DB::table('application_documents')->count())->toBe(0)
        ->and(DB::table('activity_documents')->where('category', 'spj')->exists())->toBeFalse();
    $fill('nominatif')->assertSessionHasErrors('dummy');

    $fill('verifikasi-spj')->assertSessionHasNoErrors();
    expect($rows())->toBe(['budget_lines' => 4, 'attendance_records' => 12, 'financial_profiles' => 5, 'financial_claims' => 3, 'nominative_lists' => 0]);

    $fill('nominatif')->assertSessionHasNoErrors();
    $list = DB::table('nominative_lists')->first();
    expect($list->status)->toBe('draft')->and($list->payment_reference)->toBeNull();

    // Pencairan menunggu verifikasi nominatif oleh Keuangan.
    $fill('pencairan')->assertSessionHasErrors('dummy');
    $this->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])->assertRedirect();
    $fill('pencairan')->assertSessionHasNoErrors();
    expect(DB::table('nominative_lists')->value('payment_reference'))->toBe("SP2D-DUMMY-{$activity->id}")
        ->and(DB::table('tte_documents')->count())->toBe(0);
});

it('leaves the other finance menus empty when ketua or pj fills their own menus', function (string $position) {
    [$activity, $team] = dummyFinanceActivity();
    fillPanitiaMenus($activity, $team[$position], $position);

    expect(DB::table('activity_rab_items')->count())->toBe(4)
        ->and(DB::table('financial_claims')->count() + DB::table('financial_profiles')->count() + DB::table('nominative_lists')->count())->toBe(0);
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    expect(DB::table('nominative_lists')->value('status'))->toBe('verified');
})->with(['ketua', 'pj']);

it('keeps existing data and adds nothing on the second click', function () {
    [$activity, $team] = dummyFinanceActivity();
    $participant = User::whereHas('roles', fn ($q) => $q->where('role', 'peserta'))->orderBy('name')->firstOrFail();
    FinancialProfile::create(['user_id' => $participant->id, 'recipient_type' => 'peserta', 'bank_name' => 'Bank Asli', 'account_holder' => 'Pemilik Asli']);
    DB::table('budget_lines')->insert(['activity_id' => $activity->id, 'account_code' => 'ASLI', 'description' => 'Pagu asli', 'component_type' => 'transport', 'ceiling' => 1000, 'created_at' => now(), 'updated_at' => now()]);

    $counts = fn () => collect(['tariff_rates', 'activity_documents', 'class_sessions', 'applications', 'application_documents', 'attendance_records', 'session_attendees', 'financial_profiles', 'activity_rab_items', 'budget_lines', 'budget_commitments', 'selection_proposals', 'financial_claims', 'nominative_lists', 'nominative_items'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();

    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    $first = $counts();
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');

    expect($counts())->toBe($first)
        ->and(FinancialProfile::where('user_id', $participant->id)->value('bank_name'))->toBe('Bank Asli')
        ->and((float) DB::table('budget_lines')->where('account_code', 'ASLI')->value('ceiling'))->toBe(1000.0);
    $this->post("/kegiatan/{$activity->id}/validasi-anggaran")->assertRedirect()->assertSessionHasNoErrors();
});

it('is limited to assigned committee members and to local environments', function () {
    [$activity] = dummyFinanceActivity();
    [, $otherTeam] = dummyFinanceActivity();

    foreach ($otherTeam as $user) {
        $this->actingAs($user)->post("/panitia/kegiatan/{$activity->id}/data-dummy")->assertForbidden();
    }
    expect(DB::table('applications')->count())->toBe(0);

    foreach (['production', 'staging'] as $environment) {
        app()->detectEnvironment(fn () => $environment);
        foreach (['pj', 'ketua', 'anggota', 'keuangan'] as $position) {
            expect(PanitiaDummyDataService::fillable($activity, $position))->toBeFalse();
        }
    }
    app()->detectEnvironment(fn () => 'testing');
});

it('gives anggota applicants to verify, attendance to validate and field records', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}";
    fillPanitiaMenus($activity, $team['anggota'], 'anggota');

    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('section.tasks.0.count', 3)->where('section.tasks.2.count', 4));
    $this->get("{$url}?menu=operasional-kelas&bagian=operasional")->assertInertia(fn (Assert $page) => $page
        ->has('section.documents', 1)->has('section.minutes', 2)->has('section.logistics', 2));
    $this->get("{$url}?menu=nilai")->assertInertia(fn (Assert $page) => $page->has('section'));

    // Anggota tidak ikut membuat data keuangan.
    expect(DB::table('budget_lines')->count() + DB::table('nominative_lists')->count())->toBe(0);

    $application = Application::where('status', 'submitted')->firstOrFail();
    $this->post("/panitia/pendaftaran/{$application->id}/review", ['status' => 'valid'])->assertRedirect()->assertSessionHasNoErrors();
    expect($application->fresh()->status)->toBe('valid');
});

it('gives ketua verified applicants to select and complete scores to decide', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}";
    fillPanitiaMenus($activity, $team['ketua'], 'ketua');

    $this->get("{$url}?menu=pengaturan")->assertInertia(fn (Assert $page) => $page
        ->has('section.rabItems', 4)->where('section.documents', fn ($rows) => collect($rows)->firstWhere('category', 'kak')['review_status'] === 'pending'));
    $this->get("{$url}?menu=pengaturan&bagian=surat")->assertInertia(fn (Assert $page) => $page->has('section.documents', 12));

    $application = Application::where('activity_id', $activity->id)->where('status', 'valid')->firstOrFail();
    $this->post("/panitia/pendaftaran/{$application->id}/seleksi", ['status' => 'selected'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("/kegiatan/{$activity->id}/kelulusan/massal")->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('graduation_results')->where('result', 'passed')->count())->toBe(3)
        ->and(DB::table('graduation_results')->where('result', 'failed')->count())->toBe(1);
});

it('gives pj everything that waits for approval', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}";
    fillPanitiaMenus($activity, $team['pj'], 'pj');

    $this->get("{$url}?menu=monitoring")->assertInertia(fn (Assert $page) => $page
        ->where('section.participants.accepted', 4)->where('section.surveys.0.responses', 4));

    $kak = DB::table('activity_documents')->where('category', 'kak')->first();
    expect($kak->review_status)->toBe('pending');
    $this->post("/kegiatan/{$activity->id}/dokumen/{$kak->id}/tinjauan", ['review_status' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("/kegiatan/{$activity->id}/laporan-akhir/setujui-internal")->assertSessionHasNoErrors()->assertRedirect();
    $this->post("/kegiatan/{$activity->id}/kelulusan/finalisasi")->assertSessionHasNoErrors()->assertRedirect();
    expect($activity->fresh()->final_report_status)->toBe('internally_approved')
        ->and($activity->fresh()->graduation_finalized_at)->not->toBeNull();
    $this->post("{$url}/data-dummy", ['menu' => 'monitoring'])->assertSessionHasErrors('dummy');
});

it('lets every position fill the same activity without duplicating or overwriting', function () {
    [$activity, $team] = dummyFinanceActivity();
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    foreach (['anggota', 'ketua', 'pj'] as $position) {
        fillPanitiaMenus($activity, $team[$position], $position);
    }
    $tables = ['users', 'applications', 'application_documents', 'activity_documents', 'activity_minutes', 'activity_logistics', 'class_sessions', 'attendance_records', 'assessments', 'evaluations_and_tasks', 'survey_responses', 'graduation_results', 'tte_documents', 'budget_lines', 'nominative_items'];
    $counts = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    $before = $counts();

    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');
    foreach (['pj', 'ketua', 'anggota'] as $position) {
        fillPanitiaMenus($activity, $team[$position], $position);
    }
    expect($counts())->toBe($before)
        ->and(DB::table('activity_documents')->where('category', 'kak')->value('review_status'))->toBe('approved');
});

it('shows rejected actions as a popup instead of an error page for in-app requests', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/kegiatan/{$activity->id}/kelulusan/finalisasi";

    $this->actingAs($team['pj'])->post($url)->assertStatus(422);
    $this->from("/panitia/kegiatan/{$activity->id}")->post($url, [], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect("/panitia/kegiatan/{$activity->id}")
        ->assertSessionHasErrors(['action' => 'Tidak ada peserta aktif untuk difinalkan.']);
});

it('recalculates the dummy nominative and transfer proof when anggota adds the pending session later', function () {
    [$activity, $team] = dummyFinanceActivity();
    $url = "/panitia/kegiatan/{$activity->id}/data-dummy";
    fillPanitiaMenus($activity, $team['keuangan'], 'keuangan');

    // Keadaan data yang diisi sebelum sesi tertunda tersedia.
    $session = DB::table('class_sessions')->where('title', 'Sesi Dummy Validasi Presensi')->value('id');
    DB::table('class_sessions')->where('id', $session)->delete();
    $before = DB::table('nominative_lists')->first();

    fillPanitiaMenus($activity, $team['anggota'], 'anggota');
    $jp = (float) DB::table('class_sessions')->where('activity_id', $activity->id)->sum('total_jp');
    $list = DB::table('nominative_lists')->first();
    $honor = json_decode((string) DB::table('nominative_items')->where('recipient_type', 'fasilitator')->value('components'), true)[0];
    expect((float) $honor['quantity'])->toBe($jp)
        ->and($list->status)->toBe('verified')->and($list->payment_proof_path)->toBe($before->payment_proof_path);
});
