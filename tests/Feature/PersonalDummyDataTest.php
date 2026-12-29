<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\FinancialProfile;
use App\Models\User;
use App\Services\PersonalDummyDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    [$this->activity, $this->team] = dummyFinanceActivity();
});

function dummyRoleUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create(['is_active' => true, 'must_change_password' => false, 'otp_verified_at' => now(), 'gtk_check_verified_at' => now(), 'two_factor_confirmed_at' => now(), ...$attributes]);
    $user->roles()->create(['role' => $role]);

    return $user;
}

/** @return array<string, int> */
function dummyRowCounts(): array
{
    return collect(['activities', 'applications', 'class_sessions', 'attendance_records', 'learning_materials', 'assessments', 'task_definitions', 'evaluations_and_tasks', 'task_submissions', 'tte_documents', 'nominative_items', 'graduation_results', 'financial_profiles'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
}

it('fills each participant menu separately and in order', function () {
    $user = dummyRoleUser('peserta');
    $fill = fn (string $menu) => $this->actingAs($user)->post("/data-dummy/peserta/{$menu}");

    $fill('surat')->assertSessionHasErrors('dummy');
    expect(DB::table('activities')->count())->toBe(1);

    $fill('program')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/program')->assertInertia(fn (Assert $page) => $page->has('programs', 2));
    $program = Activity::where('status', 'open')->firstOrFail();
    $this->get("/kegiatan/{$program->id}/daftar")->assertOk();
    Application::where('activity_id', $program->id)->delete();
    expect(DB::table('applications')->count())->toBe(0);

    $fill('kegiatan-saya')->assertRedirect()->assertSessionHasNoErrors();
    $application = Application::where('user_id', $user->id)->firstOrFail();
    $this->get("/pendaftaran/{$application->id}")->assertInertia(fn (Assert $page) => $page
        ->has('application.sessions', 3)->has('application.materials', 2)->has('application.assessments', 3)
        ->has('application.task_definitions', 1)->has('application.scan_sessions', 1)->has('application.attendance_records', 2));

    // Tes contoh benar-benar dapat dikerjakan.
    $assessment = DB::table('assessments')->where('type', 'post_test')->value('id');
    $this->post("/tes/{$assessment}/mulai")->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('evaluations_and_tasks')->where('user_id', $user->id)->value('status'))->toBe('in_progress');

    expect(DB::table('tte_documents')->count())->toBe(0);
    $fill('surat')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/surat-saya')->assertInertia(fn (Assert $page) => $page->has('documents', 1)->has('spdItems', 1)->where('spdItems.0.list_status', 'verified'));
    $this->get("/kegiatan/{$application->activity_id}/spd-saya")->assertOk();

    $fill('sertifikat')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/sertifikat-saya')->assertInertia(fn (Assert $page) => $page->has('certificates', 1)->where('certificates.0.tte_status', 'signed')->where('certificates.0.can_download', true));
    $this->get('/sertifikat/'.DB::table('tte_documents')->where('doc_type', 'sertifikat')->value('id').'/unduh')->assertOk();

    $before = dummyRowCounts();
    foreach (array_keys(PersonalDummyDataService::MENUS['peserta']) as $menu) {
        $fill($menu)->assertRedirect()->assertSessionHasNoErrors();
    }
    expect(dummyRowCounts())->toBe($before)
        ->and(DB::table('applications')->where('activity_id', $this->activity->id)->count())->toBe(0);
});

it('fills each facilitator menu and each class menu separately', function () {
    $user = dummyRoleUser('fasilitator');
    $fill = fn (string $menu) => $this->actingAs($user)->post("/data-dummy/fasilitator/{$menu}");

    $fill('pembayaran')->assertRedirect()->assertSessionHasNoErrors();
    $profile = FinancialProfile::where('user_id', $user->id)->firstOrFail();
    expect($profile->nip)->not->toBeNull()->and($profile->verification_status)->toBe('unverified');
    $this->get('/fasilitator/pembayaran')->assertInertia(fn (Assert $page) => $page->where('profile.bank_name', 'Bank Dummy'));

    $fill('kelas')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/fasilitator/kelas')->assertInertia(fn (Assert $page) => $page->has('cards', 1)->where('cards.0.participants_count', 3)->where('cards.0.materials_count', 0));

    $class = ActivityClass::firstOrFail();
    $url = "/fasilitator/kelas/{$class->activity_id}/{$class->id}";
    $fillClass = fn (string $menu) => $this->actingAs($user)->post("{$url}/data-dummy", ['menu' => $menu]);
    $rows = fn () => DB::table('evaluations_and_tasks')->where('activity_id', $class->activity_id);

    $fillClass('ringkasan')->assertSessionHasErrors('menu');
    $fillClass('penilaian')->assertSessionHasErrors('dummy');
    foreach (['kelas', 'materi', 'bank-soal', 'tugas'] as $menu) {
        $fillClass($menu)->assertRedirect()->assertSessionHasNoErrors();
    }
    expect($rows()->count())->toBe(0)->and(DB::table('learning_materials')->count())->toBe(2)->and(DB::table('assessments')->count())->toBe(3);
    $fillClass('rekap-nilai')->assertSessionHasErrors('dummy');

    $fillClass('penilaian')->assertRedirect()->assertSessionHasNoErrors();
    $this->get("{$url}?menu=penilaian")->assertOk()->assertInertia(fn (Assert $page) => $page->where('pending_count', 6));
    $task = $rows()->whereNotNull('task_definition_id')->value('id');
    $this->post("/fasilitator/penilaian/{$task}", ['score' => 91, 'feedback' => 'Baik'])->assertSessionHasNoErrors();
    $fillClass('rekap-nilai')->assertRedirect()->assertSessionHasNoErrors();
    expect($rows()->where('status', 'submitted')->count())->toBe(0)
        ->and((float) $rows()->where('id', $task)->value('score'))->toBe(91.0)
        ->and($rows()->count())->toBe(9);

    $fillClass('rtl')->assertRedirect()->assertSessionHasNoErrors();
    $this->get("{$url}?menu=rtl")->assertInertia(fn (Assert $page) => $page->has('section.reports', 3));

    $fill('riwayat')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/fasilitator/riwayat')->assertInertia(fn (Assert $page) => $page->has('cards', 1)->has('cards.0.letters', 1));

    $before = dummyRowCounts();
    foreach (array_keys(PersonalDummyDataService::MENUS['fasilitator']) as $menu) {
        $fill($menu)->assertSessionHasNoErrors();
    }
    foreach (['kelas', 'materi', 'bank-soal', 'tugas', 'penilaian', 'rekap-nilai', 'rtl'] as $menu) {
        $fillClass($menu)->assertSessionHasNoErrors();
    }
    expect(dummyRowCounts())->toBe($before);

    $other = dummyRoleUser('fasilitator');
    $this->actingAs($other)->post("{$url}/data-dummy", ['menu' => 'materi'])->assertForbidden();
});

it('gives admin a fresh activity with a full team and letters to review', function () {
    $admin = dummyRoleUser('admin_bgtk');
    $this->actingAs($admin)->post('/data-dummy/admin_bgtk/persuratan')->assertSessionHasErrors('dummy');

    $this->post('/data-dummy/admin_bgtk/kegiatan')->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/data-dummy/admin_bgtk/kegiatan')->assertRedirect()->assertSessionHasNoErrors();
    $created = Activity::where('code', 'like', 'DUMMY-KEGIATAN%')->orderBy('id')->get();
    expect($created)->toHaveCount(2)
        ->and($created[0]->committees()->orderBy('position')->pluck('user_id', 'position')->all())
        ->toEqual(collect($this->team)->map(fn ($user) => $user->id)->sortKeys()->all());
    $this->get("/admin-bgtk/activities/{$created[0]->id}")->assertOk();

    $this->post('/data-dummy/admin_bgtk/persuratan')->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/persuratan')->assertOk();
    expect(DB::table('tte_documents')->where('activity_id', $created[1]->id)->count())->toBe(5);

    // Kegiatan baru dapat dilanjutkan menu demi menu oleh setiap posisi.
    foreach (['keuangan', 'anggota', 'ketua', 'pj'] as $position) {
        fillPanitiaMenus($created[0], $this->team[$position], $position);
    }
    expect(DB::table('nominative_lists')->where('activity_id', $created[0]->id)->value('status'))->toBe('verified');
});

it('gives pimpinan one complete proposal to approve', function () {
    $leader = dummyRoleUser('pimpinan', ['leadership_position' => 'kasubbag']);
    $this->actingAs($leader)->post('/data-dummy/pimpinan/persetujuan')->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/data-dummy/pimpinan/persetujuan')->assertSessionHasNoErrors();
    $this->get('/pimpinan/persetujuan')->assertInertia(fn (Assert $page) => $page->has('pendingActivities', 1));

    $activity = Activity::where('approval_status', 'pending_approval')->firstOrFail();
    $this->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'rahasia123'])->assertRedirect()->assertSessionHasNoErrors();
    expect($activity->fresh()->approval_status)->toBe('approved');
});

it('blocks other roles, unknown menus, and non-local environments', function () {
    $user = dummyRoleUser('peserta');
    $this->actingAs($user)->post('/data-dummy/fasilitator/kelas')->assertForbidden();
    $this->post('/data-dummy/peserta/tidak-ada')->assertNotFound();
    $this->post('/data-dummy/super_admin/akun')->assertNotFound();

    app()->detectEnvironment(fn () => 'production');
    try {
        $this->withoutMiddleware()->post('/data-dummy/peserta/program')->assertNotFound();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(DB::table('activities')->count())->toBe(1);
});
