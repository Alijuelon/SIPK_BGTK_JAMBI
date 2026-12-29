<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\GraduationResult;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function panitiaMatrixUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

it('enforces the four panitia positions for participants, learning, attendance, operations, and finance', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $session = ClassSession::where('activity_id', $activity->id)->firstOrFail();
    $application = Application::where('activity_id', $activity->id)->firstOrFail();
    DB::table('applications')->where('id', $application->id)->update(['status' => 'submitted', 'updated_at' => now()]);

    $pj = panitiaMatrixUser('panitia.pj@sipk.test');
    $ketua = panitiaMatrixUser('panitia.ketua@sipk.test');
    $anggota = panitiaMatrixUser('panitia.anggota@sipk.test');
    $keuangan = panitiaMatrixUser('panitia.keuangan@sipk.test');

    // Peserta: Anggota verifikasi berkas, Ketua menetapkan, PJ hanya lihat, Keuangan tidak boleh.
    $this->actingAs($keuangan)->get("/panitia/kegiatan/{$activity->id}/pendaftar")->assertForbidden();
    $this->actingAs($pj)->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canLock', false));
    $this->actingAs($pj)->post("/panitia/pendaftaran/{$application->id}/review", ['status' => 'valid'])->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertForbidden();
    $this->actingAs($anggota)->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', false)->where('canLock', false));
    $this->actingAs($ketua)->post("/panitia/pendaftaran/{$application->id}/review", ['status' => 'valid'])->assertForbidden();
    $this->actingAs($anggota)->post("/panitia/pendaftaran/{$application->id}/review", ['status' => 'valid'])->assertRedirect();
    $this->actingAs($anggota)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertForbidden();
    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/pendaftar")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canLock', true));
    DB::table('applications')
        ->where('activity_id', $activity->id)
        ->whereIn('status', ['submitted', 'under_review', 'needs_revision'])
        ->update(['status' => 'rejected', 'updated_at' => now()]);
    DB::table('applications')->where('id', $application->id)->update(['status' => 'selected', 'updated_at' => now()]);
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/kunci-peserta")->assertRedirect();
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/buka-kunci-peserta", ['reason' => 'Koreksi data'])->assertRedirect();

    // Pembelajaran: kelas & sesi dikelola Anggota; PJ, Ketua, dan fasilitator hanya melihat.
    $facilitator = User::findOrFail($session->facilitator_id);
    $this->actingAs($keuangan)->get("/panitia/kegiatan/{$activity->id}/pembelajaran")->assertForbidden();
    $this->actingAs($keuangan)->post("/panitia/kegiatan/{$activity->id}/kelas", ['name' => 'Kelas Uji'])->assertForbidden();
    foreach ([$pj, $ketua] as $viewer) {
        $this->actingAs($viewer)->get("/panitia/kegiatan/{$activity->id}/pembelajaran")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->actingAs($viewer)->post("/panitia/kegiatan/{$activity->id}/kelas", ['name' => 'Kelas Uji'])->assertForbidden();
    }
    $this->actingAs($anggota)->get("/panitia/kegiatan/{$activity->id}/pembelajaran")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', true)->where('canManageMaterials', true));
    $this->actingAs($anggota)->post("/panitia/kegiatan/{$activity->id}/kelas", ['name' => 'Kelas Uji'])->assertRedirect();
    $this->actingAs($facilitator)->get("/panitia/kegiatan/{$activity->id}/pembelajaran")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->actingAs($facilitator)->post("/panitia/kegiatan/{$activity->id}/kelas", ['name' => 'Kelas Fasilitator'])->assertForbidden();

    // Presensi & QR: Anggota mengelola; PJ & Ketua memantau; Keuangan hanya rekap.
    $this->actingAs($keuangan)->get("/sesi/{$session->id}/qr")->assertForbidden();
    $this->actingAs($keuangan)->get("/sesi/{$session->id}/presensi/review")->assertForbidden();
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/presensi/rekap")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canOpenSessions', false));
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/presensi/rekap/export")->assertOk();
    $this->actingAs($keuangan)->post("/sesi/{$session->id}/presensi/manual", [])->assertForbidden();
    foreach ([$pj, $ketua, $anggota] as $viewer) {
        $this->actingAs($viewer)->get("/kegiatan/{$activity->id}/presensi/rekap")->assertOk();
    }
    $this->actingAs($anggota)->get("/sesi/{$session->id}/qr")->assertOk();
    $this->actingAs($pj)->get("/sesi/{$session->id}/qr")->assertForbidden();
    $this->actingAs($ketua)->get("/sesi/{$session->id}/qr")->assertForbidden();
    $this->actingAs($pj)->get("/sesi/{$session->id}/presensi/review")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canValidate', false)->where('canCorrect', false));
    $this->actingAs($pj)->post("/sesi/{$session->id}/presensi/manual", [])->assertForbidden();
    $this->actingAs($ketua)->get("/sesi/{$session->id}/presensi/review")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canValidate', false)->where('canCorrect', false));
    $this->actingAs($anggota)->get("/sesi/{$session->id}/presensi/review")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canValidate', true)->where('canCorrect', true));
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/kelulusan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.can_submit_certificates', true));
    $this->actingAs($ketua)->post("/sesi/{$session->id}/presensi/manual", [])->assertForbidden();
    $this->actingAs($anggota)->post("/sesi/{$session->id}/presensi/manual", [])->assertSessionHasErrors();

    // Dokumen & operasional: semua posisi boleh lihat; pengelola dan peninjau mengikuti kategori dokumen; PJ sahkan notula.
    $this->actingAs($pj)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', false)->where('canReview', true)
            ->where('canSignMinute', true)->where('canManageSpj', false));
    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)->where('canReview', true)
            ->where('canSignMinute', false)->where('canManageSpj', false));
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', true)->where('canReview', false)
            ->where('canSignMinute', false)->where('canManageSpj', false));
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/operasional")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', false)->where('canReview', true)
            ->where('canSignMinute', false)->where('canManageSpj', true));

    $file = fn () => UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf');
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'kak', 'title' => 'KAK PJ', 'file' => $file(),
    ])->assertForbidden();
    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'kak', 'title' => 'KAK Keuangan', 'file' => $file(),
    ])->assertForbidden();
    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'spj', 'title' => 'SPJ Keuangan', 'file' => $file(),
    ])->assertRedirect();
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'kak', 'title' => 'KAK Ketua', 'file' => $file(),
    ])->assertRedirect();
    foreach ([[$ketua, 'dokumentasi'], [$ketua, 'spj'], [$anggota, 'kak'], [$anggota, 'rab'], [$anggota, 'spj']] as [$user, $category]) {
        $this->actingAs($user)->post("/kegiatan/{$activity->id}/dokumen", [
            'category' => $category, 'title' => 'Bukan wewenang', 'file' => $file(),
        ])->assertForbidden();
    }
    $this->actingAs($anggota)->post("/kegiatan/{$activity->id}/dokumen", [
        'category' => 'dokumentasi', 'title' => 'Dokumentasi Anggota', 'file' => $file(),
    ])->assertRedirect();

    $documentId = (int) DB::table('activity_documents')->where('activity_id', $activity->id)->where('title', 'KAK Ketua')->value('id');
    $this->actingAs($anggota)->post("/kegiatan/{$activity->id}/dokumen/{$documentId}/tinjauan", ['review_status' => 'approved'])->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/dokumen/{$documentId}/tinjauan", ['review_status' => 'approved'])->assertRedirect();
    foreach ([$ketua, $keuangan] as $notReviewer) {
        $this->actingAs($notReviewer)->post("/kegiatan/{$activity->id}/dokumen/{$documentId}/tinjauan", ['review_status' => 'approved'])->assertForbidden();
    }
    expect(DB::table('activity_documents')->where('id', $documentId)->value('reviewed_by'))->toBe($pj->id);

    // RAB: disusun Ketua, dilihat PJ & Keuangan, tidak tampil untuk Anggota.
    $rab = ['description' => 'Konsumsi', 'volume' => 10, 'unit_price' => 25000];
    foreach ([$pj, $anggota, $keuangan] as $notPlanner) {
        $this->actingAs($notPlanner)->post("/kegiatan/{$activity->id}/rab", $rab)->assertForbidden();
    }
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/rab", $rab)->assertRedirect();
    $this->actingAs($keuangan)->get("/panitia/kegiatan/{$activity->id}?menu=rab")
        ->assertInertia(fn (Assert $page) => $page->where('section.rabTotal', 250000)->has('section.rabItems', 1));
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/operasional")
        ->assertInertia(fn (Assert $page) => $page->where('canViewRab', false)->has('rabItems', 0));

    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/notula", [
        'type' => 'notula', 'title' => 'Notula Ketua',
    ])->assertForbidden();
    $this->actingAs($anggota)->post("/kegiatan/{$activity->id}/notula", [
        'type' => 'notula', 'title' => 'Notula Uji Matrix',
    ])->assertRedirect();
    $minuteId = (int) DB::table('activity_minutes')->where('activity_id', $activity->id)->where('title', 'Notula Uji Matrix')->value('id');
    foreach ([$ketua, $anggota, $keuangan] as $notSigner) {
        $this->actingAs($notSigner)->post("/kegiatan/{$activity->id}/notula/{$minuteId}/sahkan")->assertForbidden();
    }
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/notula/{$minuteId}/sahkan")->assertRedirect();
    expect(DB::table('activity_minutes')->where('id', $minuteId)->value('signed_at'))->not->toBeNull();

    // Keuangan: Keuangan penuh; PJ & Ketua read-only; Anggota tidak boleh.
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/keuangan")->assertForbidden();
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/keuangan/nominatif")->assertForbidden();
    $this->actingAs($anggota)->get('/nominatif')->assertForbidden();
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', false)->where('canManageFoundation', true));
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/keuangan/nominatif")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', false)->where('canManage', true));
    $this->actingAs($keuangan)->post("/kegiatan/{$activity->id}/keuangan/pagu", [])->assertSessionHasErrors();
    foreach ([$pj, $ketua] as $viewer) {
        $this->actingAs($viewer)->get("/kegiatan/{$activity->id}/keuangan")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canManageFoundation', false));
        $this->actingAs($viewer)->get("/kegiatan/{$activity->id}/keuangan/nominatif")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('isReadOnly', true)->where('canManage', false));
        $this->actingAs($viewer)->get('/nominatif')->assertOk();
        $this->actingAs($viewer)->post("/kegiatan/{$activity->id}/keuangan/pagu", [])->assertForbidden();
        $this->actingAs($viewer)->post("/kegiatan/{$activity->id}/keuangan/nominatif", [])->assertForbidden();
    }

    // Rencana program panitia sudah dihapus.
    foreach ([$pj, $ketua, $anggota, $keuangan] as $user) {
        $this->actingAs($user)->get('/rencana-program')->assertNotFound();
    }
});

it('enforces the four panitia positions for graduation and final report workflow', function () {
    Storage::fake('private');
    $this->seed(DatabaseSeeder::class);

    $activity = Activity::where('code', 'KEG-2026-001')->firstOrFail();
    $completed = Activity::where('code', 'KEG-2026-006')->firstOrFail();
    $pimpinan = panitiaMatrixUser('pimpinan.kasubbag@sipk.test');
    $pj = panitiaMatrixUser('panitia.pj@sipk.test');
    $ketua = panitiaMatrixUser('panitia.ketua@sipk.test');
    $anggota = panitiaMatrixUser('panitia.anggota@sipk.test');
    $keuangan = panitiaMatrixUser('panitia.keuangan@sipk.test');

    // Kelulusan: penetapan oleh Ketua, finalisasi/buka kembali oleh PJ.
    $this->actingAs($pj)->get("/kegiatan/{$activity->id}/kelulusan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions.can_decide', false)
            ->where('permissions.can_finalize', true)
            ->where('permissions.can_reopen', true));
    $this->actingAs($ketua)->get("/kegiatan/{$activity->id}/kelulusan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions.can_decide', true)
            ->where('permissions.can_finalize', false)
            ->where('permissions.can_reopen', false));
    $this->actingAs($keuangan)->get("/kegiatan/{$activity->id}/kelulusan")->assertForbidden();
    $this->actingAs($anggota)->get("/kegiatan/{$activity->id}/kelulusan")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions.can_decide', false)
            ->where('permissions.can_finalize', false)
            ->where('permissions.can_reopen', false));
    foreach ([$anggota, $keuangan] as $readOnly) {
        $this->actingAs($readOnly)->post("/kegiatan/{$activity->id}/kelulusan/massal")->assertForbidden();
        $this->actingAs($readOnly)->post("/kegiatan/{$activity->id}/kelulusan/finalisasi")->assertForbidden();
        $this->actingAs($readOnly)->post("/kegiatan/{$activity->id}/kelulusan/buka-kembali", ['reason' => 'Uji'])->assertForbidden();
    }
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/kelulusan/massal")->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$activity->id}/kelulusan/buka-kembali", ['reason' => 'Uji'])->assertStatus(422);
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/kelulusan/finalisasi")->assertForbidden();
    $this->actingAs($ketua)->post("/kegiatan/{$activity->id}/kelulusan/buka-kembali", ['reason' => 'Uji'])->assertForbidden();
    expect(Gate::forUser($pj)->allows('finalize', [GraduationResult::class, $activity]))->toBeTrue();
    expect(Gate::forUser($pj)->allows('decide', [GraduationResult::class, $activity]))->toBeFalse();
    expect(Gate::forUser($ketua)->allows('decide', [GraduationResult::class, $activity]))->toBeTrue();
    expect(Gate::forUser($ketua)->allows('finalize', [GraduationResult::class, $activity]))->toBeFalse();

    // Laporan akhir: Anggota bantu unggah, Ketua ajukan, PJ setujui internal, Pimpinan sahkan.
    $upload = fn () => UploadedFile::fake()->create('laporan-akhir.pdf', 100, 'application/pdf');
    $this->actingAs($pj)->post("/kegiatan/{$completed->id}/laporan-akhir/unggah", ['file' => $upload()])->assertForbidden();
    $this->actingAs($keuangan)->post("/kegiatan/{$completed->id}/laporan-akhir/unggah", ['file' => $upload()])->assertForbidden();
    $this->actingAs($anggota)->post("/kegiatan/{$completed->id}/laporan-akhir/unggah", ['file' => $upload()])->assertRedirect();
    expect($completed->fresh()->final_report_path)->not->toBeNull();

    $this->actingAs($anggota)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertForbidden();
    $this->actingAs($keuangan)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertForbidden();
    $this->actingAs($ketua)->post("/kegiatan/{$completed->id}/laporan-akhir/ajukan")->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('submitted');

    $this->actingAs($pimpinan)->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")->assertStatus(422);
    $this->actingAs($ketua)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertForbidden();
    $this->actingAs($anggota)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertForbidden();
    $this->actingAs($keuangan)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertForbidden();
    $this->actingAs($pj)->post("/kegiatan/{$completed->id}/laporan-akhir/setujui-internal")->assertRedirect();
    expect($completed->fresh()->final_report_status)->toBe('internally_approved');

    $this->actingAs($pimpinan)->post("/kegiatan/{$completed->id}/laporan-akhir/sahkan")->assertRedirect();
    expect($completed->fresh()->final_report_approved_at)->not->toBeNull();
});
