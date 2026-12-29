<?php

use App\Services\OfficialDocumentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $service = app(OfficialDocumentService::class);
        $types = ['surat_pemanggilan', 'surat_tugas', 'surat_undangan', 'sk_panitia', 'surat_permohonan_narasumber'];

        $rows = DB::table('document_templates')
            ->whereIn('type', $types)
            ->whereNull('created_by')
            ->where('is_active', true)
            ->where('html_body', 'not like', '%KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH%')
            ->get(['id', 'type', 'version']);

        foreach ($rows as $row) {
            DB::table('document_templates')->where('id', $row->id)->update([
                'html_body' => $service->defaultTemplateHtml((string) $row->type),
                'version' => (int) $row->version + 1,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Template lama tidak dipulihkan otomatis; versi sebelumnya tetap tersimpan sebagai arsip.
    }
};
