<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use App\Support\PanitiaPosition;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function uatUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('sends budget lines to the finance index page', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = uatUser('panitia.keuangan@sipk.test');

    $this->actingAs($keuangan)
        ->get("/kegiatan/{$activity->id}/keuangan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Finance/Index')
            ->has('budget')
            ->where('budget.0.activity_id', $activity->id));
});

it('shows only panitia and narasumber attendance in the finance section', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = uatUser('panitia.keuangan@sipk.test');
    $session = DB::table('class_sessions')->where('activity_id', $activity->id)->orderBy('id')->value('id');
    $pjId = DB::table('users')->where('email', 'panitia.pj@sipk.test')->value('id');

    DB::table('session_attendees')->insert([
        'class_session_id' => $session,
        'user_id' => $pjId,
        'attendee_type' => 'panitia',
        'status' => 'present',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($keuangan)
        ->get("/panitia/kegiatan/{$activity->id}?menu=keuangan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/ActivityDetail')
            ->has('section.attendees', 1)
            ->where('section.attendees.0.attendee_type', 'panitia')
            ->where('section.attendees.0.status', 'present')
            ->where('section.attendees.0.user_name', 'Panitia Penanggung Jawab'));
});

it('checks commitment against an umum budget line and records commitments', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('status', 'open')->firstOrFail();
    DB::table('budget_lines')->where('activity_id', $activity->id)->update([
        'component_type' => 'umum',
        'ceiling' => 100000000,
        'committed' => 0,
        'realized' => 0,
    ]);

    $panitia = uatUser('panitia.ketua@sipk.test');
    $keuangan = uatUser('panitia.keuangan@sipk.test');
    $app = Application::where('activity_id', $activity->id)->firstOrFail();

    $this->actingAs($panitia)
        ->post("/panitia/kegiatan/{$activity->id}/usulan-seleksi", [
            'selected_ids' => [$app->id],
            'note' => 'Usulan komitmen',
        ])
        ->assertRedirect();

    $proposalId = DB::table('selection_proposals')->where('activity_id', $activity->id)->value('id');

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/usulan/{$proposalId}/cek-komitmen")
        ->assertRedirect();

    $proposal = DB::table('selection_proposals')->where('id', $proposalId)->first();
    expect($proposal->commitment_status)->toBe('committed');
    expect((float) $proposal->committed_total)->toBeGreaterThan(0);

    $commitments = DB::table('budget_commitments')->where('selection_proposal_id', $proposalId)->get();
    expect($commitments)->not->toBeEmpty();
    expect($commitments->sum('amount'))->toEqual((float) $proposal->committed_total);

    $committed = (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('committed');
    expect($committed)->toEqual((float) $proposal->committed_total);

    expect(DB::table('notification_logs')
        ->where('event', 'selection.commitment_checked')
        ->exists())->toBeTrue();
});

it('shows draft status on the first visit to the registration wizard', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $activity->update([
        'registration_opens_at' => now()->subDay()->toDateString(),
        'registration_closes_at' => now()->addDay()->toDateString(),
    ]);

    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->create(['role' => 'peserta']);

    $this->actingAs($user)
        ->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Wizard')
            ->where('application.status', 'draft'));
});

it('allows admin_bgtk to view the official document page of an activity', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $admin = uatUser('admin.bgtk@sipk.test');

    $this->actingAs($admin)
        ->get("/kegiatan/{$activity->id}/surat")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OfficialDocuments/Index')
            ->has('recipients')
            ->has('applications'));
});

it('adds the paid nominative net total to budget realized', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = uatUser('panitia.keuangan@sipk.test');

    $lineBefore = DB::table('budget_lines')->where('activity_id', $activity->id)->orderBy('id')->first();
    $realizedBefore = (float) $lineBefore->realized;

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertRedirect("/kegiatan/{$activity->id}/keuangan/nominatif");

    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
    expect($list)->not->toBeNull();

    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])->assertRedirect();
    DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => 'TRF-TEST-003']);
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])->assertRedirect();

    $lineAfter = DB::table('budget_lines')->where('id', $list->budget_line_id)->first();
    expect((float) $lineAfter->realized)->toEqual(round($realizedBefore + (float) $list->total_net, 2));
});

it('gives panitia.keuangan the panitia role with posisi keuangan and access to finance pages of assigned activities', function () {
    $this->seed(DatabaseSeeder::class);

    $panitiaKeuangan = uatUser('panitia.keuangan@sipk.test');
    expect($panitiaKeuangan->hasRole('panitia'))->toBeTrue();
    expect($panitiaKeuangan->hasRole('keuangan'))->toBeFalse();

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    expect(PanitiaPosition::isKeuangan($panitiaKeuangan, $activity->id))->toBeTrue();

    $this->actingAs($panitiaKeuangan)
        ->get("/kegiatan/{$activity->id}/keuangan")
        ->assertOk();

    $this->actingAs($panitiaKeuangan)
        ->get('/panitia/keuangan')
        ->assertOk();
});
