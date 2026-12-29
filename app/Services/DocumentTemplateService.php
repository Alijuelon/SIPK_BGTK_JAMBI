<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DocumentTemplateService
{
    public const TYPES = [
        'surat_pemanggilan' => 'Surat Pemanggilan',
        'surat_tugas' => 'Surat Tugas',
        'sertifikat' => 'Sertifikat',
        'spd' => 'SPD',
        'kuitansi' => 'Kuitansi',
        'daftar_hadir' => 'Daftar Hadir',
    ];

    /**
     * Template aktif terbaru untuk satu jenis dokumen.
     */
    public function activeFor(string $type): ?object
    {
        return DB::table('document_templates')
            ->where('type', $type)
            ->where('is_active', true)
            ->where('status', 'active')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?UploadedFile $file = null): int
    {
        $type = (string) $data['type'];
        $version = isset($data['version']) && (int) $data['version'] > 0
            ? (int) $data['version']
            : ((int) DB::table('document_templates')->where('type', $type)->max('version')) + 1;

        $isActive = (bool) ($data['is_active'] ?? false);
        $filePath = $file ? $this->storeFile($file) : null;

        return DB::transaction(function () use ($data, $type, $version, $isActive, $filePath, $actor) {
            if ($isActive) {
                DB::table('document_templates')
                    ->where('type', $type)
                    ->where('is_active', true)
                    ->update(['is_active' => false, 'updated_at' => now()]);
            }

            return DB::table('document_templates')->insertGetId([
                'name' => $data['name'],
                'code' => $data['code'] ?? $type,
                'type' => $type,
                'html_body' => $data['html_body'] ?? null,
                'file_path' => $filePath,
                'version' => $version,
                'is_active' => $isActive,
                'status' => $isActive ? 'active' : 'inactive',
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data, User $actor, ?UploadedFile $file = null): void
    {
        $current = DB::table('document_templates')->where('id', $id)->first();
        abort_if($current === null, 404);

        $type = (string) ($data['type'] ?? $current->type);
        $isActive = (bool) ($data['is_active'] ?? false);
        $filePath = $file ? $this->storeFile($file) : $current->file_path;

        DB::transaction(function () use ($id, $data, $type, $isActive, $filePath, $current) {
            if ($isActive) {
                DB::table('document_templates')
                    ->where('type', $type)
                    ->where('is_active', true)
                    ->where('id', '!=', $id)
                    ->update(['is_active' => false, 'updated_at' => now()]);
            }

            DB::table('document_templates')->where('id', $id)->update([
                'name' => $data['name'] ?? $current->name,
                'code' => $data['code'] ?? $current->code,
                'type' => $type,
                'html_body' => $data['html_body'] ?? $current->html_body,
                'file_path' => $filePath,
                'version' => (int) ($data['version'] ?? $current->version),
                'is_active' => $isActive,
                'status' => $isActive ? 'active' : 'inactive',
                'updated_at' => now(),
            ]);
        });

        if ($file && is_string($current->file_path) && $current->file_path !== '' && $current->file_path !== $filePath) {
            Storage::disk('private')->delete($current->file_path);
        }
    }

    public function disable(int $id): void
    {
        DB::table('document_templates')->where('id', $id)->update([
            'is_active' => false,
            'status' => 'inactive',
            'updated_at' => now(),
        ]);
    }

    private function storeFile(UploadedFile $file): string
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: 'bin');
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'bin';
        $path = 'templates/'.Str::uuid()->toString().'.'.$extension;

        Storage::disk('private')->put($path, (string) file_get_contents($file->getRealPath()));

        return $path;
    }
}
