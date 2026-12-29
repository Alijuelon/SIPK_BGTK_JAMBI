<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\SystemSetting;
use App\Models\TteDocument;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    public function nextCertificateNumber(Activity $activity, string $docType = 'sertifikat'): string
    {
        $format = SystemSetting::where('key', 'certificate_number_format')->value('value')
            ?: (string) config('learning.certificate_number_format', 'BGTK/{DOC_CODE}/{YEAR}/{ACTIVITY_ID}/{SEQ}');

        $docCode = $docType === 'sertifikat' ? 'SERT' : strtoupper($docType);
        $year = (int) now()->format('Y');
        $month = now()->format('m');
        $activityCode = str_pad((string) $activity->id, 3, '0', STR_PAD_LEFT);
        $sequenceKey = $docType.':'.$activity->id;

        $seq = DB::transaction(function () use ($sequenceKey, $year) {
            $row = DB::table('document_number_sequences')
                ->where('doc_type', $sequenceKey)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                DB::table('document_number_sequences')->insertOrIgnore([
                    'doc_type' => $sequenceKey,
                    'year' => $year,
                    'last_sequence' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $row = DB::table('document_number_sequences')
                    ->where('doc_type', $sequenceKey)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();
            }

            $next = ((int) ($row->last_sequence ?? 0)) + 1;
            DB::table('document_number_sequences')
                ->where('doc_type', $sequenceKey)
                ->where('year', $year)
                ->update(['last_sequence' => $next, 'updated_at' => now()]);

            return $next;
        });

        $startSeq = $seq;
        do {
            $candidate = strtr($format, [
                '{DOC_CODE}' => $docCode,
                '{YEAR}' => (string) $year,
                '{MONTH}' => $month,
                '{ACTIVITY_ID}' => $activityCode,
                '{SEQ}' => str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            ]);
            $exists = TteDocument::where('document_number', $candidate)->exists();
            if ($exists) {
                $seq++;
            }
        } while ($exists);

        if ($seq !== $startSeq) {
            DB::table('document_number_sequences')
                ->where('doc_type', $sequenceKey)
                ->where('year', $year)
                ->update(['last_sequence' => $seq, 'updated_at' => now()]);
        }

        return $candidate;
    }

    public function generateVerificationCode(): string
    {
        do {
            $code = bin2hex(random_bytes(20));
        } while (TteDocument::where('verification_code', $code)->exists());

        return $code;
    }
}
