<?php

namespace App\Services;

use App\Models\Application;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Template berkas pendaftaran terisi otomatis (Biodata, Pakta Integritas, SPPD awal).
 * Data sensitif didekripsi di server; tanda tangan dan tanggal dibuat di tangan ditinggal kosong.
 */
final class ApplicationTemplateService
{
    /** @var array<int, string> */
    public const TYPES = ['biodata', 'pakta_integritas', 'sppd'];

    public function render(Application $application, string $type): string
    {
        $app = $application->loadMissing(['activity', 'profile', 'user']);
        $profile = $app->profile;
        $gtk = DB::table('gtk_profiles')->where('user_id', $app->user_id)->first();
        $finance = DB::table('financial_profiles')->where('user_id', $app->user_id)->first();

        $d = [
            'nama' => $profile?->name ?? $app->user?->name ?? '-',
            'nik' => $this->decryptOrNull($profile?->nik_encrypted),
            'nuptk' => $gtk?->nuptk,
            'nip' => $gtk?->nip,
            'status' => $gtk?->employment_status,
            'golongan' => $gtk?->rank_grade,
            'jabatan' => $gtk?->position,
            'mapel' => $gtk?->subject,
            'sekolah' => $profile?->school ?? ($gtk?->school_id ? DB::table('schools')->where('id', $gtk->school_id)->value('name') : null),
            'jenjang' => $profile?->level,
            'wilayah' => $profile?->region,
            'telepon' => $app->user?->phone,
            'email' => $app->user?->email,
            'bank' => $finance?->bank_name,
            'rekening' => $this->decryptOrNull($finance?->account_number_encrypted),
            'npwp' => $this->decryptOrNull($finance?->npwp_encrypted),
            'keberangkatan' => $profile?->departure_point,
            'darurat' => $profile?->emergency_contact,
            'kegiatan' => $app->activity?->title,
            'lokasi' => $app->activity?->location,
            'mulai' => $this->dateOrNull($app->activity?->starts_at),
            'selesai' => $this->dateOrNull($app->activity?->ends_at),
            'today' => now()->format('d F Y'),
        ];

        return match ($type) {
            'biodata' => $this->biodata($d),
            'pakta_integritas' => $this->paktaIntegritas($d),
            'sppd' => $this->sppd($d),
            default => '',
        };
    }

    /** @param array<string, ?string> $d */
    private function biodata(array $d): string
    {
        $rows = [
            ['Nama Lengkap', $d['nama']],
            ['NIK', $d['nik']],
            ['NUPTK', $d['nuptk']],
            ['NIP', $d['nip']],
            ['Status Kepegawaian', $d['status']],
            ['Pangkat/Golongan', $d['golongan']],
            ['Jabatan', $d['jabatan']],
            ['Mata Pelajaran/Bidang', $d['mapel']],
            ['Satuan Pendidikan', $d['sekolah']],
            ['Jenjang', $d['jenjang']],
            ['Wilayah', $d['wilayah']],
            ['Nomor Telepon/WhatsApp', $d['telepon']],
            ['Email', $d['email']],
            ['Bank', $d['bank']],
            ['Nomor Rekening', $d['rekening']],
            ['NPWP', $d['npwp']],
            ['Kegiatan yang Diikuti', $d['kegiatan']],
        ];

        $body = '<table class="grid">';
        foreach ($rows as [$label, $value]) {
            $body .= '<tr><td class="k">'.e($label).'</td><td class="v">: '.e($value ?: '-').'</td></tr>';
        }
        $body .= '</table>';

        return $this->wrap('BIODATA PESERTA', $body, '<p>Demikian biodata ini dibuat dengan sebenar-benarnya untuk melengkapi berkas pendaftaran kegiatan.</p>');
    }

    /** @param array<string, ?string> $d */
    private function paktaIntegritas(array $d): string
    {
        $identity = '<table class="grid">'
            .'<tr><td class="k">Nama</td><td class="v">: '.e($d['nama']).'</td></tr>'
            .'<tr><td class="k">NIK</td><td class="v">: '.e($d['nik'] ?: '-').'</td></tr>'
            .'<tr><td class="k">NUPTK</td><td class="v">: '.e($d['nuptk'] ?: '-').'</td></tr>'
            .'<tr><td class="k">Jabatan/Satuan Pendidikan</td><td class="v">: '.e(($d['jabatan'] ?: '-').' / '.($d['sekolah'] ?: '-')).'</td></tr>'
            .'</table>';

        $body = '<p>Yang bertanda tangan di bawah ini, selaku peserta kegiatan <strong>'.e($d['kegiatan'] ?: '-').'</strong>, menyatakan:</p>'
            .$identity
            .'<ol>'
            .'<li>Mengikuti kegiatan dengan penuh kesadaran dan disiplin.</li>'
            .'<li>Mengikuti seluruh rangkaian kegiatan sesuai jadwal yang ditentukan.</li>'
            .'<li>Bersedia menerima sanksi berupa tidak diterbitkannya sertifikat apabila tidak menyelesaikan kegiatan.</li>'
            .'<li>Bertanggung jawab atas seluruh data dan berkas yang diserahkan.</li>'
            .'<li>Tidak menerima pungutan Selain yang telah ditetapkan penyelenggara.</li>'
            .'</ol>'
            .'<p>Demikian pakta integritas ini dibuat untuk dipertanggungjawabkan.</p>';

        return $this->wrap('PAKTA INTEGRITAS', $body, $this->signatureBlock($d['today']));
    }

    /** @param array<string, ?string> $d */
    private function sppd(array $d): string
    {
        $body = '<p>Surat Perintah Perjalanan Dinas (SPPD) atas nama:</p>'
            .'<table class="grid">'
            .'<tr><td class="k">Nama</td><td class="v">: '.e($d['nama']).'</td></tr>'
            .'<tr><td class="k">NIP/NUPTK</td><td class="v">: '.e(($d['nip'] ?: '-').' / '.($d['nuptk'] ?: '-')).'</td></tr>'
            .'<tr><td class="k">Jabatan/Golongan</td><td class="v">: '.e(($d['jabatan'] ?: '-').' / '.($d['golongan'] ?: '-')).'</td></tr>'
            .'<tr><td class="k">Satuan Pendidikan</td><td class="v">: '.e($d['sekolah'] ?: '-').'</td></tr>'
            .'<tr><td class="k">Maksud Perjalanan</td><td class="v">: Mengikuti kegiatan '.e($d['kegiatan'] ?: '-').'</td></tr>'
            .'<tr><td class="k">Tempat</td><td class="v">: '.e($d['lokasi'] ?: '-').'</td></tr>'
            .'<tr><td class="k">Tanggal Pelaksanaan</td><td class="v">: '.e($d['mulai'] ?: '-').' s.d. '.e($d['selesai'] ?: '-').'</td></tr>'
            .'<tr><td class="k">Titik Keberangkatan</td><td class="v">: '.e($d['keberangkatan'] ?: '....................................').'</td></tr>'
            .'<tr><td class="k">Kontak Darurat</td><td class="v">: '.e($d['darurat'] ?: '-').'</td></tr>'
            .'</table>'
            .'<p>Surat perintah perjalanan dinas ini diterbitkan untuk dilaksanakan dengan tertib.</p>';

        return $this->wrap('SPPD', $body, $this->signatureBlock($d['today']));
    }

    private function signatureBlock(string $today): string
    {
        return '<table class="sign"><tr><td></td><td class="right">'.e($today).'</td></tr></table>';
    }

    private function wrap(string $title, string $body, string $footer): string
    {
        return '<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 16px; text-align: center; text-decoration: underline; margin: 0 0 24px; }
        table { border-collapse: collapse; width: 100%; }
        td { vertical-align: top; padding: 3px 6px; }
        .k { width: 38%; }
        .v { width: 62%; }
        .grid td { border-bottom: 1px dotted #bbb; }
        .sign td { padding-top: 48px; }
        .right { text-align: right; width: 40%; }
        ol { padding-left: 18px; }
        ol li { margin-bottom: 4px; }
        p { margin: 8px 0; line-height: 1.5; }
    </style>
</head>
<body>
<h1>'.e($title).'</h1>
'.$body.'
'.$footer.'
</body>
</html>';
    }

    private function dateOrNull(mixed $date): ?string
    {
        return $date instanceof \Carbon\CarbonInterface ? $date->format('d F Y') : null;
    }

    private function decryptOrNull(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }
}
