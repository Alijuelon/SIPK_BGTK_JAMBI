<?php

namespace App\Services;

use App\Jobs\RenderDocumentPdf;
use App\Models\Activity;
use App\Models\Application;
use App\Models\TteDocument;
use App\Support\OfficeIdentity;
use App\Support\PanitiaPosition;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OfficialDocumentService
{
    /** SHA-256 template bawaan lama yang boleh diganti otomatis (belum diubah admin). */
    private const SUPERSEDED_TEMPLATES = [
        '012ff33cb2a5342e4a662b5e147e5ed9c13ce371a66ef76b3dadcb5e99370ffd',
        'c8f6b3fa07aadda9ba73b9edbd0d23a7ab7b7e65889c2d322abb5e51cf5690eb',
        '4b1f05a58492bd0728dd3e044c91d5285f620a3b22535fecdd48c90517f322d8',
        '4e5b0e8e947e1eee3ba8ef803fe8a2b496208aaf7529b851cea083c18565b471',
        '069b402d8a1bf83e2e3a25606985b0513c02e041da1f4b5a2295257eedbe4b2f',
        '2dfa9ba16062dda8aaf9eabfb88c9fde635553e2f66c0168d5d0e192038677de',
    ];

    /** @param array<string, mixed> $values */
    public function create(Activity $activity, string $type, string $userId, array $values = [], ?int $applicationId = null): object
    {
        $template = $this->ensureTemplate($type);
        if ($type === 'surat_pemanggilan') {
            // Penerima selalu mengikuti pendaftaran agar nama pada surat tidak tertukar.
            $participantId = DB::table('applications')->where('id', $applicationId)->where('activity_id', $activity->id)->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->value('user_id');
            abort_if($participantId === null, 422, 'Peserta belum ditetapkan.');
            $userId = (string) $participantId;
        }
        $sindeNumber = isset($values['sinde_number']) && $values['sinde_number'] !== '' ? (string) $values['sinde_number'] : $activity->sinde_reference;
        $values['sinde_number'] = $sindeNumber;
        $number = $this->nextNumber($type);
        $code = Str::random(40);
        $docId = DB::table('tte_documents')->insertGetId([
            'activity_id' => $activity->id,
            'template_id' => $template->id,
            'application_id' => $applicationId,
            'user_id' => $userId,
            'recipient_type' => $this->recipientType($activity, $type, $userId),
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

    private function recipientType(Activity $activity, string $type, string $userId): string
    {
        return match (true) {
            $type === 'surat_pemanggilan' => 'peserta',
            $type === 'sk_panitia' => 'panitia',
            $type === 'surat_permohonan_narasumber' => 'fasilitator',
            DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $userId)->exists() => 'panitia',
            self::facilitates((int) $activity->id, $userId) => 'fasilitator',
            default => 'peserta',
        };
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
            if (in_array(hash('sha256', str_replace("\r\n", "\n", (string) $template->html_body)), self::SUPERSEDED_TEMPLATES, true)) {
                $template->html_body = $this->defaultTemplateHtml($type);
                $template->version = (int) $template->version + 1;
                DB::table('document_templates')->where('id', $template->id)->update([
                    'html_body' => $template->html_body,
                    'version' => $template->version,
                    'updated_at' => now(),
                ]);
            }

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
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_period }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Peserta wajib mengikuti seluruh rangkaian kegiatan secara penuh, melakukan konfirmasi kehadiran, dan membawa Surat Tugas dari instansi asal yang ditandatangani pejabat berwenang. Biaya perjalanan dinas dan akomodasi dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan sesuai ketentuan yang berlaku.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
</div>
BODY),
            'surat_tugas' => $this->officialLetter(<<<'BODY'
<h1>SURAT TUGAS</h1>
<p style="text-align:center;margin-bottom:12px">Nomor: {{ document_number }}</p>
<p>Kepala Balai Guru dan Tenaga Kependidikan menugaskan kepada nama yang tercantum di bawah ini:</p>
<table class="data">
  <tr><th style="width:32px">No.</th><th>Nama / NIP</th><th>Peran dalam Kegiatan</th></tr>
  <tr><td>1.</td><td>{{ name }}<br>NIP. {{ recipient_nip }}</td><td>{{ recipient_role }}</td></tr>
</table>
<p>untuk melaksanakan tugas sebagai {{ recipient_role }} pada kegiatan <strong>{{ activity_title }}</strong> yang akan dilaksanakan pada:</p>
<table class="meta">
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_period }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Segala biaya yang timbul akibat diterbitkannya surat tugas ini dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan sesuai ketentuan yang berlaku. Setelah selesai melaksanakan tugas, agar segera menyampaikan laporan pertanggungjawaban kepada Kepala Balai.</p>
<p class="notes">{{ notes }}</p>
<p>Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>
<div class="ttd">
  <p>{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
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
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_period }}</td></tr>
  <tr><td class="lbl">Tempat</td><td>: {{ location }}</td></tr>
</table>
<p>Sehubungan dengan hal tersebut, kami mengundang Saudara untuk hadir dan mengikuti kegiatan dimaksud secara penuh sesuai jadwal yang telah ditetapkan.</p>
<p class="notes">{{ notes }}</p>
<p>Atas perhatian dan kerja sama Saudara, kami sampaikan terima kasih.</p>
<div class="ttd">
  <p>{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
</div>
BODY),
            'sk_panitia' => $this->officialLetter(<<<'BODY'
<h1>KEPUTUSAN KEPALA BALAI GURU DAN TENAGA KEPENDIDIKAN<br>TENTANG PANITIA KEGIATAN {{ activity_title }}</h1>
<p style="text-align:center;margin-bottom:12px">NOMOR: {{ document_number }}</p>
<p>Menimbang:</p>
<ol type="a" style="margin-top:0">
  <li>bahwa dalam rangka kelancaran pelaksanaan kegiatan {{ activity_title }}, perlu menetapkan panitia kegiatan;</li>
  <li>bahwa nama-nama yang tercantum dalam Keputusan ini dianggap mampu melaksanakan tugas sebagai panitia.</li>
</ol>
<p>Mengingat:</p>
<ol>
  <li>Daftar Isian Pelaksanaan Anggaran (DIPA) Balai Guru dan Tenaga Kependidikan Tahun Anggaran {{ fiscal_year }};</li>
  <li>Kegiatan {{ activity_title }} yang dilaksanakan pada {{ activity_start }} s.d. {{ activity_end }} di {{ location }}.</li>
</ol>
<p style="text-align:center;font-weight:bold;margin-top:10px">MEMUTUSKAN:</p>
<p><strong>Menetapkan:</strong></p>
<p><strong>Kesatu:</strong> Panitia kegiatan {{ activity_title }} dengan susunan sebagai berikut:</p>
{{ committee_table }}
<p><strong>Kedua:</strong> Tugas dan tanggung jawab dilaksanakan sesuai jadwal dan ketentuan yang berlaku.</p>
<p><strong>Ketiga:</strong> Segala biaya yang timbul akibat ditetapkannya Keputusan ini dibebankan pada DIPA Balai Guru dan Tenaga Kependidikan.</p>
<p><strong>Keempat:</strong> Keputusan ini mulai berlaku pada tanggal ditetapkan.</p>
<p>Salinan Keputusan ini disampaikan kepada {{ name }}.</p>
<p class="notes">{{ notes }}</p>
<div class="ttd">
  <p>Ditetapkan di {{ office_city }}<br>pada tanggal {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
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
  <tr><td class="lbl">Hari, tanggal</td><td>: {{ activity_period }}</td></tr>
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
  <p>{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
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
  <p>{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan,</p>
  <div class="sig">{{ signature_note }}</div>
  <p><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</p>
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
@page { margin: 14mm 20mm; }
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #17233C; line-height: 1.35; }
.kop { text-align: center; border-bottom: 2px solid #17233C; padding-bottom: 6px; margin-bottom: 14px; }
.kop .k1 { font-size: 12px; font-weight: bold; letter-spacing: 0.6px; }
.kop .k2 { font-size: 14px; font-weight: bold; text-transform: uppercase; }
.kop .k3 { font-size: 9px; color: #475569; }
table.meta td { padding: 1px 0; vertical-align: top; font-size: 11px; }
table.meta td.lbl { width: 82px; }
table.data { width: 100%; border-collapse: collapse; margin: 8px 0 12px; font-size: 10px; }
table.data th, table.data td { border: 1px solid #94A3B8; padding: 4px 6px; text-align: left; vertical-align: top; }
table.data th { background: #EFF6FF; font-weight: bold; }
h1 { font-size: 13px; text-align: center; margin: 6px 0 2px; }
p { margin: 0 0 6px; text-align: justify; }
.notes { color: #475569; }
.ttd { width: 46%; margin: 16px 0 0 54%; page-break-inside: avoid; }
.ttd .sig { height: 46px; }
.small { font-size: 9px; color: #475569; }
</style>
</head>
<body>
<div class="kop">
  <div class="k1">KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH</div>
  <div class="k2">{{ office_name }}</div>
  <div class="k3">{{ office_address }}</div>
</div>
{$body}
<p class="small" style="text-align:left">{{ validity_note }} Verifikasi keaslian: {{ verification_url }}</p>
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
.sheet { border: 6px solid #1D4ED8; padding: 22px 28px; }
h1 { font-size: 30px; letter-spacing: 2px; margin: 0 0 6px; color: #1D4ED8; }
.subtitle { font-size: 13px; color: #4A5874; margin-bottom: 26px; }
.number { font-size: 12px; margin-bottom: 22px; }
.name { font-size: 26px; font-weight: bold; margin: 10px 0 18px; border-bottom: 1px solid #D6E4FB; display: inline-block; padding-bottom: 6px; }
.activity { font-size: 16px; font-weight: bold; margin: 6px 0; }
.meta { font-size: 12px; color: #4A5874; margin-top: 14px; }
.signer { margin-top: 14px; font-size: 11px; line-height: 1.5; }
.footer { margin-top: 12px; font-size: 11px; color: #4A5874; }
.qr img { width: 96px; height: 96px; }
</style>
</head>
<body>
<div class="sheet">
  <h1>SERTIFIKAT PELATIHAN</h1>
  <div class="subtitle">{{ office_name }}</div>
  <div class="number">Nomor: {{ document_number }}</div>
  <div>Diberikan kepada:</div>
  <div class="name">{{ name }}</div>
  <div>Atas keberhasilan menyelesaikan kegiatan:</div>
  <div class="activity">{{ activity_title }}</div>
  <div class="meta">Tanggal: {{ activity_date }} &middot; Jumlah JP: {{ total_jp }} &middot; Lokasi: {{ location }}</div>
  <div class="signer">{{ office_city }}, {{ letter_date }}<br>Kepala Balai Guru dan Tenaga Kependidikan<br><strong>{{ head_name }}</strong><br>NIP. {{ head_nip }}</div>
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
        $pdf = Pdf::loadHTML($this->html($doc));
        if (($doc->doc_type ?? '') === 'sertifikat') {
            $pdf->setPaper('a4', 'landscape');
        }

        return $pdf->output();
    }

    /** Isi surat setelah semua isian diganti data kegiatan dan penerima. */
    public function html(object $doc): string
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

        $isCertificate = ($doc->doc_type ?? '') === 'sertifikat';
        $data = $this->templateData($doc, $activity, $recipient);
        // Nilai isian pembuat surat tidak boleh menimpa identitas dari database.
        $payload = $isCertificate ? $payload : array_diff_key($payload, array_diff_key($data, ['notes' => true]));
        $data = array_merge($data, $payload, [
            'document_number' => $doc->document_number,
            'sinde_number' => $doc->sinde_number ?? '',
            'verification_url' => $verificationUrl,
        ]);

        $qrCode = $this->qrDataUri($verificationUrl);
        $html = (string) $template->html_body ?: '<h1>{{ document_number }}</h1><p>{{ name }}</p><p>{{ activity_title }}</p>';

        foreach ($data as $key => $value) {
            if (! is_scalar($value) && $value !== null) {
                continue;
            }
            $escaped = e((string) $value);
            $html = str_replace(['{{ '.$key.' }}', '{{'.$key.'}}'], $escaped, $html);
        }
        $html = str_replace(['{{ committee_table }}', '{{committee_table}}'], $this->committeeTable($activity), $html);
        $qrHtml = $qrCode !== '' ? '<img src="'.$qrCode.'" alt="QR Verifikasi">' : e($verificationUrl);
        $html = str_replace(['{{ qr_code }}', '{{qr_code}}'], $qrHtml, $html);

        return $html;
    }

    /** @return array<string, string> */
    private function templateData(object $doc, ?object $activity, ?object $recipient): array
    {
        $date = fn ($value) => $value ? Carbon::parse($value)->translatedFormat('d F Y') : '';
        $totalJp = (int) DB::table('class_sessions')->where('activity_id', $doc->activity_id)->sum('total_jp');
        $head = OfficeIdentity::official('head');
        $isDraft = ($doc->tte_status ?? 'draft') === 'draft';

        return [
            'name' => (string) ($recipient->name ?? ''),
            'recipient_nip' => $this->nip($recipient->id ?? null),
            'recipient_role' => $this->recipientRole($doc, $recipient),
            'activity_title' => (string) ($activity->title ?? ''),
            'activity_start' => $date($activity->starts_at ?? null),
            'activity_end' => $date($activity->ends_at ?? null),
            'activity_date' => $activity ? $this->activityDateRange($activity) : '',
            'activity_period' => $activity ? $this->activityPeriod($activity) : '',
            'fiscal_year' => (string) ($activity->fiscal_year ?? '') ?: 'berjalan',
            'location' => (string) ($activity->location ?? ''),
            'total_jp' => $totalJp > 0 ? (string) $totalJp : '-',
            'office_name' => OfficeIdentity::name(),
            'office_city' => OfficeIdentity::get('city'),
            'office_address' => OfficeIdentity::get('address') ?: 'Pelayanan Peningkatan Kompetensi Guru dan Tenaga Kependidikan',
            'letter_date' => $date($doc->submitted_at ?? $doc->created_at ?? now()),
            'head_name' => $head['name'],
            'head_nip' => $head['nip'],
            'signature_note' => $isDraft ? '[Draf, belum ditandatangani]' : '[Ditandatangani secara elektronik]',
            'validity_note' => $isDraft ? 'Dokumen ini masih draf dan belum berlaku.' : 'Dokumen ini ditandatangani secara elektronik.',
            'notes' => '',
        ];
    }

    private function nip(int|string|null $userId): string
    {
        return (string) (DB::table('gtk_profiles')->where('user_id', $userId)->value('nip') ?: '-');
    }

    private function recipientRole(object $doc, ?object $recipient): string
    {
        $userId = $recipient->id ?? null;
        $positions = DB::table('activity_committees')
            ->where('activity_id', $doc->activity_id)
            ->where('user_id', $userId)
            ->pluck('position');
        if ($positions->isNotEmpty()) {
            return $positions->map(fn ($position) => $this->positionLabel((string) $position))->implode(' / ');
        }

        return self::facilitates((int) $doc->activity_id, (string) $userId) ? 'Narasumber / Fasilitator' : 'Peserta';
    }

    public static function facilitates(int $activityId, string $userId): bool
    {
        return DB::table('class_sessions')
            ->leftJoin('session_facilitators', 'session_facilitators.class_session_id', '=', 'class_sessions.id')
            ->where('class_sessions.activity_id', $activityId)
            ->where(fn ($q) => $q->where('class_sessions.facilitator_id', $userId)->orWhere('session_facilitators.user_id', $userId))
            ->exists();
    }

    private function positionLabel(string $position): string
    {
        return match ($position) {
            'pj' => 'Penanggung Jawab',
            'ketua' => 'Ketua Panitia',
            'anggota' => 'Anggota Panitia',
            'keuangan' => 'Pengelola Keuangan',
            default => PanitiaPosition::label($position),
        };
    }

    private function committeeTable(?object $activity): string
    {
        $order = ['pj' => 0, 'ketua' => 1, 'anggota' => 2, 'keuangan' => 3];
        $members = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_committees.activity_id', $activity->id ?? 0)
            ->orderBy('activity_committees.id')
            ->get(['users.id', 'users.name', 'activity_committees.position'])
            ->sortBy(fn ($member) => $order[$member->position] ?? 9)
            ->values();

        $rows = $members->map(fn ($member, int $index) => '<tr><td>'.($index + 1).'.</td><td>'.e($member->name).'</td><td>'.e($this->nip($member->id)).'</td><td>'.e($this->positionLabel((string) $member->position)).'</td></tr>')->implode('');

        return '<table class="data"><tr><th style="width:32px">No.</th><th>Nama</th><th>NIP</th><th>Kedudukan dalam Panitia</th></tr>'
            .($rows ?: '<tr><td colspan="4">Susunan panitia belum ditetapkan.</td></tr>').'</table>';
    }

    private function activityPeriod(object $activity): string
    {
        if (! ($activity->starts_at ?? null)) {
            return '-';
        }
        $start = Carbon::parse($activity->starts_at);
        $end = Carbon::parse($activity->ends_at ?? $activity->starts_at);

        return $start->translatedFormat('l, d F Y').($start->isSameDay($end) ? '' : ' s.d. '.$end->translatedFormat('l, d F Y'));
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
