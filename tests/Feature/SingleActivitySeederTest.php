<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\SingleActivitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('replaces activity data while preserving existing user accounts and roles', function () {
    $admin = User::factory()->create(['email' => 'admin-bgtk-seed@test.local']);
    $admin->roles()->create(['role' => 'admin_bgtk', 'created_at' => now(), 'updated_at' => now()]);
    $facilitator = User::factory()->create(['email' => 'facilitator-seed@test.local']);
    $facilitator->roles()->create(['role' => 'fasilitator', 'created_at' => now(), 'updated_at' => now()]);
    $committee = collect(range(1, 4))->map(function (int $i) {
        $user = User::factory()->create(['email' => "committee{$i}-seed@test.local"]);
        $user->roles()->create(['role' => 'panitia', 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    });
    $participants = collect(range(1, 12))->map(function (int $i) {
        $user = User::factory()->create(['email' => "participant{$i}@test.local"]);
        $user->roles()->create(['role' => 'peserta', 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    });
    Activity::factory()->count(2)->create();
    $userIds = User::query()->orderBy('id')->pluck('id')->all();
    $roles = DB::table('user_roles')->orderBy('user_id')->orderBy('role')->get(['user_id', 'role'])->toArray();

    app(SingleActivitySeeder::class)->run();

    expect(Activity::count())->toBe(1)
        ->and(Activity::query()->value('status'))->toBe('ongoing')
        ->and(DB::table('applications')->count())->toBe(12)
        ->and(DB::table('activity_classes')->count())->toBe(2)
        ->and(DB::table('class_sessions')->count())->toBe(6)
        ->and(DB::table('application_profiles')->count())->toBe(12)
        ->and(DB::table('application_documents')->count())->toBeGreaterThanOrEqual(12)
        ->and(DB::table('application_reviews')->count())->toBeGreaterThan(0)
        ->and(DB::table('selection_proposals')->count())->toBe(1)
        ->and(DB::table('selection_items')->count())->toBe(12)
        ->and(DB::table('assessment_settings')->count())->toBe(3)
        ->and(DB::table('assessment_questions')->count())->toBeGreaterThan(0)
        ->and(DB::table('question_options')->count())->toBeGreaterThan(0)
        ->and(DB::table('evaluation_answers')->count())->toBeGreaterThan(0)
        ->and(DB::table('survey_completions')->count())->toBeGreaterThan(0)
        ->and(DB::table('survey_responses')->count())->toBeGreaterThan(0)
        ->and(DB::table('activity_score_settings')->count())->toBe(1)
        ->and(DB::table('class_tasks')->count())->toBeGreaterThan(0)
        ->and(DB::table('task_definitions')->count())->toBe(2)
        ->and(DB::table('learning_materials')->count())->toBeGreaterThan(0)
        ->and(DB::table('attendance_records')->count())->toBeGreaterThan(0)
        ->and(DB::table('financial_claims')->count())->toBeGreaterThan(0)
        ->and(DB::table('financial_claim_receipts')->count())->toBeGreaterThan(0)
        ->and(DB::table('financial_claim_histories')->count())->toBeGreaterThan(0)
        ->and(DB::table('budget_commitments')->count())->toBeGreaterThan(0)
        ->and(DB::table('nominative_lists')->count())->toBe(1)
        ->and(DB::table('nominative_items')->count())->toBeGreaterThan(0)
        ->and(DB::table('task_submissions')->count())->toBeGreaterThan(0)
        ->and(DB::table('rtl_reports')->count())->toBeGreaterThan(0)
        ->and(DB::table('rtl_attachments')->count())->toBeGreaterThan(0)
        ->and(DB::table('rtl_reminders')->count())->toBeGreaterThan(0)
        ->and(DB::table('certificates')->count())->toBeGreaterThan(0)
        ->and(DB::table('archive_bundles')->count())->toBe(1)
        ->and(DB::table('attendance_audits')->count())->toBeGreaterThan(0)
        ->and(DB::table('attendance_confirmations')->count())->toBeGreaterThan(0)
        ->and(DB::table('session_attendees')->count())->toBeGreaterThan(0)
        ->and(DB::table('facilitator_recap_submissions')->count())->toBe(2)
        ->and(DB::table('outgoing_mail_registers')->count())->toBeGreaterThan(0)
        ->and(DB::table('graduation_results')->count())->toBe(1)
        ->and(DB::table('tte_documents')->where('doc_type', 'sertifikat')->count())->toBeGreaterThan(0);


    expect(User::whereIn('id', $participants->pluck('id'))->count())->toBe(12)
        ->and(DB::table('user_roles')->whereIn('user_id', $participants->pluck('id'))->where('role', 'peserta')->count())->toBe(12)
        ->and(User::whereKey($admin->id)->exists())->toBeTrue()
        ->and(User::whereKey($facilitator->id)->exists())->toBeTrue()
        ->and(User::whereIn('id', $committee->pluck('id'))->count())->toBe(4)
        ->and(DB::table('activity_class_members')->distinct('user_id')->count('user_id'))->toBe(12)
        ->and(User::query()->orderBy('id')->pluck('id')->all())->toBe($userIds)
        ->and(DB::table('user_roles')->orderBy('user_id')->orderBy('role')->get(['user_id', 'role'])->toArray())->toEqual($roles);

    app(SingleActivitySeeder::class)->run();

    expect(Activity::count())->toBe(1)
        ->and(DB::table('applications')->count())->toBe(12)
        ->and(DB::table('activity_class_members')->distinct('user_id')->count('user_id'))->toBe(12)
        ->and(DB::table('outgoing_mail_registers')->whereNotNull('activity_id')->count())->toBe(1)
        ->and(User::query()->orderBy('id')->pluck('id')->all())->toBe($userIds)
        ->and(DB::table('user_roles')->orderBy('user_id')->orderBy('role')->get(['user_id', 'role'])->toArray())->toEqual($roles);
});
