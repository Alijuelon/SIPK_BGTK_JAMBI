<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\CompletedActivitySeeder;
use Database\Seeders\DummyResetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['sipk.seed.default_password' => 'PasswordUji123!']);
    config(['sipk.seed.seed_two_factor' => false]);
    Storage::fake('private');
});

it('adds a completed activity linked to existing role accounts and participants', function () {
    $this->seed(DummyResetSeeder::class);
    $activityCount = Activity::count();

    $this->seed(CompletedActivitySeeder::class);

    $completed = Activity::where('code', CompletedActivitySeeder::ACTIVITY_CODE)->firstOrFail();
    $committee = DB::table('activity_committees')
        ->join('user_roles', 'user_roles.user_id', '=', 'activity_committees.user_id')
        ->where('activity_committees.activity_id', $completed->id)
        ->where('user_roles.role', 'panitia')
        ->pluck('activity_committees.position')
        ->sort()
        ->values()
        ->all();

    expect($completed->status)->toBe('completed')
        ->and($completed->completed_at)->not->toBeNull()
        ->and($completed->approval_status)->toBe('approved')
        ->and($committee)->toBe(['anggota', 'ketua', 'keuangan', 'pj'])
        ->and(Activity::count())->toBe($activityCount + 1)
        ->and(DB::table('applications')->where('activity_id', $completed->id)->count())->toBe(12)
        ->and(DB::table('applications')->where('activity_id', $completed->id)->where('status', 'passed')->count())->toBe(12)
        ->and(DB::table('graduation_results')->where('activity_id', $completed->id)->where('result', 'passed')->count())->toBe(12)
        ->and(DB::table('tte_documents')->where('activity_id', $completed->id)->where('doc_type', 'sertifikat')->where('tte_status', 'signed')->count())->toBe(12)
        ->and(DB::table('class_sessions')->where('activity_id', $completed->id)->count())->toBe(3)
        ->and(DB::table('class_sessions')->where('activity_id', $completed->id)->whereNotNull('facilitator_id')->count())->toBe(3)
        ->and(DB::table('activity_documents')->where('activity_id', $completed->id)->count())->toBe(5)
        ->and(DB::table('financial_claims')->where('activity_id', $completed->id)->count())->toBe(1)
        ->and(DB::table('nominative_items')->whereIn('list_id', DB::table('nominative_lists')->where('activity_id', $completed->id)->pluck('id'))->count())->toBe(13)
        ->and(DB::table('session_attendees as sa')
            ->join('user_roles as ur', 'ur.user_id', '=', 'sa.user_id')
            ->whereIn('sa.class_session_id', DB::table('class_sessions')->where('activity_id', $completed->id)->pluck('id'))
            ->where('ur.role', 'peserta')
            ->where('sa.attendee_type', 'panitia')
            ->count())->toBe(0);

    $this->seed(CompletedActivitySeeder::class);

    expect(Activity::where('code', CompletedActivitySeeder::ACTIVITY_CODE)->count())->toBe(1)
        ->and(Activity::count())->toBe($activityCount + 1);
});
