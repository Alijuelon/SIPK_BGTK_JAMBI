<?php

namespace App\Services;

use App\Models\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Simpan foto KTP di disk privat dan ekstrak nama/NIK lewat OcrService.
 */
final class KtpOcrService
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(private OcrService $ocr) {}

    /**
     * @return array{ok: bool, path: ?string, mime: ?string, size: int, ocr: array{name: string, nik: string, error: ?string}, message: ?string}
     */
    public function storeAndExtract(Application $application, UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new RuntimeException('Berkas KTP tidak valid.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw new RuntimeException('Ukuran berkas KTP maksimal 2 MB.');
        }

        $mime = (string) $file->getMimeType();

        if (! isset(self::ALLOWED_MIMES[$mime])) {
            throw new RuntimeException('Format berkas KTP harus JPG atau PNG.');
        }

        $extension = self::ALLOWED_MIMES[$mime];
        $disk = Storage::disk('private');
        $path = 'ktp/'.$application->id.'/'.Str::uuid()->toString().'.'.$extension;
        $contents = (string) file_get_contents($file->getRealPath());

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('Gagal menyimpan berkas KTP.');
        }

        $ocr = $this->extractFrom($path, $mime);

        $oldPath = $application->ktp_image_path_encrypted;

        DB::transaction(function () use ($application, $path, $ocr) {
            $application->forceFill([
                'ktp_image_path_encrypted' => $path,
                'ocr_raw_data' => [
                    'name' => $ocr['name'],
                    'nik_masked' => $ocr['nik'] !== '' ? $this->maskNik($ocr['nik']) : '',
                    'nik_extracted' => $ocr['nik'] !== '',
                    'error' => $ocr['error'],
                    'extracted_at' => now()->toIso8601String(),
                ],
                'dapodik_snapshot' => $this->dapodikSnapshot($application),
            ])->save();
        });

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $path) {
            $disk->delete($oldPath);
        }

        Log::info('ktp.uploaded', [
            'application_id' => $application->id,
            'mime' => $mime,
            'size' => $file->getSize(),
            'ocr_ok' => $ocr['error'] === null && $ocr['nik'] !== '',
        ]);

        return [
            'ok' => true,
            'path' => $path,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'ocr' => $ocr,
            'message' => $ocr['error'],
        ];
    }

    public function deleteKtp(Application $application): void
    {
        $path = $application->ktp_image_path_encrypted;

        if (is_string($path) && $path !== '') {
            Storage::disk('private')->delete($path);
        }

        $application->forceFill(['ktp_image_path_encrypted' => null])->save();
    }

    /**
     * @return array{name: string, nik: string, error: ?string}
     */
    private function extractFrom(string $path, string $mime): array
    {
        try {
            $raw = $this->ocr->extract(Storage::disk('private')->path($path));
        } catch (\Throwable $e) {
            Log::warning('ktp.ocr_failed', ['path_prefix' => strstr($path, '/', true), 'error' => $e::class]);

            return ['name' => '', 'nik' => '', 'error' => 'Layanan OCR belum dapat membaca KTP. Isi data secara manual.'];
        }

        $name = trim((string) ($raw['name'] ?? ''));
        $name = Str::limit(preg_replace('/\s+/', ' ', $name) ?? '', 100, '');
        $nik = preg_replace('/\D/', '', (string) ($raw['nik'] ?? '')) ?? '';
        $nik = strlen($nik) === 16 ? $nik : '';
        $error = isset($raw['error']) && is_string($raw['error']) && $raw['error'] !== '' ? $raw['error'] : null;

        return ['name' => (string) $name, 'nik' => $nik, 'error' => $error];
    }

    private function maskNik(string $nik): string
    {
        return str_repeat('•', max(0, strlen($nik) - 4)).substr($nik, -4);
    }

    /**
     * Snapshot hasil cek Dapodik terakhir milik pendaftar (tanpa data mentah sensitif).
     *
     * @return array<string, mixed>|null
     */
    private function dapodikSnapshot(Application $application): ?array
    {
        $row = DB::table('gtk_checks')
            ->where('user_id', $application->user_id)
            ->orderByDesc('id')
            ->first();

        if (! $row) {
            return null;
        }

        return [
            'status' => $row->status,
            'checked_at' => $row->checked_at,
            'identity_type' => $row->identity_type,
            'result' => json_decode((string) $row->result_payload, true) ?: [],
        ];
    }
}
