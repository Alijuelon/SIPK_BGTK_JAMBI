<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function auditUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('lets panitia keuangan verify and pay the nominative list without separation of duties', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = auditUser('panitia.keuangan@sipk.test');
    $ketua = auditUser('panitia.ketua@sipk.test');

    $this->actingAs($keuangan)
        ->post("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertRedirect("/kegiatan/{$activity->id}/keuangan/nominatif");

    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    // Panitia non-keuangan tidak boleh mengubah status nominatif.
    $this->actingAs($ketua)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])
        ->assertForbidden();

    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])
        ->assertRedirect();
    expect(DB::table('nominative_lists')->where('id', $list->id)->value('status'))->toBe('verified');

    // Tanpa bukti bayar, status paid ditolak.
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])
        ->assertStatus(422);

    DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => 'TRF-TEST-001']);
    $this->actingAs($keuangan)
        ->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])
        ->assertRedirect();
    expect(DB::table('nominative_lists')->where('id', $list->id)->value('status'))->toBe('paid');
});

it('releases open commitments and records realized amount when nominative is paid', function () {
    $this->seed(DatabaseSeeder::class);
    DB::table('tariff_rates')->update(['effective_from' => now()->subMonth()->toDateString()]);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $keuangan = auditUser('panitia.keuangan@sipk.test');

    $commitments = DB::table('budget_commitments')->where('activity_id', $activity->id)->where('status', 'committed')->get();
    $committedAmount = (float) $commitments->sum('amount');
    expect($committedAmount)->toBeGreaterThan(0);
    $committedBefore = (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('committed');
    $realizedBefore = (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('realized');

    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/keuangan/nominatif")->assertRedirect();
    $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->firstOrFail();

    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])->assertRedirect();
    DB::table('nominative_lists')->where('id', $list->id)->update(['payment_reference' => 'TRF-TEST-002']);
    $this->actingAs($keuangan)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'paid'])->assertRedirect();

    $committedAfter = (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('committed');
    $realizedAfter = (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('realized');
    expect($committedAfter)->toEqual(round(max(0, $committedBefore - $committedAmount), 2));
    expect($realizedAfter)->toEqual(round($realizedBefore + (float) $list->total_net, 2));
    expect(DB::table('budget_commitments')->where('activity_id', $activity->id)->where('status', 'committed')->count())->toBe(0);
    expect(DB::table('budget_commitments')->where('activity_id', $activity->id)->where('status', 'realized')->count())->toBe($commitments->count());
});

it('computes claim tax from the active tax rule matching the recipient status', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $peserta = auditUser('peserta@sipk.test');
    $activity->update(['claim_opens_at' => null, 'claim_closes_at' => null]);

    DB::table('financial_profiles')->updateOrInsert(
        ['user_id' => $peserta->id],
        [
            'recipient_type' => 'peserta',
            'recipient_tax_status' => 'non_asn_non_npwp',
            'bank_name' => 'Bank Uji',
            'account_holder' => $peserta->name,
            'verification_status' => 'valid',
            'updated_at' => now(),
            'created_at' => now(),
        ],
    );

    $this->actingAs($peserta)->post("/kegiatan/{$activity->id}/keuangan/klaim", [
        'amount' => 500000,
        'routes' => [['from' => 'Garut', 'to' => 'Bandung', 'amount' => 500000]],
    ])->assertRedirect();

    $claim = DB::table('financial_claims')->where('activity_id', $activity->id)->where('user_id', $peserta->id)->latest('id')->firstOrFail();
    expect((float) $claim->tax_amount)->toEqual(round(500000 * 0.022, 2));
    expect((float) $claim->net_amount)->toEqual(round(500000 - 11000, 2));
});

it('restricts participant selection and proposal to pj or ketua panitia', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $app = Application::where('activity_id', $activity->id)->where('status', 'valid')->first();

    if (! $app) {
        $applicant = User::factory()->create(['is_active' => true]);
        $applicant->roles()->create(['role' => 'peserta']);
        $app = Application::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $applicant->id,
            'status' => 'valid',
        ]);
    }

    $anggota = auditUser('panitia.anggota@sipk.test');
    $ketua = auditUser('panitia.ketua@sipk.test');

    $this->actingAs($anggota)
        ->post("/panitia/pendaftaran/{$app->id}/seleksi", ['status' => 'selected'])
        ->assertForbidden();
    $this->actingAs($anggota)
        ->post("/panitia/kegiatan/{$activity->id}/usulan-seleksi", ['selected_ids' => [$app->id]])
        ->assertForbidden();

    $this->actingAs($ketua)
        ->post("/panitia/kegiatan/{$activity->id}/usulan-seleksi", ['selected_ids' => [$app->id]])
        ->assertRedirect();
});

it('scopes the nominative index to activities assigned to finance staff', function () {
    $this->seed(DatabaseSeeder::class);

    $staf = auditUser('panitia.keuangan@sipk.test');
    $newActivity = Activity::factory()->create(['title' => 'Kegiatan Belum Ditugaskan', 'status' => 'open']);

    $this->actingAs($staf)
        ->get('/nominatif')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Finance/NominativeIndex')
            ->where('activities', fn ($activities) => collect($activities)->pluck('id')->doesntContain($newActivity->id)));
});
