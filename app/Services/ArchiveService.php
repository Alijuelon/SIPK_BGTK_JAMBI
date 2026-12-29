<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ArchiveBundle;
use App\Support\DocumentLabel;
use App\Support\OfficeIdentity;
use App\Support\PanitiaPosition;
use App\Support\ParticipantStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class ArchiveService
{
    public function finalReportHtml(Activity $activity): string
    {
        $appCounts = DB::table('applications')
            ->where('activity_id', $activity->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $graduation = DB::table('graduation_results')
            ->where('activity_id', $activity->id)
            ->selectRaw('result, COUNT(*) as total')
            ->groupBy('result')
            ->pluck('total', 'result')
            ->all();

        $committee = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_id', $activity->id)
            ->select('users.name', 'activity_committees.position')
            ->get()
            ->map(fn ($member) => [
                'name' => (string) $member->name,
                'position' => PanitiaPosition::label((string) $member->position),
            ]);

        $sessions = DB::table('class_sessions')
            ->where('activity_id', $activity->id)
            ->orderBy('starts_at')
            ->get(['title', 'starts_at', 'ends_at', 'total_jp', 'meeting_url']);

        $budget = DB::table('budget_lines')->where('activity_id', $activity->id)->get();
        $claims = DB::table('financial_claims')->where('activity_id', $activity->id)->get();
        $nominative = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        $documents = DB::table('tte_documents')->where('activity_id', $activity->id)->get(['doc_type', 'document_number', 'sinde_number', 'tte_status']);
        $attendanceTotal = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->where('class_sessions.activity_id', $activity->id)
            ->count();

        $rowsParticipant = '';
        foreach ($appCounts as $status => $total) {
            $rowsParticipant .= '<tr><td>'.e(DocumentLabel::of(ParticipantStatus::LABELS, (string) $status)).'</td><td>'.e((string) $total).'</td></tr>';
        }

        $rowsSession = '';
        foreach ($sessions as $session) {
            $rowsSession .= '<tr><td>'.e((string) $session->title).'</td><td>'.e($this->sessionTime($session->starts_at, $session->ends_at)).'</td><td>'.e((string) $session->total_jp).' JP</td><td>'.e((string) ($session->meeting_url ?: '-')).'</td></tr>';
        }

        $rowsBudget = '';
        foreach ($budget as $line) {
            $rowsBudget .= '<tr><td>'.e((string) $line->account_code).'</td><td>'.e((string) $line->description).'</td><td>Rp '.number_format((float) $line->ceiling, 2, ',', '.').'</td><td>Rp '.number_format((float) $line->committed, 2, ',', '.').'</td><td>Rp '.number_format((float) $line->realized, 2, ',', '.').'</td></tr>';
        }

        $rowsDocs = '';
        foreach ($documents as $doc) {
            $rowsDocs .= '<tr><td>'.e(DocumentLabel::of(DocumentLabel::LETTER_TYPES, (string) $doc->doc_type)).'</td><td>'.e((string) $doc->document_number).'</td><td>'.e((string) ($doc->sinde_number ?: '-')).'</td><td>'.e(DocumentLabel::of(DocumentLabel::TTE_STATUSES, (string) $doc->tte_status)).'</td></tr>';
        }

        $sinde = e((string) ($activity->sinde_reference ?: '-'));
        $title = e((string) $activity->title);
        $code = e((string) $activity->code);
        $fiscal = e((string) ($activity->fiscal_year ?: '-'));
        $mak = e((string) ($activity->mak_code ?: '-'));
        $period = e($activity->starts_at->translatedFormat('d F Y').' s.d. '.$activity->ends_at->translatedFormat('d F Y'));
        $passed = (int) ($graduation['passed'] ?? 0);
        $failed = (int) ($graduation['failed'] ?? 0);
        $claimTotal = (float) $claims->sum('net_amount');
        $claimCount = $claims->count();
        $nomTotal = $nominative ? (float) $nominative->total_net : 0;
        $nomStatus = $nominative ? DocumentLabel::of(DocumentLabel::NOMINATIVE_STATUSES, (string) $nominative->status) : 'belum dibuat';
        $generated = now()->translatedFormat('d F Y H:i');
        $office = e(OfficeIdentity::name());
        $location = e((string) ($activity->location ?: '-'));
        $committeeRows = $this->committeeRows($committee);
        $rupiahClaim = $this->rupiah($claimTotal);
        $rupiahNom = $this->rupiah($nomTotal);

        return <<<HTML
<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<style>
body { font-family: DejaVu Sans, sans-serif; color: #17233C; font-size: 11px; }
h1 { font-size: 16px; margin: 0 0 4px; }
h2 { font-size: 12px; margin: 18px 0 6px; color: #1D4ED8; }
table { width: 100%; border-collapse: collapse; margin-top: 4px; }
th, td { border: 1px solid #CBD5E1; padding: 4px 6px; text-align: left; }
th { background: #EFF6FF; }
.meta td { border: none; padding: 2px 4px; }
</style></head><body>
<h1>LAPORAN AKHIR PELAKSANAAN KEGIATAN</h1>
<p>{$office}</p>
<table class="meta">
<tr><td>Kegiatan</td><td>: {$title}</td></tr>
<tr><td>Kode</td><td>: {$code}</td></tr>
<tr><td>Tahun Anggaran</td><td>: {$fiscal}</td></tr>
<tr><td>Kode MAK</td><td>: {$mak}</td></tr>
<tr><td>Referensi SINDE</td><td>: {$sinde}</td></tr>
<tr><td>Periode</td><td>: {$period}</td></tr>
<tr><td>Tempat</td><td>: {$location}</td></tr>
</table>

<h2>Susunan Panitia</h2>
<table><tr><th>Nama</th><th>Posisi</th></tr>
{$committeeRows}
</table>

<h2>Rekap Peserta</h2>
<table><tr><th>Status</th><th>Jumlah</th></tr>{$rowsParticipant}</table>
<p>Kelulusan: Lulus {$passed} peserta, Tidak Lulus {$failed} peserta. Total catatan presensi: {$attendanceTotal}.</p>

<h2>Jadwal Sesi</h2>
<table><tr><th>Judul</th><th>Waktu</th><th>JP</th><th>Tautan Daring</th></tr>{$rowsSession}</table>

<h2>Rekap Anggaran &amp; SPJ</h2>
<table><tr><th>Kode Akun</th><th>Uraian</th><th>Pagu</th><th>Komitmen</th><th>Realisasi</th></tr>{$rowsBudget}</table>
<p>Klaim: {$claimCount} klaim, total bersih Rp {$rupiahClaim}. Daftar nominatif: status {$nomStatus}, total bersih Rp {$rupiahNom}.</p>

<h2>Dokumen &amp; Surat</h2>
<table><tr><th>Jenis</th><th>Nomor</th><th>Nomor SINDE</th><th>Status</th></tr>{$rowsDocs}</table>

<p style="margin-top:24px">Dibuat otomatis oleh Sistem Informasi GTK-BGTK pada {$generated}.</p>
</body></html>
HTML;
    }

    /**
     * @param  Collection<int, array{name: string, position: string}>  $committee
     */
    private function committeeRows($committee): string
    {
        $rows = '';
        foreach ($committee as $member) {
            $rows .= '<tr><td>'.e($member['name']).'</td><td>'.e($member['position']).'</td></tr>';
        }

        return $rows === '' ? '<tr><td colspan="2">Belum ada panitia.</td></tr>' : $rows;
    }

    private function sessionTime(?string $start, ?string $end): string
    {
        return $start
            ? Carbon::parse($start)->translatedFormat('d F Y H:i').($end ? ' - '.Carbon::parse($end)->format('H:i') : '')
            : '-';
    }

    /** Laporan buatan sistem dapat disusun ulang; laporan unggahan tidak. */
    public function isGenerated(Activity $activity): bool
    {
        return $activity->final_report_path === $this->generatedPath($activity);
    }

    private function generatedPath(Activity $activity): string
    {
        return 'archives/'.$activity->id.'/laporan-akhir-'.$activity->id.'.pdf';
    }

    private function rupiah(float $amount): string
    {
        return number_format($amount, 2, ',', '.');
    }

    public function generateFinalReport(Activity $activity): string
    {
        $pdf = Pdf::loadHTML($this->finalReportHtml($activity))->output();
        $path = $this->generatedPath($activity);
        Storage::disk('private')->put($path, $pdf);

        DB::table('activities')->where('id', $activity->id)->update([
            'final_report_path' => $path,
            'updated_at' => now(),
        ]);

        return $path;
    }

    public function finalReportPath(Activity $activity): string
    {
        if ($activity->final_report_path && Storage::disk('private')->exists($activity->final_report_path)) {
            return (string) $activity->final_report_path;
        }

        return $this->generateFinalReport($activity);
    }

    public function createBundle(Activity $activity, string $actorId): ArchiveBundle
    {
        $reportPath = $this->finalReportPath($activity);
        $reportPdf = Storage::disk('private')->get($reportPath);

        $nominative = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        $nominativeItems = $nominative
            ? DB::table('nominative_items')->where('list_id', $nominative->id)->get()
            : collect();
        $claims = DB::table('financial_claims')->where('activity_id', $activity->id)->get();
        $documents = DB::table('tte_documents')->where('activity_id', $activity->id)->get();
        $sessions = DB::table('class_sessions')->where('activity_id', $activity->id)->get();

        $nominativeCsv = "list_status,item_id,name,recipient_type,gross,tax,net,status\n";
        foreach ($nominativeItems as $item) {
            $name = str_replace('"', '""', (string) ($item->name ?? ''));
            $nominativeCsv .= '"'.($nominative->status ?? '').'",'.$item->id.',"'.$name.'","'.$item->recipient_type.'",'.$item->gross_amount.','.$item->tax_amount.','.$item->net_amount.','.$item->status."\n";
        }

        $claimsCsv = "claim_id,user_id,gross,tax,net,status,updated_at\n";
        foreach ($claims as $claim) {
            $claimsCsv .= $claim->id.','.$claim->user_id.','.$claim->gross_amount.','.$claim->tax_amount.','.$claim->net_amount.','.$claim->status.','.$claim->updated_at."\n";
        }

        $documentsCsv = "doc_type,document_number,sinde_number,tte_status\n";
        foreach ($documents as $doc) {
            $documentsCsv .= '"'.$doc->doc_type.'","'.$doc->document_number.'","'.($doc->sinde_number ?? '').'","'.$doc->tte_status."\"\n";
        }

        $sessionsCsv = "title,starts_at,ends_at,total_jp,meeting_url\n";
        foreach ($sessions as $session) {
            $sessionsCsv .= '"'.str_replace('"', '""', (string) $session->title).'","'.$session->starts_at.'","'.$session->ends_at.'",'.$session->total_jp.',"'.($session->meeting_url ?? '')."\"\n";
        }

        $manifest = [
            'activity_id' => $activity->id,
            'code' => $activity->code,
            'title' => $activity->title,
            'fiscal_year' => $activity->fiscal_year,
            'mak_code' => $activity->mak_code,
            'sinde_reference' => $activity->sinde_reference,
            'status' => $activity->status,
            'completed_at' => (string) $activity->completed_at,
            'archived_at' => now()->toIso8601String(),
            'generated_by' => $actorId,
            'files' => [
                'laporan-akhir.pdf',
                'manifest.json',
                'nominatif.csv',
                'klaim.csv',
                'surat.csv',
                'jadwal.csv',
                'README.txt',
            ],
            'counts' => [
                'nominative_items' => $nominativeItems->count(),
                'claims' => $claims->count(),
                'documents' => $documents->count(),
                'sessions' => $sessions->count(),
            ],
        ];

        $readme = "Bundel arsip kegiatan {$activity->code} - {$activity->title}\n"
            .'Referensi SINDE: '.($activity->sinde_reference ?: '-')."\n"
            ."Berkas ini dihasilkan otomatis. Template SPD/kuitansi/daftar hadir mengikuti format contoh dan wajib disesuaikan dengan ketentuan resmi BGTK sebelum pengarsipan final.\n";

        $tmp = tempnam(sys_get_temp_dir(), 'arsip-');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('laporan-akhir.pdf', $reportPdf);
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->addFromString('nominatif.csv', $nominativeCsv);
        $zip->addFromString('klaim.csv', $claimsCsv);
        $zip->addFromString('surat.csv', $documentsCsv);
        $zip->addFromString('jadwal.csv', $sessionsCsv);
        $zip->addFromString('README.txt', $readme);
        $zip->close();

        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        $checksum = hash('sha256', $bytes);

        $bundlePath = 'archives/'.$activity->id.'/arsip-'.$activity->id.'.zip';
        Storage::disk('private')->put($bundlePath, $bytes);

        $year = now()->format('Y');
        $number = 'ARSIP/'.($activity->code ?: $activity->id).'/'.$year;
        $classification = '005';
        $archiveNumber = 'ARSIP/'.$classification.'/'.$year.'/'.str_pad((string) $activity->id, 5, '0', STR_PAD_LEFT);

        return ArchiveBundle::create([
            'activity_id' => $activity->id,
            'created_by' => $actorId,
            'sinde_reference' => $activity->sinde_reference,
            'document_number' => $number,
            'classification_code' => $classification,
            'archive_number' => $archiveNumber,
            'verification_status' => 'pending',
            'file_path' => $bundlePath,
            'checksum' => $checksum,
            'manifest' => $manifest,
            'archived_at' => now(),
        ]);
    }
}
