<?php
/**
 * Data fixture tambahan untuk audit desain lokal (fiktif, hanya environment local).
 * Jalankan: php tests/e2e/design/seed-audit-data.php
 * Idempoten; tidak menghapus data dan tidak memakai migrate:fresh.
 */

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\GraduationResult;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local')) {
    fwrite(STDERR, "Hanya untuk environment local.\n");
    exit(1);
}

$act1 = Activity::where('title', 'Pelatihan Pembelajaran Mendalam SD')->firstOrFail();
$act3 = Activity::where('title', 'Pelatihan Kurikulum Merdeka (Kelulusan)')->firstOrFail();
$admin = User::where('email', 'admin.bgtk@sipk.test')->firstOrFail();
$kasubbag = User::where('email', 'pimpinan.kasubbag@sipk.test')->firstOrFail();
$peserta = User::where('email', 'peserta@sipk.test')->firstOrFail();
$bakso = User::where('email', 'peserta.revisi@sipk.test')->firstOrFail();
$lulus = User::where('email', 'peserta.lulus@sipk.test')->firstOrFail();

// 1. Akun panitia untuk tiap posisi Kepanitiaan
$positions = [
    ['panitia.pj@sipk.test', 'Panitia PJ', 'pj'],
    ['panitia.ketua@sipk.test', 'Panitia Ketua', 'ketua'],
    ['panitia.anggota@sipk.test', 'Panitia Anggota', 'anggota'],
    ['panitia.keuangan@sipk.test', 'Panitia Keuangan', 'keuangan'],
];
foreach ($positions as [$email, $name, $position]) {
    $u = User::where('email', $email)->firstOrFail();
    foreach ([$act1, $act3] as $act) {
        DB::table('activity_committees')->updateOrInsert(
            ['activity_id' => $act->id, 'user_id' => $u->id],
            ['position' => $position, 'updated_at' => now(), 'created_at' => now()],
        );
    }
}

// 2. Pengumuman
foreach ([
    ['Pembukaan Pendaftaran Pelatihan Pembelajaran Mendalam SD', 'pendaftaran-pembukaan-pelatihan-sd', 'Pendaftaran', 'Pendaftaran kegiatan pelatihan guru SD telah dibuka.', 'Pendaftaran dibuka sampai batas waktu yang tertera pada halaman program. Pastikan berkas Surat Tugas diunggah.', now()->subDays(2), 'published', true],
    ['Jadwal Seleksi Berkas Workshop Numerasi SMP', 'jadwal-seleksi-workshop-numerasi', 'Seleksi', 'Seleksi berkas dilakukan setelah kegiatan disetujui.', 'Panitia akan memverifikasi berkas setelah persetujuan pimpinan diterima.', now()->subDay(), 'published', false],
    ['Draf Pengumuman Internal', 'draf-pengumuman-internal', 'Internal', 'Draf yang belum dipublikasikan.', 'Konten draf internal.', null, 'draft', false],
] as [$title, $slug, $category, $summary, $body, $publishedAt, $status, $pinned]) {
    DB::table('announcements')->updateOrInsert(
        ['slug' => $slug],
        ['title' => $title, 'category' => $category, 'summary' => $summary, 'body' => $body, 'published_at' => $publishedAt, 'status' => $status, 'pinned' => $pinned, 'author_id' => $admin->id, 'updated_at' => now(), 'created_at' => now()],
    );
}

// 3. Hasil kelulusan
$app1 = Application::where('activity_id', $act1->id)->where('user_id', $peserta->id)->firstOrFail();
$gradSpecs = [
    [$act3->id, $app1->id, 100, 80, 85, 90, 86.0, 'passed'],
    [$act3->id, Application::where('activity_id', $act3->id)->where('user_id', $lulus->id)->value('id'), 80, 80, 90, 90, 86.0, 'passed'],
    [$act3->id, Application::where('activity_id', $act3->id)->where('user_id', $bakso->id)->value('id'), 60, 75, 85, 85, 82.0, 'failed'],
];
foreach ($gradSpecs as [$activityId, $applicationId, $attendance, $pre, $post, $task, $final, $result]) {
    if (! $applicationId) {
        continue;
    }
    GraduationResult::updateOrCreate(
        ['application_id' => $applicationId],
        [
            'activity_id' => $activityId,
            'attendance_pct' => $attendance,
            'pre_test_score' => $pre,
            'post_test_score' => $post,
            'task_average' => $task,
            'pre_test_weight' => 20,
            'post_test_weight' => 40,
            'task_weight' => 40,
            'final_score' => $final,
            'result' => $result,
            'reason' => $result === 'failed' ? 'Kehadiran di bawah minimal 80%.' : null,
            'decided_by' => $kasubbag->id,
            'decided_at' => now()->subDay(),
            'locked' => true,
            'finalized_at' => now()->subDay(),
            'finalized_by' => $kasubbag->id,
        ],
    );
}
// Pastikan app pada activity 1 juga punya hasil lulus (kegiatan sudah difinalisasi)
GraduationResult::updateOrCreate(
    ['application_id' => $app1->id],
    [
        'activity_id' => $act1->id,
        'attendance_pct' => 100, 'pre_test_score' => 80, 'post_test_score' => 85, 'task_average' => 90,
        'pre_test_weight' => 20, 'post_test_weight' => 40, 'task_weight' => 40, 'final_score' => 86,
        'result' => 'passed', 'decided_by' => $kasubbag->id, 'decided_at' => now()->subDays(2),
        'locked' => true, 'finalized_at' => now()->subDays(2), 'finalized_by' => $kasubbag->id,
    ],
);
DB::table('activities')->where('id', $act1->id)->update([
    'graduation_finalized_at' => now()->subDays(2),
    'graduation_finalized_by' => $kasubbag->id,
    'updated_at' => now(),
]);

// 4. Dokumen TTE (sertifikat & surat) + berkas PDF contoh
$pdfDir = storage_path('app/private/audit-samples');
@mkdir($pdfDir, 0755, true);
$samplePdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
$writePdf = function (string $name) use ($pdfDir, $samplePdf) {
    file_put_contents($pdfDir.'/'.$name, $samplePdf);

    return 'audit-samples/'.$name;
};

$docs = [
    [
        'activity_id' => $act1->id, 'application_id' => $app1->id, 'user_id' => $peserta->id,
        'doc_type' => 'sertifikat', 'document_number' => 'BGTK/SERT/2026/'.$act1->id.'/0001',
        'verification_code' => str_repeat('A1', 20), 'tte_status' => 'signed', 'render_status' => 'rendered',
        'file_name' => 'sertifikat-1.pdf', 'signed_by' => $kasubbag->id, 'signed_at' => now()->subDay(),
        'signer_mode' => 'fake', 'submitted_by' => $kasubbag->id,
    ],
    [
        'activity_id' => $act3->id, 'application_id' => Application::where('activity_id', $act3->id)->where('user_id', $lulus->id)->value('id'),
        'user_id' => $lulus->id,
        'doc_type' => 'sertifikat', 'document_number' => 'BGTK/SERT/2026/'.$act3->id.'/0001',
        'verification_code' => str_repeat('B2', 20), 'tte_status' => 'signed', 'render_status' => 'rendered',
        'file_name' => 'sertifikat-2.pdf', 'signed_by' => $kasubbag->id, 'signed_at' => now()->subDay(),
        'signer_mode' => 'fake', 'submitted_by' => $kasubbag->id,
    ],
    [
        'activity_id' => $act3->id, 'application_id' => Application::where('activity_id', $act3->id)->where('user_id', $bakso->id)->value('id'),
        'user_id' => $bakso->id,
        'doc_type' => 'sertifikat', 'document_number' => 'BGTK/SERT/2026/'.$act3->id.'/0002',
        'verification_code' => str_repeat('C3', 20), 'tte_status' => 'revoked', 'render_status' => 'rendered',
        'file_name' => 'sertifikat-3.pdf', 'signed_by' => $kasubbag->id, 'signed_at' => now()->subDays(2),
        'revoked_by' => $kasubbag->id, 'revoked_at' => now()->subDay(), 'revocation_reason' => 'Salah data peserta (contoh audit).',
        'signer_mode' => 'fake', 'submitted_by' => $kasubbag->id,
    ],
    [
        'activity_id' => $act1->id, 'application_id' => null, 'user_id' => $peserta->id,
        'doc_type' => 'surat_pemanggilan', 'document_number' => 'BGTK/SPM/2026/'.$act1->id.'/0001',
        'verification_code' => str_repeat('D4', 20), 'tte_status' => 'pending_tte', 'render_status' => 'rendered',
        'file_name' => 'surat-pemanggilan-1.pdf', 'signer_mode' => null, 'submitted_by' => $kasubbag->id,
    ],
];
foreach ($docs as $doc) {
    $filePath = $writePdf($doc['file_name']);
    $row = [
        'activity_id' => $doc['activity_id'],
        'application_id' => $doc['application_id'],
        'user_id' => $doc['user_id'],
        'doc_type' => $doc['doc_type'],
        'document_number' => $doc['document_number'],
        'verification_code' => $doc['verification_code'],
        'verification_url' => url('/sertifikat/verifikasi/'.$doc['verification_code']),
        'file_path' => $filePath,
        'render_status' => $doc['render_status'],
        'rendered_at' => now()->subDays(2),
        'tte_status' => $doc['tte_status'],
        'signer_mode' => $doc['signer_mode'],
        'submitted_by' => $doc['submitted_by'],
        'submitted_at' => now()->subDays(2),
        'locked_at' => now()->subDays(2),
        'signed_by' => $doc['signed_by'] ?? null,
        'signed_at' => $doc['signed_at'] ?? null,
        'signed_file_hash' => isset($doc['signed_by']) ? str_repeat('f', 64) : null,
        'revoked_by' => $doc['revoked_by'] ?? null,
        'revoked_at' => $doc['revoked_at'] ?? null,
        'revocation_reason' => $doc['revocation_reason'] ?? null,
        'updated_at' => now(),
        'created_at' => now(),
    ];
    DB::table('tte_documents')->updateOrInsert(['document_number' => $doc['document_number']], $row);
}

// 5. Profil keuangan (masked) untuk peserta
DB::table('financial_profiles')->updateOrInsert(
    ['user_id' => $peserta->id],
    [
        'recipient_type' => 'peserta',
        'recipient_tax_status' => 'non_asn_npwp',
        'bank_name' => 'Bank Contoh',
        'account_number_encrypted' => encrypt('1234567890'),
        'account_number_masked' => '****7890',
        'account_holder' => $peserta->name,
        'npwp_encrypted' => encrypt('123456789012345'),
        'npwp_masked' => '**.***.***.*-***.***',
        'verification_status' => 'valid',
        'verified_by' => $admin->id,
        'verified_at' => now(),
        'updated_at' => now(),
        'created_at' => now(),
    ],
);

// 6. Materi pembelajaran
$session1 = ClassSession::where('activity_id', $act1->id)->first();
$session3 = ClassSession::where('activity_id', $act3->id)->first();
foreach ([$session1, $session3] as $idx => $sess) {
    if (! $sess) {
        continue;
    }
    $path = $writePdf('materi-'.($idx + 1).'.pdf');
    DB::table('learning_materials')->updateOrInsert(
        ['class_session_id' => $sess->id, 'title' => 'Materi Sesi '.($idx + 1)],
        [
            'activity_class_id' => $sess->activity_class_id,
            'uploaded_by' => User::where('email', 'fasilitator.1@sipk.test')->value('id'),
            'material_type' => 'materi',
            'description' => 'Bahan bacaan sesi (contoh audit).',
            'path' => $path,
            'mime' => 'application/pdf',
            'size' => strlen($samplePdf),
            'updated_at' => now(),
            'created_at' => now(),
        ],
    );
}

// 7. Notifikasi peserta
foreach ([
    ['certificate.signed', 'Sertifikat diterbitkan', 'Sertifikat pelatihan Anda telah ditandatangani secara elektronik.'],
    ['application.verified', 'Berkas terverifikasi', 'Berkas pendaftaran Anda telah diverifikasi oleh panitia.'],
] as [$type, $title, $body]) {
    if (! DB::table('notifications')->where('user_id', $peserta->id)->where('type', $type)->exists()) {
        DB::table('notifications')->insert([
            'user_id' => $peserta->id,
            'activity_id' => $act1->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

// 8. Soal untuk bank soal
$assessments = DB::table('assessments')->get();
foreach ($assessments as $assess) {
    for ($i = 1; $i <= 2; $i++) {
        $qid = DB::table('assessment_questions')->where('assessment_id', $assess->id)->where('position', $i)->value('id');
        if (! $qid) {
            $qid = DB::table('assessment_questions')->insertGetId([
                'assessment_id' => $assess->id,
                'type' => 'multiple_choice',
                'allow_multiple' => false,
                'prompt' => "Soal contoh {$i} untuk {$assess->title}",
                'options' => json_encode([['key' => 'A', 'text' => 'Pilihan A'], ['key' => 'B', 'text' => 'Pilihan B']]),
                'answer_key' => json_encode(['A']),
                'weight' => 1,
                'position' => $i,
                'created_by' => User::where('email', 'panitia.pj@sipk.test')->value('id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        foreach ([['A', 'Pilihan A', true], ['B', 'Pilihan B', false]] as [$key, $label, $correct]) {
            DB::table('question_options')->updateOrInsert(
                ['question_id' => $qid, 'label' => $label],
                ['value' => $key, 'position' => $correct ? 1 : 2, 'is_correct' => $correct, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }
}

// 9. Evaluasi menunggu penilaian (untuk antrean penilaian panitia/fasilitator)
$taskDef = DB::table('task_definitions')->first();
if ($taskDef) {
    $waiting = User::where('email', 'peserta.revisi@sipk.test')->first();
    if ($waiting) {
        DB::table('evaluations_and_tasks')->updateOrInsert(
            ['task_definition_id' => $taskDef->id, 'user_id' => $waiting->id],
            [
                'activity_id' => $act3->id,
                'evaluation_type' => 'task',
                'status' => 'submitted',
                'started_at' => now()->subDay(),
                'submitted_at' => now()->subHours(6),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }
}

// 10. Peserta tanpa data (skenario kosong) memakai akun seeder nyata.
$pesertaKosong = User::where('email', 'peserta.baru@sipk.test')->firstOrFail();

// 11. Ringkasan fixture untuk harness audit
$fixtures = [
    'activities' => [
        'open' => $act1->id,
        'pending' => Activity::where('title', 'Workshop Numerasi SMP')->value('id'),
        'graduation' => $act3->id,
    ],
    'applications' => [
        'peserta' => $app1->id,
        'graduation_passed' => Application::where('activity_id', $act3->id)->where('user_id', $lulus->id)->value('id'),
        'graduation_failed' => Application::where('activity_id', $act3->id)->where('user_id', $bakso->id)->value('id'),
    ],
    'sessions' => [
        'open' => ClassSession::where('activity_id', $act1->id)->value('id'),
        'graduation' => ClassSession::where('activity_id', $act3->id)->value('id'),
    ],
    'assessments' => [
        'pre_test' => DB::table('assessments')->where('activity_id', $act3->id)->where('type', 'pre_test')->value('id'),
        'post_test' => DB::table('assessments')->where('activity_id', $act3->id)->where('type', 'post_test')->value('id'),
    ],
    'announcement_slug' => 'pendaftaran-pembukaan-pelatihan-sd',
    'certificates' => [
        'signed_token' => str_repeat('A1', 20),
        'revoked_token' => str_repeat('C3', 20),
        'signed_document_id' => DB::table('tte_documents')->where('document_number', 'BGTK/SERT/2026/'.$act1->id.'/0001')->value('id'),
        'revoked_document_id' => DB::table('tte_documents')->where('document_number', 'BGTK/SERT/2026/'.$act3->id.'/0002')->value('id'),
    ],
    'accounts' => [
        'super_admin' => 'super.admin@sipk.test',
        'admin_bgtk' => 'admin.bgtk@sipk.test',
        'panitia' => 'panitia.pj@sipk.test',
        'panitia_pj' => 'panitia.pj@sipk.test',
        'panitia_ketua' => 'panitia.ketua@sipk.test',
        'panitia_anggota' => 'panitia.anggota@sipk.test',
        'panitia_keuangan' => 'panitia.keuangan@sipk.test',
        'fasilitator' => 'fasilitator.1@sipk.test',
        'keuangan' => 'staf.keuangan@sipk.test',
        'ppk' => 'ppk@sipk.test',
        'ppspm' => 'ppspm@sipk.test',
        'bendahara' => 'bendahara@sipk.test',
        'pimpinan' => 'pimpinan.kasubbag@sipk.test',
        'plh' => 'plh.pimpinan@sipk.test',
        'peserta' => 'peserta@sipk.test',
        'peserta_kosong' => 'peserta.baru@sipk.test',
    ],
];
file_put_contents(__DIR__.'/audit-fixtures.json', json_encode($fixtures, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "Seed audit selesai.\n";
