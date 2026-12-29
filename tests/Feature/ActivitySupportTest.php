<?php

use App\Models\Activity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function supportUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('uploads, lists, downloads, and deletes activity documents with audit trails', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('private');

    $activity = Activity::where('status', 'open')->firstOrFail();
    $ketua = supportUser('panitia.ketua@sipk.test');
    $peserta = supportUser('peserta@sipk.test');

    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Operations')
            ->where('canManage', true)
            ->has('documents', 0)
            ->has('logistics', 0));

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/dokumen", [
            'category' => 'kak',
            'title' => 'KAK Kegiatan',
            'notes' => 'Draf awal',
            'file' => UploadedFile::fake()->create('kak.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $row = DB::table('activity_documents')->where('activity_id', $activity->id)->first();
    expect($row)->not->toBeNull()
        ->and($row->category)->toBe('kak')
        ->and($row->title)->toBe('KAK Kegiatan')
        ->and($row->original_name)->toBe('kak.pdf')
        ->and($row->sha256)->not->toBeNull();

    Storage::disk('private')->assertExists($row->path);
    expect(DB::table('audit_logs')->where('event', 'activity_document.uploaded')->exists())->toBeTrue();

    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Operations')
            ->has('documents', 1)
            ->where('documents.0.title', 'KAK Kegiatan'));

    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/dokumen/{$row->id}/unduh")->assertOk();
    expect(DB::table('audit_logs')->where('event', 'activity_document.downloaded')->exists())->toBeTrue();

    $this->actingAs($peserta)->get("/kegiatan/{$activity->id}/operasional")->assertForbidden();
    $this->actingAs($peserta)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'tor',
        'title' => 'TOR',
        'file' => UploadedFile::fake()->create('tor.pdf', 80, 'application/pdf'),
    ])->assertForbidden();

    $this->actingAs($ketua)->delete("/kegiatan/{$activity->id}/dokumen/{$row->id}")->assertRedirect();
    expect(DB::table('activity_documents')->where('id', $row->id)->exists())->toBeFalse();
    Storage::disk('private')->assertMissing($row->path);
    expect(DB::table('audit_logs')->where('event', 'activity_document.deleted')->exists())->toBeTrue();
});

it('rejects unsupported document types on activity document upload', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('private');

    $activity = Activity::where('status', 'open')->firstOrFail();
    $ketua = supportUser('panitia.ketua@sipk.test');

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/dokumen", [
            'category' => 'kak',
            'title' => 'Berkas Berbahaya',
            'file' => UploadedFile::fake()->create('skrip.php', 10, 'text/x-php'),
        ])
        ->assertSessionHasErrors('file');

    expect(DB::table('activity_documents')->where('activity_id', $activity->id)->exists())->toBeFalse();
});

it('creates and deletes activity logistics needs', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $ketua = supportUser('panitia.ketua@sipk.test');

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/logistik", [
            'category' => 'ruangan',
            'item_name' => 'Ruang Kelas A',
            'quantity' => 2,
            'unit' => 'ruang',
            'notes' => 'Gedung utama',
        ])
        ->assertRedirect();

    $item = DB::table('activity_logistics')->where('activity_id', $activity->id)->first();
    expect($item)->not->toBeNull()
        ->and($item->category)->toBe('ruangan')
        ->and((int) $item->quantity)->toBe(2)
        ->and(DB::table('audit_logs')->where('event', 'activity_logistic.created')->exists())->toBeTrue();

    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Operations')
            ->has('logistics', 1)
            ->where('logistics.0.item_name', 'Ruang Kelas A'));

    $this->actingAs($ketua)->delete("/kegiatan/{$activity->id}/logistik/{$item->id}")->assertRedirect();
    expect(DB::table('activity_logistics')->where('id', $item->id)->exists())->toBeFalse();
    expect(DB::table('audit_logs')->where('event', 'activity_logistic.deleted')->exists())->toBeTrue();
});

it('creates invitation letters and committee decrees with the new document types', function () {
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('status', 'open')->firstOrFail();
    $ketua = supportUser('panitia.ketua@sipk.test');
    $peserta = supportUser('peserta@sipk.test');
    $fasilitator = supportUser('fasilitator.1@sipk.test');

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'surat_undangan',
            'user_id' => $peserta->id,
        ])
        ->assertRedirect();

    $undangan = DB::table('tte_documents')
        ->where('activity_id', $activity->id)
        ->where('doc_type', 'surat_undangan')
        ->first();
    expect($undangan)->not->toBeNull()
        ->and($undangan->recipient_type)->toBe('peserta');

    $this->actingAs($ketua)
        ->post("/kegiatan/{$activity->id}/surat", [
            'type' => 'sk_panitia',
            'user_id' => $fasilitator->id,
        ])
        ->assertRedirect();

    $sk = DB::table('tte_documents')
        ->where('activity_id', $activity->id)
        ->where('doc_type', 'sk_panitia')
        ->first();
    expect($sk)->not->toBeNull()
        ->and($sk->recipient_type)->toBe('panitia');

    expect(DB::table('document_templates')->where('type', 'surat_undangan')->exists())->toBeTrue();
    expect(DB::table('document_templates')->where('type', 'sk_panitia')->exists())->toBeTrue();
});

it('registers sinde and srikandi integration providers in manual mode', function () {
    $this->seed(DatabaseSeeder::class);

    $superAdmin = supportUser('super.admin@sipk.test');

    foreach (['sinde', 'srikandi'] as $provider) {
        expect(DB::table('integration_settings')->where('provider', $provider)->exists())->toBeTrue();
    }

    $this->actingAs($superAdmin)->get('/super-admin/integrations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SuperAdmin/Integrations')
            ->where('providers', fn ($providers) => collect($providers)->contains('sinde') && collect($providers)->contains('srikandi')));
});
