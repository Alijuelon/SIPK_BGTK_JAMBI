<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function flowUser(array $attrs = []): User
{
    $user = User::factory()->create($attrs);
    $user->roles()->create(['role' => 'peserta']);

    return $user;
}

function flowSchool(string $levelCode = 'SD', string $regionName = 'Kota Bandung'): array
{
    $levelId = DB::table('education_levels')->insertGetId([
        'name' => 'Jenjang '.uniqid(), 'code' => $levelCode, 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $regionId = DB::table('regions')->insertGetId([
        'name' => $regionName, 'code' => '32.'.rand(10, 99), 'type' => 'city', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $schoolName = 'SDN '.rand(1, 99);
    $schoolId = DB::table('schools')->insertGetId([
        'name' => $schoolName, 'npsn' => (string) rand(20000000, 20999999),
        'region_id' => $regionId, 'education_level_id' => $levelId,
        'status' => 'active', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['school_id' => $schoolId, 'school_name' => $schoolName, 'level_id' => $levelId, 'region_id' => $regionId];
}

it('shows the master profile page and stores GTK and financial data', function () {
    $user = flowUser();

    $this->actingAs($user)->get('/settings/master-profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/MasterProfile'));

    $this->actingAs($user)->patch('/settings/master-profile', [
        'nik' => '3273010101760001',
        'nuptk' => '1111111111111111',
        'employment_status' => 'PNS',
        'rank_grade' => 'IV/a',
        'position' => 'Guru Kelas',
        'subject' => 'Matematika',
        'bank_name' => 'Bank Jabar Banten',
        'account' => '1234567890',
        'npwp' => '09.876.54.3',
        'recipient_tax_status' => 'asn_gol_3',
    ])->assertRedirect();

    $gtk = DB::table('gtk_profiles')->where('user_id', $user->id)->first();
    expect($gtk)->not->toBeNull();
    expect(Crypt::decryptString($gtk->nik_encrypted))->toBe('3273010101760001');
    expect($gtk->position)->toBe('Guru Kelas');

    $finance = DB::table('financial_profiles')->where('user_id', $user->id)->first();
    expect($finance)->not->toBeNull();
    expect($finance->verification_status)->toBe('unverified');
    expect(Crypt::decryptString($finance->account_number_encrypted))->toBe('1234567890');
});

it('resets financial verification when the master profile finance data changes', function () {
    $user = flowUser();
    DB::table('financial_profiles')->insert([
        'user_id' => $user->id,
        'recipient_type' => 'peserta',
        'bank_name' => 'BCA',
        'recipient_tax_status' => 'asn_gol_3',
        'verification_status' => 'verified',
        'verified_by' => null,
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)->patch('/settings/master-profile', [
        'bank_name' => 'BRI',
    ])->assertRedirect();

    $finance = DB::table('financial_profiles')->where('user_id', $user->id)->first();
    expect($finance->verification_status)->toBe('unverified');
    expect($finance->verified_at)->toBeNull();
});

it('prefills the registration wizard from the master profile', function () {
    $user = flowUser();
    $school = flowSchool();
    DB::table('gtk_profiles')->insert([
        'user_id' => $user->id,
        'name' => $user->name,
        'nuptk' => '2222222222222222',
        'employment_status' => 'PNS',
        'rank_grade' => 'III/a',
        'school_id' => $school['school_id'],
        'nik_encrypted' => Crypt::encryptString('3273010101760002'),
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activity = Activity::factory()->open()->create();

    $this->actingAs($user)->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Wizard')
            ->where('masterPrefill.nik', '3273010101760002')
            ->where('masterPrefill.asn_status', 'PNS')
            ->where('masterPrefill.grade', 'III/a')
            ->where('masterPrefill.school', $school['school_name']));
});

it('blocks registration when the master profile does not match activity targets', function () {
    $user = flowUser();
    $school = flowSchool('SD', 'Kota Bandung');
    DB::table('gtk_profiles')->insert([
        'user_id' => $user->id,
        'name' => $user->name,
        'school_id' => $school['school_id'],
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $mismatch = Activity::factory()->open()->create([
        'targets' => [['level' => 'SMP', 'region' => 'Kabupaten Bogor', 'gtk_type' => 'Guru']],
    ]);
    $this->actingAs($user)->get("/kegiatan/{$mismatch->id}/daftar")->assertStatus(422);

    $match = Activity::factory()->open()->create([
        'targets' => [['level' => 'SD', 'region' => '', 'gtk_type' => '']],
    ]);
    $this->actingAs($user)->get("/kegiatan/{$match->id}/daftar")->assertOk();

    $empty = Activity::factory()->open()->create(['targets' => null]);
    $this->actingAs($user)->get("/kegiatan/{$empty->id}/daftar")->assertOk();
});

it('exchanges an invitation code for invitation-only activities', function () {
    $user = flowUser();
    $activity = Activity::factory()->open()->create(['registration_mode' => 'invitation']);

    // Tanpa undangan: diarahkan ke gate kode undangan.
    $this->actingAs($user)->get("/kegiatan/{$activity->id}/daftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Applications/InvitationGate'));

    // Kode salah ditolak dengan pesan.
    $this->actingAs($user)->post("/kegiatan/{$activity->id}/kode-undangan", ['code' => 'SALAH'])
        ->assertRedirect()
        ->assertSessionHasErrors('code');

    // Kode benar (case-insensitive) terikat ke user lalu mengarahkan kembali ke formulir.
    DB::table('activity_invitations')->insert([
        'activity_id' => $activity->id,
        'identifier' => 'UNDG-001',
        'status' => 'invited',
        'quota' => 5,
        'used_count' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)->post("/kegiatan/{$activity->id}/kode-undangan", ['code' => 'undg-001'])
        ->assertRedirect("/kegiatan/{$activity->id}/daftar");

    $row = DB::table('activity_invitations')->where('activity_id', $activity->id)->first();
    expect($row->user_id)->toBe($user->id);
    expect($row->status)->toBe('used');
});

it('saves the new registration fields on the draft', function () {
    $user = flowUser();
    $application = Application::factory()->create([
        'user_id' => $user->id,
        'status' => 'draft',
    ]);

    $this->actingAs($user)->post("/pendaftaran/{$application->id}/simpan", [
        'name' => $user->name,
        'class_choice' => 'Rombongan B',
        'departure_point' => 'Kantor BGTK Jambi',
        'emergency_contact' => 'Ibu Siti 081234567890',
    ])->assertRedirect();

    $profile = $application->profile()->first();
    expect($profile->class_choice)->toBe('Rombongan B');
    expect($profile->departure_point)->toBe('Kantor BGTK Jambi');
    expect($profile->emergency_contact)->toBe('Ibu Siti 081234567890');
});

it('renders prefilled document templates and rejects unknown types', function () {
    $user = flowUser();
    $application = Application::factory()->create([
        'user_id' => $user->id,
        'status' => 'draft',
    ]);

    $response = $this->actingAs($user)->get("/pendaftaran/{$application->id}/template/biodata");
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($user)->get("/pendaftaran/{$application->id}/template/tidak-ada")->assertNotFound();

    $other = flowUser();
    $this->actingAs($other)->get("/pendaftaran/{$application->id}/template/biodata")->assertForbidden();
});

it('shows the participant card only after selection and exposes public verification', function () {
    $user = flowUser();
    $activity = Activity::factory()->open()->create();
    $application = Application::factory()->create([
        'user_id' => $user->id,
        'activity_id' => $activity->id,
        'status' => 'draft',
    ]);

    // Draf belum punya kartu.
    $this->actingAs($user)->get("/pendaftaran/{$application->id}/kartu")->assertStatus(422);

    $application->update(['status' => 'selected', 'registration_code' => 'REG-TEST-000001']);

    $this->actingAs($user)->get("/pendaftaran/{$application->id}/kartu")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/Card')
            ->where('application.registration_code', 'REG-TEST-000001')
            ->where('application.verify_url', url('/kartu-verifikasi/REG-TEST-000001')));

    // Verifikasi publik tanpa login.
    $this->get('/kartu-verifikasi/REG-TEST-000001')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/CardVerify')
            ->where('application.participant_name', $user->name));

    $this->get('/kartu-verifikasi/KODE-PALSU')->assertNotFound();
});