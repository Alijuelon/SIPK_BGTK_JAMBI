<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ActivityCommittee;
use App\Models\ClassSession;
use App\Models\User;
use Database\Seeders\DummyResetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function seedDummyReset(): void
{
    config(['sipk.seed.default_password' => 'PasswordUji123!']);
    config(['sipk.seed.seed_two_factor' => false]);
    Storage::fake('private');

    test()->seed(DummyResetSeeder::class);
}

it('keeps super admin and admin bgtk accounts while wiping everything else', function () {
    $keeper = User::factory()->create(['email' => 'super.admin@sipk.test']);
    $keeper->roles()->create(['role' => 'super_admin']);
    $passwordBefore = $keeper->fresh()->password;

    seedDummyReset();

    $stored = User::where('email', 'super.admin@sipk.test')->firstOrFail();
    expect($stored->id)->toBe($keeper->id)
        ->and($stored->password)->toBe($passwordBefore)
        ->and($stored->hasRole('super_admin'))->toBeTrue();
});

it('seeds staff accounts and a pool of peserta accounts with realistic identities', function () {
    seedDummyReset();

    expect(User::count())->toBe(19);

    $expected = [
        'rina.marlina@bgtk.go.id' => 'panitia',
        'dedi.supriadi@bgtk.go.id' => 'panitia',
        'nurul.aini@bgtk.go.id' => 'panitia',
        'agus.setiawan@bgtk.go.id' => 'panitia',
        'hendra.gunawan@bgtk.go.id' => 'fasilitator',
    ];

    foreach ($expected as $email => $role) {
        $user = User::where('email', $email)->firstOrFail();
        expect($user->hasRole($role))->toBeTrue()
            ->and((bool) $user->is_active)->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->tipe_user)->toBe('internal');
    }

    $fasilitator = User::where('email', 'hendra.gunawan@bgtk.go.id')->firstOrFail();
    $profile = DB::table('gtk_profiles')->where('user_id', $fasilitator->id)->first();
    expect($profile)->not->toBeNull()
        ->and($profile->nuptk)->not->toBeNull()
        ->and($profile->nip)->not->toBeNull();

    $peserta = User::where('email', 'dewi.lestari@gmail.com')->firstOrFail();
    expect($peserta->hasRole('peserta'))->toBeTrue()
        ->and((bool) $peserta->is_active)->toBeTrue();
});

it('seeds three activities across the three lifecycle stages with full learning setup', function () {
    seedDummyReset();

    expect(Activity::count())->toBe(3)
        ->and(ActivityClass::count())->toBe(3)
        ->and(ClassSession::count())->toBe(9)
        ->and(ActivityCommittee::count())->toBe(12);

    $statuses = Activity::orderBy('id')->pluck('status')->all();
    expect($statuses)->toBe(['open', 'ongoing', 'completed']);

    foreach (Activity::all() as $activity) {
        expect($activity->committees()->count())->toBe(4)
            ->and($activity->classes()->count())->toBe(1)
            ->and($activity->sessions()->count())->toBe(3);
    }

    $fasilitator = User::where('email', 'hendra.gunawan@bgtk.go.id')->firstOrFail();
    foreach (ClassSession::all() as $session) {
        expect((int) $session->facilitator_id)->toBe((int) $fasilitator->id);
    }
});

it('is idempotent: running twice leaves the same data', function () {
    seedDummyReset();
    seedDummyReset();

    expect(User::count())->toBe(19)
        ->and(Activity::count())->toBe(3)
        ->and(ActivityCommittee::count())->toBe(12)
        ->and(ClassSession::count())->toBe(9)
        ->and(DB::table('applications')->count())->toBe(32)
        ->and(DB::table('tte_documents')->count())->toBeGreaterThan(0);
});

it('fills the open activity with registration flow and early correspondence', function () {
    seedDummyReset();

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $statuses = DB::table('applications')->where('activity_id', $activity->id)->pluck('status');

    expect($statuses->count())->toBe(10)
        ->and($statuses->unique()->sort()->values()->all())->toBe([
            'draft', 'needs_revision', 'selected', 'under_review', 'valid',
        ])
        ->and(DB::table('application_profiles')->whereIn('application_id', DB::table('applications')->where('activity_id', $activity->id)->pluck('id'))->count())->toBe(10)
        ->and(DB::table('participant_status_histories')->whereIn('application_id', DB::table('applications')->where('activity_id', $activity->id)->pluck('id'))->count())->toBe(10)
        ->and(DB::table('tte_documents')->where('activity_id', $activity->id)->where('doc_type', 'sk_panitia')->where('tte_status', 'signed')->count())->toBe(1)
        ->and(DB::table('tte_documents')->where('activity_id', $activity->id)->whereIn('doc_type', ['surat_undangan', 'surat_pemanggilan'])->count())->toBe(2)
        ->and(DB::table('outgoing_mail_registers')->where('activity_id', $activity->id)->count())->toBe(1)
        ->and(DB::table('activity_documents')->where('activity_id', $activity->id)->count())->toBeGreaterThanOrEqual(2);
});

it('fills the ongoing activity with attendance, assessments, RTL and signed duty letters', function () {
    seedDummyReset();

    $activity = Activity::where('code', 'KEG-2026-002')->firstOrFail();

    expect(DB::table('applications')->where('activity_id', $activity->id)->where('status', 'active_participant')->count())->toBe(11)
        ->and(DB::table('applications')->where('activity_id', $activity->id)->where('status', 'withdrawn')->count())->toBe(1)
        ->and(DB::table('class_session_participants')->where('class_session_id', DB::table('class_sessions')->where('activity_id', $activity->id)->orderBy('id')->value('id'))->whereNotNull('checked_in_at')->count())->toBeGreaterThanOrEqual(8)
        ->and(DB::table('assessments')->where('activity_id', $activity->id)->where('type', 'pre_test')->value('status'))->toBe('closed')
        ->and(DB::table('evaluations_and_tasks')->whereIn('assessment_id', DB::table('assessments')->where('activity_id', $activity->id)->where('type', 'pre_test')->pluck('id'))->where('status', 'graded')->count())->toBeGreaterThanOrEqual(8)
        ->and(DB::table('evaluations_and_tasks')->where('activity_id', $activity->id)->where('task_type', 'rtl')->count())->toBeGreaterThanOrEqual(3)
        ->and(DB::table('tte_documents')->where('activity_id', $activity->id)->where('doc_type', 'surat_tugas')->where('tte_status', 'signed')->count())->toBe(1)
        ->and(DB::table('activity_minutes')->where('activity_id', $activity->id)->count())->toBeGreaterThanOrEqual(1);
});

it('fills the completed activity with graduation, recap, certificates, minutes and archive', function () {
    seedDummyReset();

    $activity = Activity::where('code', 'KEG-2026-003')->firstOrFail();

    expect(DB::table('applications')->where('activity_id', $activity->id)->where('status', 'passed')->count())->toBe(7)
        ->and(DB::table('applications')->where('activity_id', $activity->id)->where('status', 'failed')->count())->toBe(2)
        ->and(DB::table('applications')->where('activity_id', $activity->id)->where('status', 'withdrawn')->count())->toBe(1)
        ->and(DB::table('graduation_results')->where('activity_id', $activity->id)->count())->toBe(9)
        ->and(DB::table('facilitator_recap_submissions')->where('activity_id', $activity->id)->count())->toBe(1)
        ->and(DB::table('tte_documents')->where('activity_id', $activity->id)->where('doc_type', 'sertifikat')->where('tte_status', 'signed')->count())->toBe(7)
        ->and(DB::table('evaluations_and_tasks')->where('activity_id', $activity->id)->where('task_type', 'rtl')->where('status', 'graded')->count())->toBe(8)
        ->and(DB::table('evaluations_and_tasks')->where('activity_id', $activity->id)->where('task_type', 'rtl')->where('status', 'revision')->count())->toBe(1)
        ->and(DB::table('tte_documents')->where('activity_id', $activity->id)->whereIn('tte_status', ['signed', 'revoked'])->count())->toBeGreaterThanOrEqual(10)
        ->and(DB::table('outgoing_mail_registers')->where('activity_id', $activity->id)->count())->toBeGreaterThanOrEqual(8)
        ->and(DB::table('activity_minutes')->where('activity_id', $activity->id)->whereNotNull('signed_at')->count())->toBe(3)
        ->and(DB::table('archive_bundles')->where('activity_id', $activity->id)->where('verification_status', 'verified')->count())->toBe(1)
        ->and(DB::table('activity_documents')->where('activity_id', $activity->id)->count())->toBeGreaterThanOrEqual(3);
});

it('stores every referenced dummy file on the private disk', function () {
    seedDummyReset();

    $missing = [];
    foreach (DB::table('activity_documents')->pluck('path') as $path) {
        if (! Storage::disk('private')->exists($path)) {
            $missing[] = $path;
        }
    }
    foreach (DB::table('tte_documents')->whereNotNull('file_path')->pluck('file_path') as $path) {
        if (! Storage::disk('private')->exists($path)) {
            $missing[] = $path;
        }
    }
    foreach (DB::table('application_documents')->pluck('path') as $path) {
        if (! Storage::disk('private')->exists($path)) {
            $missing[] = $path;
        }
    }

    expect($missing)->toBe([]);
});
