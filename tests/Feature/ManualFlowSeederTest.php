<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\FinanceFoundationService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ManualFlowSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('seeds one ready draft activity, one account per role, and idempotent content', function () {
    config(['sipk.seed.profile' => 'manual']);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(9);

    $activeRoles = array_diff(RoleSeeder::ROLES, (array) config('sipk.pending_roles', []));
    foreach ($activeRoles as $role) {
        expect(DB::table('user_roles')->where('role', $role)->exists())->toBeTrue("Peran {$role} belum terisi");
    }
    foreach ((array) config('sipk.pending_roles', []) as $role) {
        expect(DB::table('user_roles')->where('role', $role)->exists())->toBeFalse("Peran tertunda {$role} tidak boleh di-seed");
    }

    foreach (DB::table('users')->get() as $user) {
        expect((bool) $user->is_active)->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->phone_verified_at)->not->toBeNull()
            ->and($user->consent_at)->not->toBeNull()
            ->and($user->otp_verified_at)->not->toBeNull()
            ->and($user->gtk_check_verified_at)->not->toBeNull()
            ->and((bool) $user->must_change_password)->toBeFalse();
    }

    $pimpinan = User::where('email', 'pimpinan@sipk.test')->firstOrFail();
    expect($pimpinan->hasRole('pimpinan'))->toBeTrue()
        ->and($pimpinan->leadership_position)->toBe('kasubbag');

    expect(User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail()->hasRole('panitia'))->toBeTrue();

    $activity = Activity::where('code', 'KEG-'.today()->year.'-001')->firstOrFail();
    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();

    expect($activity->code)->toBe('KEG-'.today()->year.'-001')
        ->and($activity->status)->toBe('draft')
        ->and($activity->approval_status)->toBe('draft')
        ->and($activity->created_by)->toBe($admin->id)
        ->and($activity->fiscal_year)->toBe(today()->year)
        ->and($activity->quota)->toBe(30)
        ->and($activity->starts_at->toDateString())->toBe(today()->toDateString())
        ->and($activity->ends_at->toDateString())->toBe(today()->toDateString())
        ->and($activity->registration_opens_at->toDateString())->toBe(today()->toDateString())
        ->and($activity->registration_closes_at->toDateString())->toBe(today()->toDateString())
        ->and($activity->targets)->not->toBeEmpty()
        ->and($activity->requirements)->not->toBeEmpty();

    $positions = DB::table('activity_committees')->where('activity_id', $activity->id)->pluck('position')->all();
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->count())->toBe(4)
        ->and($positions)->toContain('pj', 'ketua', 'anggota', 'keuangan');

    $nonPanitia = DB::table('activity_committees')
        ->where('activity_id', $activity->id)
        ->whereNotExists(function ($query) {
            $query->selectRaw('1')
                ->from('user_roles')
                ->whereColumn('user_roles.user_id', 'activity_committees.user_id')
                ->where('role', 'panitia');
        })
        ->count();
    expect($nonPanitia)->toBe(0);

    $lines = DB::table('budget_lines')->where('activity_id', $activity->id)->get();
    expect($lines)->toHaveCount(4);

    $estimate = app(FinanceFoundationService::class)->estimate($activity, 30);
    expect($estimate['warnings'])->toBe([])
        ->and((float) $lines->sum('ceiling'))->toBeGreaterThanOrEqual((float) $estimate['total']);

    $linesByComponent = $lines->keyBy('component_type');
    foreach ($estimate['components'] as $component) {
        expect($linesByComponent->has($component['component_type']))->toBeTrue()
            ->and((float) $linesByComponent[$component['component_type']]->ceiling)
            ->toBeGreaterThanOrEqual((float) $component['subtotal']);
    }

    expect(DB::table('activity_classes')->where('activity_id', $activity->id)->count())->toBe(1)
        ->and(DB::table('class_sessions')->where('activity_id', $activity->id)->count())->toBe(3)
        ->and(DB::table('task_definitions')->where('activity_id', $activity->id)->count())->toBe(1)
        ->and(DB::table('assessments')->where('activity_id', $activity->id)->count())->toBe(3)
        ->and(DB::table('assessment_questions')
            ->whereIn('assessment_id', DB::table('assessments')->where('activity_id', $activity->id)->pluck('id'))
            ->count())->toBe(6);

    $completed = Activity::where('code', 'KEG-2026-100')->firstOrFail();
    $committeeUserIds = DB::table('activity_committees')->where('activity_id', $completed->id)->pluck('user_id');
    $taskLetterUserIds = DB::table('tte_documents')
        ->where('activity_id', $completed->id)
        ->where('doc_type', 'surat_tugas')
        ->pluck('user_id');
    $letters = DB::table('tte_documents')->where('activity_id', $completed->id)->where('doc_type', '!=', 'sertifikat');
    expect($completed->status)->toBe('completed')
        ->and(DB::table('activity_committees')->where('activity_id', $completed->id)->count())->toBe(4)
        ->and($taskLetterUserIds->sort()->values()->all())->toBe($committeeUserIds->sort()->values()->all())
        ->and((clone $letters)->whereIn('doc_type', ['surat_pemanggilan', 'surat_tugas', 'surat_undangan', 'sk_panitia', 'surat_permohonan_narasumber'])->count())->toBe(8)
        ->and((clone $letters)->where('tte_status', 'signed')->whereNotNull('signed_by')->whereNotNull('signed_at')->count())->toBe(8)
        ->and((clone $letters)->whereNotNull('reviewed_by')->whereNotNull('paraf_by')->whereNotNull('submitted_by')->whereNotNull('distributed_at')->count())->toBe(8)
        ->and(DB::table('outgoing_mail_registers')->where('activity_id', $completed->id)->whereNotNull('registered_by')->count())->toBeGreaterThanOrEqual(8);

    $sessions = DB::table('class_sessions')->where('activity_id', $activity->id)->get();
    foreach ($sessions as $session) {
        expect(substr((string) $session->starts_at, 0, 10))->toBe(today()->toDateString())
            ->and(substr((string) $session->ends_at, 0, 10))->toBe(today()->toDateString());
    }

    $counts = [
        'users' => User::count(),
        'roles' => DB::table('user_roles')->count(),
        'activities' => Activity::count(),
        'mail' => DB::table('outgoing_mail_registers')->whereNotNull('activity_id')->count(),
        'lines' => DB::table('budget_lines')->count(),
        'sessions' => DB::table('class_sessions')->count(),
        'assessments' => DB::table('assessments')->count(),
        'questions' => DB::table('assessment_questions')->count(),
    ];

    config(['sipk.seed.profile' => 'manual']);
    $this->seed(DatabaseSeeder::class);

    expect([
        User::count(),
        DB::table('user_roles')->count(),
        Activity::count(),
        DB::table('outgoing_mail_registers')->whereNotNull('activity_id')->count(),
        DB::table('budget_lines')->count(),
        DB::table('class_sessions')->count(),
        DB::table('assessments')->count(),
        DB::table('assessment_questions')->count(),
    ])->toBe(array_values($counts));
});

it('allows the seeded draft to be submitted, budget-validated, approved, and opened for registration', function () {
    config(['sipk.seed.profile' => 'manual']);
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-'.today()->year.'-001')->firstOrFail();
    $admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
    $keuangan = User::where('email', 'panitia.keuangan@sipk.test')->firstOrFail();
    $pimpinan = User::where('email', 'pimpinan@sipk.test')->firstOrFail();
    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/validasi-anggaran")
        ->assertRedirect();

    expect($activity->fresh()->budget_validated_at)->not->toBeNull()
        ->and($activity->fresh()->status)->toBe('pending_approval');

    $this->actingAs($pimpinan)
        ->post("/approval/activities/{$activity->id}/approve", ['passphrase' => 'sandi-uji-manual'])
        ->assertRedirect();

    $activity->refresh();
    expect($activity->status)->toBe('open')
        ->and($activity->approval_status)->toBe('approved')
        ->and($activity->approved_by)->toBe($pimpinan->id);

    $this->actingAs($peserta)
        ->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk();
});

it('fails clearly when SEED_DEFAULT_PASSWORD is empty', function () {
    $original = config('sipk.seed.default_password');
    config(['sipk.seed.default_password' => '']);

    try {
        expect(fn () => (new ManualFlowSeeder)->run())->toThrow(RuntimeException::class, 'SEED_DEFAULT_PASSWORD');
    } finally {
        config(['sipk.seed.default_password' => $original]);
    }

    expect(User::count())->toBe(0);
});

it('never seeds manual accounts or activities in production', function () {
    app()->detectEnvironment(fn () => 'production');

    (new ManualFlowSeeder)->run();

    expect(User::query()->where('email', 'like', '%@sipk.test')->count())->toBe(0)
        ->and(Activity::count())->toBe(0);
});
