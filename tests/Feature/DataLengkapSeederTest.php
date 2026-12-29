<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DataLengkapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('private');
    config(['sipk.seed.default_password' => 'KataSandiUji2026', 'sipk.seed.seed_two_factor' => false]);
});

it('seeds accounts, activities in every stage, and all menus, then stays the same when rerun', function () {
    $existing = User::factory()->create(['email' => 'agus.salim@gmail.com', 'password' => Hash::make('sandi-lama')]);
    $this->seed(DataLengkapSeeder::class);

    expect(User::count())->toBe(24)
        ->and(Hash::check('sandi-lama', $existing->fresh()->password))->toBeTrue()
        ->and(Hash::check('KataSandiUji2026', User::where('email', 'pimpinan@sipk.test')->value('password')))->toBeTrue()
        ->and(DB::table('user_roles')->distinct()->count('role'))->toBe(6);

    $activity = fn (string $code) => Activity::where('code', $code)->firstOrFail();
    $list = fn (Activity $row) => DB::table('nominative_lists')->where('activity_id', $row->id)->first();
    expect(Activity::orderBy('code')->pluck('status', 'code')->all())->toBe([
        'DUMMY-BERJALAN-1' => 'ongoing',
        'DUMMY-KEGIATAN-1' => 'draft',
        'DUMMY-PENUTUPAN-1' => 'ongoing',
        'DUMMY-PROGRAM-DARING-1' => 'open',
        'DUMMY-PROGRAM-LURING-1' => 'open',
        'DUMMY-SELESAI-1' => 'completed',
        'DUMMY-USULAN-1' => 'pending_approval',
    ]);
    foreach (Activity::all() as $row) {
        expect($row->committees()->join('users', 'users.id', '=', 'activity_committees.user_id')->pluck('email', 'position')->all())->toEqual([
            'pj' => 'agus.setiawan@bgtk.go.id', 'ketua' => 'dedi.supriadi@bgtk.go.id',
            'anggota' => 'nurul.aini@bgtk.go.id', 'keuangan' => 'rina.marlina@bgtk.go.id',
        ]);
    }

    $completed = $activity('DUMMY-SELESAI-1');
    expect($list($completed)->status)->toBe('paid')
        ->and($completed->applications()->where('status', 'passed')->count())->toBe(10)
        ->and(DB::table('tte_documents')->where('activity_id', $completed->id)->where('doc_type', 'sertifikat')->where('tte_status', 'signed')->count())->toBe(10);

    $closing = $activity('DUMMY-PENUTUPAN-1');
    expect($list($closing)->status)->toBe('verified')
        ->and($list($closing)->payment_proof_path)->not->toBeNull()
        ->and($closing->final_report_status)->toBe('submitted')
        ->and(DB::table('graduation_results')->where('activity_id', $closing->id)->where('locked', false)->count())->toBe(10);

    $running = $activity('DUMMY-BERJALAN-1');
    expect(DB::table('evaluations_and_tasks')->where('activity_id', $running->id)->where('status', 'submitted')->count())->toBe(6)
        ->and(DB::table('tte_documents')->where('activity_id', $running->id)->where('doc_type', 'surat_pemanggilan')->where('tte_status', 'signed')->count())->toBe(10);

    $statuses = $activity('DUMMY-PROGRAM-LURING-1')->applications()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
    expect($statuses)->toEqual(['active_participant' => 10, 'submitted' => 3, 'valid' => 3]);

    $counts = fn () => collect(['users', 'user_roles', 'gtk_profiles', 'activities', 'applications', 'class_sessions', 'attendance_records', 'evaluations_and_tasks', 'tte_documents', 'activity_documents', 'budget_lines', 'financial_claims', 'nominative_items', 'graduation_results', 'financial_profiles'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
    $before = $counts();
    $this->seed(DataLengkapSeeder::class);
    expect($counts())->toBe($before);
});

it('refuses to run in production or without a password', function () {
    config(['sipk.seed.default_password' => '']);
    expect(fn () => $this->seed(DataLengkapSeeder::class))->toThrow(RuntimeException::class);

    config(['sipk.seed.default_password' => 'KataSandiUji2026']);
    app()->detectEnvironment(fn () => 'production');
    try {
        expect(fn () => app(DataLengkapSeeder::class)->run())->toThrow(RuntimeException::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
    expect(User::count())->toBe(0);
});
