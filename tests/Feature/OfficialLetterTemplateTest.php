<?php

use App\Models\Activity;
use App\Models\User;
use App\Services\OfficialDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('seeds official tata naskah templates for every letter type', function () {
    $this->seed(DatabaseSeeder::class);

    $heads = [
        'surat_pemanggilan' => 'Pemanggilan Peserta Kegiatan',
        'surat_tugas' => 'SURAT TUGAS',
        'surat_undangan' => 'Undangan Kegiatan',
        'sk_panitia' => 'KEPUTUSAN KEPALA BALAI',
        'surat_permohonan_narasumber' => 'Permohonan Narasumber',
    ];

    foreach ($heads as $type => $heading) {
        $html = DB::table('document_templates')
            ->where('type', $type)
            ->where('is_active', true)
            ->value('html_body');

        expect($html)
            ->toContain('KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH')
            ->toContain($heading)
            ->toContain('{{ document_number }}')
            ->toContain('{{ name }}')
            ->toContain('{{ verification_url }}');
    }
});

it('renders official letters as pdf with activity and recipient data', function () {
    $this->seed(DatabaseSeeder::class);

    $service = app(OfficialDocumentService::class);
    $activity = Activity::where('status', 'open')->firstOrFail();
    $user = User::where('email', 'peserta@sipk.test')->firstOrFail();

    foreach (['surat_pemanggilan', 'surat_tugas', 'surat_undangan', 'sk_panitia', 'surat_permohonan_narasumber'] as $i => $type) {
        $template = DB::table('document_templates')->where('type', $type)->where('is_active', true)->firstOrFail();
        $code = md5($type);
        $docId = DB::table('tte_documents')->insertGetId([
            'activity_id' => $activity->id,
            'template_id' => $template->id,
            'user_id' => $user->id,
            'recipient_type' => 'peserta',
            'source_type' => 'activity',
            'source_id' => $activity->id,
            'doc_type' => $type,
            'document_number' => 'BGTK/UJI/2026/000'.$i,
            'verification_code' => $code,
            'verification_url' => url('/cek-sertifikat?code='.$code),
            'payload' => json_encode(['notes' => 'Catatan uji']),
            'draft_values' => json_encode([]),
            'tte_status' => 'draft',
            'render_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $doc = DB::table('tte_documents')->where('id', $docId)->firstOrFail();
        $pdf = $service->pdf($doc);

        expect(substr($pdf, 0, 4))->toBe('%PDF');
    }
});
