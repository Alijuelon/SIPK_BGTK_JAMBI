<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function pkScenario(): array
{
    (new DatabaseSeeder)->run();

    $peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
    $activity = Activity::where('status', 'open')->firstOrFail();
    $app = Application::where('activity_id', $activity->id)->where('user_id', $peserta->id)->firstOrFail();

    $other = Activity::factory()->open()->create(['title' => 'Kegiatan Pembanding']);

    $sessionA = ClassSession::create([
        'activity_id' => $activity->id,
        'title' => 'Sesi A',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-a',
    ]);
    $sessionB = ClassSession::create([
        'activity_id' => $other->id,
        'title' => 'Sesi B',
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(2)->addHours(2),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-b',
    ]);

    foreach ([$sessionA, $sessionB] as $session) {
        DB::table('class_session_participants')->insert([
            'class_session_id' => $session->id,
            'user_id' => $peserta->id,
            'application_id' => $app->id,
            'status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('attendance_records')->insert([
            'class_session_id' => $session->id,
            'user_id' => $peserta->id,
            'checked_in_at' => now(),
            'status' => 'present',
            'validation_status' => 'pending',
            'source' => 'qr',
            'method' => 'qr',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach ([$activity, $other] as $act) {
        DB::table('tte_documents')->insert([
            'activity_id' => $act->id,
            'application_id' => $app->id,
            'user_id' => $peserta->id,
            'recipient_type' => 'peserta',
            'source_type' => 'application',
            'source_id' => $app->id,
            'doc_type' => 'sertifikat',
            'document_number' => 'SERT-'.$act->id.'-'.uniqid(),
            'verification_code' => Str::random(32),
            'tte_status' => 'signed',
            'review_status' => 'approved',
            'render_status' => 'rendered',
            'signed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return compact('peserta', 'activity', 'other', 'sessionA', 'sessionB', 'app');
}

it('filters attendance scan sessions by activity', function () {
    $ctx = pkScenario();

    $this->actingAs($ctx['peserta'])
        ->get('/presensi/scan?activity_id='.$ctx['activity']->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Attendance/Scan')
            ->where('sessions', function ($sessions) use ($ctx) {
                $ids = collect($sessions)->pluck('id');

                return $ids->contains($ctx['sessionA']->id) && ! $ids->contains($ctx['sessionB']->id);
            }),
        );
});

it('filters attendance history records by activity', function () {
    $ctx = pkScenario();

    $this->actingAs($ctx['peserta'])
        ->get('/presensi/riwayat?activity_id='.$ctx['other']->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Attendance/History')
            ->where('records', fn ($records) => collect($records)->pluck('class_session_id')->unique()->all() === [$ctx['sessionB']->id]),
        );
});

it('filters my certificates by activity', function () {
    $ctx = pkScenario();

    $this->actingAs($ctx['peserta'])
        ->get('/sertifikat-saya?activity_id='.$ctx['activity']->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Mine')
            ->where('certificates', fn ($certificates) => collect($certificates)->pluck('activity_id')->unique()->all() === [$ctx['activity']->id]),
        );
});

it('keeps the unfiltered view when activity_id is absent', function () {
    $ctx = pkScenario();

    $this->actingAs($ctx['peserta'])
        ->get('/presensi/scan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Attendance/Scan')
            ->where('sessions', fn ($sessions) => collect($sessions)->pluck('id')->intersect([$ctx['sessionA']->id, $ctx['sessionB']->id])->sort()->values()->all() === [$ctx['sessionA']->id, $ctx['sessionB']->id]),
        );
});

it('blocks attendance once the session has ended and hides ended sessions from scan', function () {
    $ctx = pkScenario();
    DB::table('attendance_records')->where('class_session_id', $ctx['sessionA']->id)->delete();
    $ctx['sessionA']->update([
        'starts_at' => now()->subHours(3),
        'ends_at' => now()->subHour(),
    ]);

    $token = app(\App\Services\QrTokenService::class)->token($ctx['sessionA']);

    $this->actingAs($ctx['peserta'])
        ->post("/sesi/{$ctx['sessionA']->id}/presensi", ['token' => $token])
        ->assertStatus(422);

    expect(DB::table('attendance_records')->where('class_session_id', $ctx['sessionA']->id)->exists())->toBeFalse();

    $this->actingAs($ctx['peserta'])
        ->get('/presensi/scan?activity_id='.$ctx['activity']->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Attendance/Scan')
            ->where('sessions', fn ($sessions) => ! collect($sessions)->pluck('id')->contains($ctx['sessionA']->id)));
});
