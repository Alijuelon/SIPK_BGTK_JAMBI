<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    /**
     * Peran kanonik sesuai PRD. Peran disimpan per pengguna di tabel user_roles,
     * daftar ini menjadi acuan tunggal untuk validasi dan dokumentasi.
     *
     * @var array<int, string>
     */
    public const ROLES = [
        'super_admin',
        'admin_bgtk',
        'pimpinan',
        'panitia',
        'fasilitator',
        'peserta',
        'arsiparis',
    ];

    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);

        $settings = [
            'roles' => (string) json_encode(self::ROLES),
            'app_name' => 'SIPK BGTK',
            'locale' => 'id',
        ];

        foreach ($settings as $key => $value) {
            $this->upsertSetting($key, $value);
        }

        foreach (['dapodik', 'ocr', 'bsre', 'whatsapp', 'email', 'sinde', 'srikandi'] as $provider) {
            DB::table('integration_settings')->updateOrInsert(
                ['provider' => $provider],
                ['manual_mode' => true, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        $this->seedDocumentTemplates();
    }

    private function upsertSetting(string $key, string $value): void
    {
        $existing = DB::table('system_settings')->where('key', $key)->first();
        if ($existing) {
            return;
        }

        DB::table('system_settings')->insert([
            'key' => $key,
            'value' => $value,
            'is_secret' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedDocumentTemplates(): void
    {
        $service = app(\App\Services\OfficialDocumentService::class);
        $templates = [
            ['surat_pemanggilan', 'Template Surat Pemanggilan Peserta'],
            ['surat_tugas', 'Template Surat Tugas Internal'],
            ['surat_undangan', 'Template Surat Undangan'],
            ['sk_panitia', 'Template SK Panitia'],
            ['surat_permohonan_narasumber', 'Template Surat Permohonan Narasumber'],
            ['sertifikat', 'Template Sertifikat Pelatihan'],
        ];

        foreach ($templates as [$code, $name]) {
            $exists = DB::table('document_templates')->where('code', $code)->where('version', 1)->exists();
            if ($exists) {
                continue;
            }

            DB::table('document_templates')->insert([
                'code' => $code,
                'name' => $name,
                'type' => $code,
                'html_body' => $service->defaultTemplateHtml($code),
                'is_active' => true,
                'status' => 'active',
                'version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
