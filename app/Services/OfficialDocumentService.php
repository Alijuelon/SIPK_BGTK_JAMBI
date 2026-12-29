<?php

namespace App\Services;

use App\Jobs\RenderDocumentPdf;
use App\Models\Activity;
use App\Models\Application;
use App\Models\TteDocument;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OfficialDocumentService
{
    /** @param array<string, mixed> $values */
    public function create(Activity $activity, string $type, string $userId, array $values = [], ?int $applicationId = null): object
    {
        $template = $this->ensureTemplate($type);
        abort_unless($type === 'surat_pemanggilan' ? DB::table('applications')->where('id', $applicationId)->where('activity_id', $activity->id)->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->exists() : true, 422, 'Peserta belum ditetapkan.');
        $sindeNumber = isset($values['sinde_number']) && $values['sinde_number'] !== '' ? (string) $values['sinde_number'] : $activity->sinde_reference;
        $values['sinde_number'] = $sindeNumber;
        $number = $this->nextNumber($type);
        $code = Str::random(40);
        $docId = DB::table('tte_documents')->insertGetId([
            'activity_id' => $activity->id,
            'template_id' => $template->id,
            'application_id' => $applicationId,
            'user_id' => $userId,
            'recipient_type' => in_array($type, ['surat_pemanggilan', 'surat_undangan'], true) ? 'peserta' : 'panitia',
            'source_type' => 'activity',
            'source_id' => $activity->id,
            'doc_type' => $type,
            'document_number' => $number,
            'sinde_number' => $sindeNumber,
            'verification_code' => $code,
            'verification_url' => url('/cek-sertifikat?code='.$code),
            'payload' => json_encode($values),
            'draft_values' => json_encode($values),
            'tte_status' => 'draft',
            'render_status' => 'pending',
            'submitted_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->registerOutgoing($docId, $activity->id, $type, $number, $values, $userId);

        return DB::table('tte_documents')->where('id', $docId)->first();
    }

    /**
     * Mencatat nomor surat keluar ke buku agenda (B4).
     *
     * @param  array<string, mixed>  $values
     */
    public function registerOutgoing(int $docId, ?int $activityId, string $type, string $number, array $values = [], ?string $userId = null): void
    {
        $parts = explode('/', $number);
        $year = isset($parts[2]) && is_numeric($parts[2]) ? (int) $parts[2] : (int) now()->format('Y');
        $sequence = isset($parts[3]) && is_numeric($parts[3]) ? (int) $parts[3] : 0;

        $recipient = $userId !== null
            ? DB::table('users')->where('id', $userId)->value('name')
            : null;

        $subject = $values['subject'] ?? match ($type) {
            'surat_pemanggilan' => 'Surat Pemanggilan Peserta',
            'surat_tugas' => 'Surat Tugas',
            'surat_undangan' => 'Surat Undangan',
            'sk_panitia' => 'SK Panitia',
            'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber',
            default => ucfirst(str_replace('_', ' ', $type)),
        };

        DB::table('outgoing_mail_registers')->updateOrInsert(
            ['tte_document_id' => $docId],
            [
                'activity_id' => $activityId,
                'doc_type' => $type,
                'year' => $year,
                'sequence' => $sequence,
                'number' => $number,
                'classification_code' => $values['classification_code'] ?? null,
                'subject' => $subject,
                'recipient' => $recipient,
                'registered_by' => auth()->id(),
                'registered_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    public function createCertificate(Activity $activity, Application $app, int|string|null $actorId = null, ?int $reissueOfId = null): TteDocument
    {
        $template = $this->ensureTemplate('sertifikat');
        $numbers = app(DocumentNumberService::class);
        $code = $numbers->generateVerificationCode();
        $number = $numbers->nextCertificateNumber($activity, 'sertifikat');
        $totalJp = (int) DB::table('class_sessions')->where('activity_id', $activity->id)->sum('total_jp');
        $payload = [
            'activity_date' => $this->activityDateRange($activity),
            'total_jp' => $totalJp > 0 ? (string) $totalJp : '-',
            'location' => $activity->location,
            'notes' => '',
        ];

        $docId = DB::table('tte_documents')->insertGetId([
            'activity_id' => $activity->id,
            'application_id' => $app->id,
            'reissue_of_id' => $reissueOfId,
            'template_id' => $template->id,
            'user_id' => $app->user_id,
            'recipient_type' => 'peserta',
            'source_type' => 'graduation',
            'source_id' => $app->id,
            'doc_type' => 'sertifikat',
            'document_number' => $number,
            'verification_code' => $code,
            'verification_url' => url('/sertifikat/verifikasi/'.$code),
            'payload' => json_encode($payload),
            'draft_values' => json_encode($payload),
            'tte_status' => 'pending_tte',
            'render_status' => 'queued',
            'submitted_by' => $actorId !== null ? (string) $actorId : (auth()->id() !== null ? (string) auth()->id() : null),
            'submitted_at' => now(),
            'locked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        RenderDocumentPdf::dispatch($docId);

        return TteDocument::whereKey($docId)->firstOrFail();
    }

    public function ensureTemplate(string $type): object
    {
        $template = DB::table('document_templates')
            ->where('type', $type)
            ->where('is_active', true)
            ->latest('version')
            ->first();

        if ($template) {
            return $template;
        }

        $name = match ($type) {
            'surat_pemanggilan' => 'Surat Pemanggilan Contoh',
            'surat_tugas' => 'Surat Tugas Contoh',
            'surat_undangan' => 'Surat Undangan Contoh',
            'sk_panitia' => 'SK Panitia Contoh',
            'surat_permohonan_narasumber' => 'Surat Permohonan Narasumber Contoh',
            'sertifikat' => 'Sertifikat Pelatihan',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
        $html = $this->defaultTemplateHtml($type);

        $templateId = DB::table('document_templates')->insertGetId([
            'code' => $type,
            'type' => $type,
            'name' => $name,
            'html_body' => $html,
            'version' => 1,
            'is_active' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('document_templates')->where('id', $templateId)->first();
    }

    public function defaultTemplateHtml(string $type): string
    {
        return match ($type) {
            'sertifikat' => $this->defaultCertificateHtml(),
            'surat_pemanggilan' => $this->officialLetter(<<<'BODY'
<table class="meta">
  <tr><td class="lbl">Nomor</td><td>: {{ document_number }}</td></tr>
  <tr><td class="lbl">Lampiran</td><td>: 1 (satu) berkas</td></tr>
  <tr><td class="lbl">Hal</td><td>: Pemanggilan Peserta Kegiatan {{ activity_title }}</td></tr>
</table>
<p>Yth. {{ name }}<br>di Tempat</p>
<p>Dengan hormat,</p>
<p>Sehubungan dengan penyelenggaraan kegiatan <strong>{{ activity_title }}</strong>, kami memanggil Saudara untuk mengikuti kegiatan dimaksud yang akan dilaksanakan pada:</p>
<table class="meta">
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_start }} s.d. {{ activity_end }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Peserta wajib mengikuti seluruh rangkaian kegiatan secara penuh, melakukan konfirmasi kehadiran, dan membawa Surat Tugas dari instansi asal yang ditandatangani pejabat berwenang. Biaya perjalanan dinas dan akomodasi dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan sesuai ketentuan yang berlaku.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
BODY),
            'surat_tugas' => $this->officialLetter(<<<'BODY'
<h1>SURAT TUGAS</h1>
<p style="text-align:center;margin-bottom:12px">Nomor: {{ document_number }}</p>
<p>Kepala Balai Guru dan Tenaga Kependidikan menugaskan kepada nama yang tercantum di bawah ini:</p>
<table class="data">
  <tr><th style="width:32px">No.</th><th>Nama / NIP</th><th>Peran dalam Kegiatan</th></tr>
  <tr><td>1.</td><td>{{ name }}</td><td>Panitia / Pendamping Kegiatan</td></tr>
</table>
<p>untuk melaksanakan tugas sebagai panitia/pendamping pada kegiatan <strong>{{ activity_title }}</strong> yang akan dilaksanakan pada:</p>
<table class="meta">
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_start }} s.d. {{ activity_end }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Segala biaya yang timbul akibat diterbitkannya surat tugas ini dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan sesuai ketentuan yang berlaku. Setelah selesai melaksanakan tugas, agar segera menyampaikan laporan pertanggungjawaban kepada Kepala Balai.</p>
<p class="notes">{{ notes }}</p>
<p>Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>
<div class="ttd">
  <p>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
BODY),
            'surat_undangan' => $this->officialLetter(<<<'BODY'
<table class="meta">
  <tr><td class="lbl">Nomor</td><td>: {{ document_number }}</td></tr>
  <tr><td class="lbl">Lampiran</td><td>: -</td></tr>
  <tr><td class="lbl">Hal</td><td>: Undangan Kegiatan {{ activity_title }}</td></tr>
</table>
<p>Yth. {{ name }}<br>di Tempat</p>
<p>Dengan hormat,</p>
<p>Dalam rangka peningkatan kompetensi guru dan tenaga kependidikan, Balai Guru dan Tenaga Kependidikan akan menyelenggarakan kegiatan <strong>{{ activity_title }}</strong> yang akan dilaksanakan pada:</p>
<table class="meta">
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_start }} s.d. {{ activity_end }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Sehubungan dengan hal tersebut, kami mengundang Saudara untuk hadir dan mengikuti kegiatan dimaksud secara penuh sesuai jadwal yang telah ditetapkan.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
BODY),
            'sk_panitia' => $this->officialLetter(<<<'BODY'
<h1>KEPUTUSAN KEPALA BALAI GURU DAN TENAGA KEPENDIDIKAN<br>TENTANG PANITIA KEGIATAN {{ activity_title }}</h1>
<p style="text-align:center;margin-bottom:12px">NOMOR: {{ document_number }}</p>
<p>Menimbang:</p>
<ol type="a" style="margin-top:0">
  <li>bahwa dalam rangka kelancaran pelaksanaan kegiatan {{ activity_title }}, perlu menetapkan panitia kegiatan;</li>
  <li>bahwa nama yang tercantum dalam Keputusan ini dianggap mampu melaksanakan tugas sebagai panitia.</li>
</ol>
<p>Mengingat:</p>
<ol>
  <li>Daftar Isian Pelaksanaan Anggaran (DIPA) Balai Guru dan Tenaga Kependidikan Tahun Anggaran berjalan;</li>
  <li>Kegiatan {{ activity_title }} yang dilaksanakan pada {{ activity_start }} s.d. {{ activity_end }} di {{ location }}.</li>
</ol>
<p style="text-align:center;font-weight:bold;margin-top:10px">MEMUTUSKAN:</p>
<p><strong>Menetapkan:</strong> {{ name }} sebagai panitia pada kegiatan {{ activity_title }}.</p>
<p><strong>Kedua:</strong> Tugas dan tanggung jawab dilaksanakan sesuai jadwal dan ketentuan yang berlaku.</p>
<p><strong>Ketiga:</strong> Segala biaya yang timbul akibat ditetapkannya Keputusan ini dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan.</p>
<p><strong>Keempat:</strong> Keputusan ini mulai berlaku pada tanggal ditetapkan.</p>
<p class="notes">{{ notes }}</p>
<div class="ttd">
  <p>Ditetapkan di Balai Guru dan Tenaga Kependidikan</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
BODY),
            'surat_permohonan_narasumber' => $this->officialLetter(<<<'BODY'
<table class="meta">
  <tr><td class="lbl">Nomor</td><td>: {{ document_number }}</td></tr>
  <tr><td class="lbl">Lampiran</td><td>: 1 (satu) berkas</td></tr>
  <tr><td class="lbl">Hal</td><td>: Permohonan Narasumber / Fasilitator</td></tr>
</table>
<p>Yth. {{ name }}<br>di Tempat</p>
<p>Dengan hormat,</p>
<p>Dalam rangka meningkatkan kompetensi guru dan tenaga kependidikan, Balai Guru dan Tenaga Kependidikan akan menyelenggarakan kegiatan <strong>{{ activity_title }}</strong> yang akan dilaksanakan pada:</p>
<table class="meta">
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_start }} s.d. {{ activity_end }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Sehubungan dengan hal tersebut, kami mohon perkenan Saudara untuk bertugas sebagai Narasumber/Fasilitator pada kegiatan dimaksud.</p>
<table class="data">
  <tr><th style="width:32px">No.</th><th>Nama</th><th>Peran</th></tr>
  <tr><td>1.</td><td>{{ name }}</td><td>Narasumber / Fasilitator</td></tr>
</table>
<p>Untuk kelengkapan administrasi, mohon Saudara membawa Surat Tugas yang telah ditandatangani pimpinan dan menyerahkan bahan tayang paling lambat sebelum kegiatan dilaksanakan.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
<p class="small">Tembusan: 1. Kepala Dinas Pendidikan; 2. Arsip.</p>
BODY),
            default => $this->officialLetter(<<<'BODY'
<table class="meta">
  <tr><td class="lbl">Nomor</td><td>: {{ document_number }}</td></tr>
  <tr><td class="lbl">Hal</td><td>: {{ activity_title }}</td></tr>
</table>
<p>Yth. {{ name }}<br>di Tempat</p>
<p>Dengan hormat,</p>
<p>Sehubungan dengan kegiatan <strong>{{ activity_title }}</strong> yang dilaksanakan pada {{ activity_start }} s.d. {{ activity_end }} di {{ location }}, bersama ini kami sampaikan informasi terkait kegiatan dimaksud.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">[Ditandatangani secara elektronik]</div>
  <p><strong>Kepala Balai Guru dan Tenaga Kependidikan</strong></p>
</div>
BODY),
        };
    }

    private function officialLetter(string $body): string
    {
        return <<<HTML
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
@page { margin: 18mm 20mm; }
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #17233C; line-height: 1.5; }
.kop { text-align: center; border-bottom: 2px solid #17233C; padding-bottom: 6px; margin-bottom: 14px; }
.kop .k1 { font-size: 12px; font-weight: bold; letter-spacing: 0.6px; }
.kop .k2 { font-size: 14px; font-weight: bold; }
.kop .k3 { font-size: 9px; color: #475569; }
table.meta td { padding: 1px 0; vertical-align: top; font-size: 11px; }
table.meta td.lbl { width: 82px; }
table.data { width: 100%; border-collapse: collapse; margin: 8px 0 12px; font-size: 10px; }
table.data th, table.data td { border: 1px solid #94A3B8; padding: 4px 6px; text-align: left; vertical-align: top; }
table.data th { background: #EFF6FF; font-weight: bold; }
h1 { font-size: 13px; text-align: center; margin: 6px 0 2px; }
p { margin: 0 0 8px; text-align: justify; }
.notes { color: #475569; }
.ttd { width: 46%; margin: 22px 0 0 54%; }
.ttd .sig { height: 46px; }
.small { font-size: 9px; color: #475569; }
</style>
</head>
<body>
<div class="kop">
  <div class="k1">KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH</div>
  <div class="k2">BALAI GURU DAN TENAGA KEPENDIDIKAN</div>
  <div class="k3">Pelayanan Peningkatan Kompetensi Guru dan Tenaga Kependidikan</div>
</div>
{$body}
<p class="small">Dokumen ini ditandatangani secara elektronik. Verifikasi keaslian: {{ verification_url }}</p>
</body>
</html>
HTML;
    }

    public function defaultCertificateHtml(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
@page { margin: 18mm; }
body { font-family: DejaVu Sans, sans-serif; color: #17233C; text-align: center; }
.sheet { border: 6px solid #1D4ED8; padding: 36px 28px; }
h1 { font-size: 30px; letter-spacing: 2px; margin: 0 0 6px; color: #1D4ED8; }
.subtitle { font-size: 13px; color: #4A5874; margin-bottom: 26px; }
.number { font-size: 12px; margin-bottom: 22px; }
.name { font-size: 26px; font-weight: bold; margin: 10px 0 18px; border-bottom: 1px solid #D6E4FB; display: inline-block; padding-bottom: 6px; }
.activity { font-size: 16px; font-weight: bold; margin: 6px 0; }
.meta { font-size: 12px; color: #4A5874; margin-top: 14px; }
.footer { margin-top: 28px; font-size: 11px; color: #4A5874; }
.qr img { width: 96px; height: 96px; }
</style>
</head>
<body>
<div class="sheet">
  <h1>SERTIFIKAT PELATIHAN</h1>
  <div class="subtitle">Balai Guru dan Tenaga Kependidikan (BGTK)</div>
  <div class="number">Nomor: {{ document_number }}</div>
  <div>Diberikan kepada:</div>
  <div class="name">{{ name }}</div>
  <div>Atas keberhasilan menyelesaikan kegiatan:</div>
  <div class="activity">{{ activity_title }}</div>
  <div class="meta">Tanggal: {{ activity_date }} &middot; Jumlah JP: {{ total_jp }} &middot; Lokasi: {{ location }}</div>
  <div class="footer">
    <div class="qr">{{ qr_code }}</div>
    <div>Verifikasi keaslian: {{ verification_url }}</div>
    <div>{{ notes }}</div>
  </div>
</div>
</body>
</html>
HTML;
    }

    public function pdf(object $doc): string
    {
        $template = DB::table('document_templates')->where('id', $doc->template_id)->first()
            ?: $this->ensureTemplate((string) ($doc->doc_type ?: 'surat_tugas'));
        $activity = DB::table('activities')->where('id', $doc->activity_id)->first();
        $recipient = DB::table('users')->where('id', $doc->user_id)->first();
        $payload = json_decode((string) ($doc->payload ?: '{}'), true);
        $payload = is_array($payload) ? $payload : [];
        $verificationUrl = $doc->verification_url
            ?: ((($doc->doc_type ?? '') === 'sertifikat')
                ? url('/sertifikat/verifikasi/'.$doc->verification_code)
                : url('/cek-sertifikat?code='.$doc->verification_code));

        $totalJp = (int) DB::table('class_sessions')->where('activity_id', $doc->activity_id)->sum('total_jp');
        $data = array_merge([
            'name' => $recipient?->name ?? '',
            'activity_title' => $activity?->title ?? '',
            'activity_start' => $activity?->starts_at ? Carbon::parse($activity->starts_at)->translatedFormat('d F Y') : '',
            'activity_end' => $activity?->ends_at ? Carbon::parse($activity->ends_at)->translatedFormat('d F Y') : '',
            'activity_date' => $activity ? $this->activityDateRange($activity) : '',
            'location' => $activity?->location ?? '',
            'total_jp' => $totalJp > 0 ? (string) $totalJp : '-',
            'notes' => '',
        ], $payload, [
            'document_number' => $doc->document_number,
            'sinde_number' => $doc->sinde_number ?? '',
            'verification_url' => $verificationUrl,
        ]);

        $qrCode = $this->qrDataUri($verificationUrl);
        $html = $template->html_body ?: '<h1>{{ document_number }}</h1><p>{{ name }}</p><p>{{ activity_title }}</p>';

        foreach ($data as $key => $value) {
            $escaped = e((string) $value);
            $html = str_replace(['{{ '.$key.' }}', '{{'.$key.'}}'], $escaped, $html);
        }
        $qrHtml = $qrCode !== '' ? '<img src="'.$qrCode.'" alt="QR Verifikasi">' : e($verificationUrl);
        $html = str_replace(['{{ qr_code }}', '{{qr_code}}'], $qrHtml, $html);

        $pdf = Pdf::loadHTML($html);
        if (($doc->doc_type ?? '') === 'sertifikat') {
            $pdf->setPaper('a4', 'landscape');
        }

        return $pdf->output();
    }

    public function renderAndStore(int $documentId): bool
    {
        $doc = DB::table('tte_documents')->where('id', $documentId)->first();
        if (! $doc) {
            return false;
        }
        if (in_array($doc->tte_status, ['signed', 'revoked'], true)) {
            return false;
        }

        try {
            $pdf = $this->pdf($doc);
            $path = $this->storePdf($doc, $pdf);
            DB::table('tte_documents')->where('id', $documentId)->update([
                'file_path' => $path,
                'render_status' => 'rendered',
                'rendered_at' => now(),
                'render_error' => null,
                'updated_at' => now(),
            ]);

            return true;
        } catch (\Throwable $e) {
            DB::table('tte_documents')->where('id', $documentId)->update([
                'render_status' => 'failed',
                'render_error' => 'Gagal membuat PDF dokumen. Silakan buat ulang.',
                'updated_at' => now(),
            ]);

            return false;
        }
    }

    public function nextNumber(string $type): string
    {
        return DB::transaction(function () use ($type) {
            $year = (int) now()->format('Y');
            $row = DB::table('document_number_sequences')->where(['doc_type' => $type, 'year' => $year])->lockForUpdate()->first();
            if (! $row) {
                DB::table('document_number_sequences')->insertOrIgnore([
                    'doc_type' => $type,
                    'year' => $year,
                    'last_sequence' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $row = DB::table('document_number_sequences')->where(['doc_type' => $type, 'year' => $year])->lockForUpdate()->first();
            }
            $maxRegistered = (int) DB::table('outgoing_mail_registers')
                ->where(['year' => $year, 'doc_type' => $type])
                ->max('sequence');
            $next = max((int) ($row?->last_sequence ?? 0), $maxRegistered) + 1;
            DB::table('document_number_sequences')->updateOrInsert(
                ['doc_type' => $type, 'year' => $year],
                ['last_sequence' => $next, 'updated_at' => now(), 'created_at' => $row?->created_at ?? now()],
            );

            return 'BGTK/'.strtoupper($type).'/'.$year.'/'.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        });
    }

    public function storePdf(object $doc, string $pdf): string
    {
        $path = 'official-documents/'.$doc->activity_id.'/'.$doc->id.'.pdf';
        Storage::disk('private')->put($path, $pdf);

        return $path;
    }

    public function activityDateRange(object $activity): string
    {
        $start = $activity->starts_at ?? null;
        $end = $activity->ends_at ?? null;
        if (! $start) {
            return '-';
        }
        $startLabel = Carbon::parse($start)->translatedFormat('d F Y');
        if (! $end || $end === $start) {
            return $startLabel;
        }

        return $startLabel.' - '.Carbon::parse($end)->translatedFormat('d F Y');
    }

    public function qrDataUri(string $content): string
    {
        if ($content === '') {
            return '';
        }

        try {
            $renderer = new GDLibRenderer(320, 4, 'png');
            $writer = new Writer($renderer);
            $png = $writer->writeString($content);

            return 'data:image/png;base64,'.base64_encode($png);
        } catch (\Throwable) {
            return '';
        }
    }
}
