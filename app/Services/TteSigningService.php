<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TteSigningService
{
    public function __construct(private OfficialDocumentService $documents) {}

    public function signerFor(string $mode): ?TteSigner
    {
        return match ($mode) {
            'fake' => app()->environment(['local', 'testing']) ? app(FakeSigner::class) : null,
            'bsre' => app(BsreSigner::class),
            'manual' => app(ManualSigner::class),
            default => null,
        };
    }

    public function defaultMode(): string
    {
        return app()->environment(['local', 'testing']) ? 'fake' : 'bsre';
    }

    /** @return array{success:bool,error:?string,already?:bool} */
    public function signDocument(int $documentId, string $passphrase, string $mode, bool $allowAlreadySigned = false, ?int $batchId = null): array
    {
        $signer = $this->signerFor($mode);
        if (! $signer || $mode === 'manual') {
            return ['success' => false, 'error' => 'Mode tanda tangan tidak valid.'];
        }

        return DB::transaction(function () use ($documentId, $passphrase, $mode, $signer, $allowAlreadySigned, $batchId) {
            $doc = DB::table('tte_documents')->where('id', $documentId)->lockForUpdate()->first();
            if (! $doc) {
                return ['success' => false, 'error' => 'Dokumen tidak ditemukan.'];
            }
            if ($doc->tte_status === 'signed') {
                return $allowAlreadySigned
                    ? ['success' => true, 'error' => null, 'already' => true]
                    : ['success' => false, 'error' => 'Dokumen sudah ditandatangani.'];
            }
            if ($doc->tte_status !== 'pending_tte') {
                return ['success' => false, 'error' => 'Dokumen tidak dalam status menunggu tanda tangan.'];
            }

            if (! $doc->file_path || $doc->render_status !== 'rendered' || ! Storage::disk('private')->exists($doc->file_path)) {
                $this->documents->renderAndStore($doc->id);
                $doc = DB::table('tte_documents')->where('id', $doc->id)->first();
            }
            $pdf = $doc && $doc->file_path ? Storage::disk('private')->get($doc->file_path) : null;
            if (! is_string($pdf) || $pdf === '') {
                DB::table('tte_documents')->where('id', $documentId)->update([
                    'sign_error' => 'PDF dokumen belum tersedia.',
                    'updated_at' => now(),
                ]);

                return ['success' => false, 'error' => 'PDF dokumen belum tersedia. Buat ulang PDF terlebih dahulu.'];
            }

            $result = $signer->sign($pdf, $passphrase, [
                'document_id' => $doc->id,
                'document_number' => $doc->document_number,
                'doc_type' => $doc->doc_type,
            ]);

            if (! $result['success']) {
                DB::table('tte_documents')->where('id', $documentId)->update([
                    'sign_error' => (string) ($result['error'] ?? 'Penandatanganan gagal.'),
                    'updated_at' => now(),
                ]);

                return ['success' => false, 'error' => (string) ($result['error'] ?? 'Penandatanganan gagal.')];
            }

            if ($mode === 'fake' && $signer instanceof FakeSigner) {
                $pdf = $signer->watermark($pdf);
            }

            $path = $this->documents->storePdf($doc, $pdf);
            DB::table('tte_documents')->where('id', $documentId)->update([
                'file_path' => $path,
                'signed_file_hash' => hash('sha256', $pdf),
                'tte_status' => 'signed',
                'render_status' => 'rendered',
                'signer_mode' => $mode,
                'signed_by' => auth()->id(),
                'signed_at' => now(),
                'sign_error' => null,
                'locked_at' => $doc->locked_at ?? now(),
                'updated_at' => now(),
            ]);

            if ($doc->doc_type === 'sertifikat') {
                app(RtlService::class)->ensureForCertificate((int) $doc->id);
            }

            $isCertificate = $doc->doc_type === 'sertifikat';
            app(NotificationDispatchService::class)->send(
                [$doc->user_id],
                $doc->activity_id,
                $isCertificate ? 'certificate.signed' : 'official_document.signed',
                $isCertificate ? 'Sertifikat telah diterbitkan' : 'Surat telah ditandatangani',
                $isCertificate
                    ? 'Sertifikat '.$doc->document_number.' telah ditandatangani dan dapat diunduh.'
                    : 'Surat '.$doc->document_number.' tersedia untuk diunduh.',
            );

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => $isCertificate ? 'certificate.signed' : 'official_document.signed',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'metadata' => json_encode([
                    'document_id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'doc_type' => $doc->doc_type,
                    'mode' => $mode,
                    'batch_id' => $batchId,
                    'acted_as_plh' => false,
                ]),
                'before_values' => json_encode(['tte_status' => 'pending_tte']),
                'after_values' => json_encode(['tte_status' => 'signed', 'signed_file_hash' => hash('sha256', $pdf)]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($batchId) {
                DB::table('document_signing_batch_items')
                    ->where('batch_id', $batchId)
                    ->where('tte_document_id', $doc->id)
                    ->update(['status' => 'signed', 'error_message' => null, 'updated_at' => now()]);
            }

            return ['success' => true, 'error' => null];
        });
    }

    /** @return array{batch_id:int,results:array<int,array{success:bool,error:?string,already?:bool}>,success_count:int,failure_count:int,status:string} */
    public function batchSign(array $documentIds, string $passphrase, string $mode, string $userId): array
    {
        $ids = array_values(array_unique(array_map('intval', $documentIds)));
        $batchId = DB::table('document_signing_batches')->insertGetId([
            'created_by' => $userId,
            'signed_by' => $userId,
            'mode' => $mode,
            'status' => 'processing',
            'document_count' => count($ids),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($ids as $id) {
            DB::table('document_signing_batch_items')->insert([
                'batch_id' => $batchId,
                'tte_document_id' => $id,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $results = [];
        $success = 0;
        $failure = 0;
        $failures = [];

        foreach ($ids as $id) {
            try {
                $res = $this->signDocument($id, $passphrase, $mode, true, $batchId);
            } catch (\Throwable) {
                $res = ['success' => false, 'error' => 'Penandatanganan gagal.'];
            }
            $results[$id] = $res;
            if ($res['success']) {
                $success++;
                DB::table('document_signing_batch_items')
                    ->where('batch_id', $batchId)
                    ->where('tte_document_id', $id)
                    ->where('status', 'pending')
                    ->update(['status' => 'signed', 'error_message' => null, 'updated_at' => now()]);
            } else {
                $failure++;
                $error = (string) ($res['error'] ?? 'Penandatanganan gagal.');
                $failures[] = ['document_id' => $id, 'error' => $error];
                DB::table('document_signing_batch_items')
                    ->where('batch_id', $batchId)
                    ->where('tte_document_id', $id)
                    ->update(['status' => 'failed', 'error_message' => $error, 'updated_at' => now()]);
            }
        }

        $status = $failure === 0 ? 'completed' : ($success === 0 ? 'failed' : 'partial');
        DB::table('document_signing_batches')->where('id', $batchId)->update([
            'status' => $status,
            'success_count' => $success,
            'failure_count' => $failure,
            'failure_summary' => $failures !== [] ? json_encode($failures) : null,
            'signed_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'tte.batch_processed',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'metadata' => json_encode([
                'batch_id' => $batchId,
                'mode' => $mode,
                'document_count' => count($ids),
                'success_count' => $success,
                'failure_count' => $failure,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'batch_id' => $batchId,
            'results' => $results,
            'success_count' => $success,
            'failure_count' => $failure,
            'status' => $status,
        ];
    }

    /** @return array{success:bool,error:?string} */
    public function signManual(int $documentId, string $content, ?int $batchId = null): array
    {
        $check = app(ManualSigner::class)->sign($content, 'manual');
        if (! $check['success']) {
            return ['success' => false, 'error' => (string) ($check['error'] ?? 'Berkas tidak valid.')];
        }

        return DB::transaction(function () use ($documentId, $content, $batchId) {
            $doc = DB::table('tte_documents')->where('id', $documentId)->lockForUpdate()->first();
            if (! $doc) {
                return ['success' => false, 'error' => 'Dokumen tidak ditemukan.'];
            }
            if ($doc->tte_status === 'signed') {
                return ['success' => true, 'error' => null];
            }
            if ($doc->tte_status !== 'pending_tte') {
                return ['success' => false, 'error' => 'Dokumen tidak dalam status menunggu tanda tangan.'];
            }

            $path = $this->documents->storePdf($doc, $content);
            DB::table('tte_documents')->where('id', $doc->id)->update([
                'file_path' => $path,
                'signed_file_hash' => hash('sha256', $content),
                'tte_status' => 'signed',
                'render_status' => 'rendered',
                'signer_mode' => 'manual',
                'signed_by' => auth()->id(),
                'signed_at' => now(),
                'sign_error' => null,
                'locked_at' => $doc->locked_at ?? now(),
                'updated_at' => now(),
            ]);

            if ($doc->doc_type === 'sertifikat') {
                app(RtlService::class)->ensureForCertificate((int) $doc->id);
            }

            $isCertificate = $doc->doc_type === 'sertifikat';
            app(NotificationDispatchService::class)->send(
                [$doc->user_id],
                $doc->activity_id,
                $isCertificate ? 'certificate.signed' : 'official_document.signed',
                $isCertificate ? 'Sertifikat telah diterbitkan' : 'Surat telah ditandatangani',
                $isCertificate
                    ? 'Sertifikat '.$doc->document_number.' telah ditandatangani dan dapat diunduh.'
                    : 'Surat '.$doc->document_number.' tersedia untuk diunduh.',
            );

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'official_document.manual_signed',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'metadata' => json_encode([
                    'document_id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'doc_type' => $doc->doc_type,
                    'mode' => 'manual',
                    'batch_id' => $batchId,
                    'acted_as_plh' => false,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['success' => true, 'error' => null];
        });
    }
}
