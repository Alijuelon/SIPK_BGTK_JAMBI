<?php

namespace App\Services;

use App\Models\Activity;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Merender dokumen SPJ nominatif (SPD + Lembar II, Kuitansi + Rincian Biaya,
 * Daftar Hadir, dan Daftar Nominatif Penerimaan) mengikuti template resmi
 * yang diberikan Keuangan pada 2026-12-24.
 *
 * Data yang belum tersedia di master (mis. NIP PPK/Bendahara, alamat BGTK,
 * kode satker) ditampilkan sebagai "-" atau dapat diatur lewat system_settings:
 * bgtk_province, bgtk_address, bgtk_city, bgtk_unit_code.
 */
class FinanceDocumentService
{
    /** @var array<int, string> */
    private const BULAN = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    /** @var array<int, string> */
    private const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    /**
     * @param  Collection<int, \stdClass>  $items
     */
    public function render(string $format, Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $body = match ($format) {
            'spd' => $this->renderSpd($activity, $listRow, $items),
            'kuitansi' => $this->renderKuitansi($activity, $listRow, $items),
            'daftar_hadir' => $this->renderDaftarHadir($activity, $listRow, $items),
            'nominatif' => $this->renderDaftarNominatif($activity, $listRow, $items),
            'spp' => $this->renderSpp($activity, $listRow, $items),
            'spm' => $this->renderSpm($activity, $listRow, $items),
            default => '',
        };

        return $this->wrapHtml($body);
    }

    private function wrapHtml(string $body): string
    {
        $css = '@page{margin:14mm 12mm}'
            .'body{font-family:"DejaVu Sans",sans-serif;font-size:9.5px;color:#111827;line-height:1.35}'
            .'h1,h2,h3{margin:0;text-align:center}'
            .'.kop{text-align:center;font-weight:bold;line-height:1.25;border-bottom:1.5px solid #111827;padding-bottom:5px;margin-bottom:8px}'
            .'.kop .instansi{font-size:11px}.kop .unit{font-size:13px}.kop .alamat{font-size:8px;font-weight:normal}'
            .'.doc-title{font-size:12px;font-weight:bold;text-align:center;text-decoration:underline;margin:6px 0 8px}'
            .'.sub-title{font-size:10.5px;font-weight:bold;text-align:center;margin:10px 0 6px}'
            .'table{border-collapse:collapse;width:100%}'
            .'td,th{padding:3px 4px;vertical-align:top}'
            .'.bordered td,.bordered th{border:0.6px solid #111827}'
            .'.bordered th{background:#f3f4f6;font-weight:bold;text-align:center}'
            .'.no-border td{border:none;padding:1px 3px}'
            .'.meta td{padding:1px 2px;vertical-align:top}'
            .'.right{text-align:right}.center{text-align:center}.bold{font-weight:bold}.small{font-size:8px}'
            .'.nowrap{white-space:nowrap}'
            .'.sig{width:100%;margin-top:14px;page-break-inside:avoid}'
            .'.sig td{width:50%;text-align:center;vertical-align:top;padding:2px 8px}'
            .'.sig .space{height:42px}'
            .'.sheet{page-break-after:always}.sheet:last-child{page-break-after:auto}'
            .'.page-break{page-break-before:always}'
            .'.info-line{margin:2px 0}'
            .'.checkbox{letter-spacing:1px}';

        return '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>'.$css.'</style></head><body>'.$body.'</body></html>';
    }

    private function setting(string $key): string
    {
        $value = SystemSettingService::get($key);

        return is_string($value) ? trim($value) : '';
    }

    private function e(mixed $value): string
    {
        return e((string) ($value ?? ''));
    }

    private function dash(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $this->e($text) : '-';
    }

    private function rp(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 2, ',', '.');
    }

    private function tanggal(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }
        $carbon = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse((string) $date);

        return $carbon->format('d').' '.self::BULAN[(int) $carbon->format('n')].' '.$carbon->format('Y');
    }

    private function hariTanggal(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }
        $carbon = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse((string) $date);

        return self::HARI[(int) $carbon->format('w')].', '.$this->tanggal($carbon);
    }

    private function terbilang(mixed $number): string
    {
        $n = (int) round(abs((float) $number));
        if ($n === 0) {
            return 'nol';
        }

        return ucfirst(trim((string) preg_replace('/\s+/', ' ', $this->spell($n))));
    }

    private function spell(int $n): string
    {
        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return $this->spell($n - 10).' belas';
        }
        if ($n < 100) {
            return $this->spell(intdiv($n, 10)).' puluh '.$this->spell($n % 10);
        }
        if ($n < 200) {
            return 'seratus '.$this->spell($n - 100);
        }
        if ($n < 1000) {
            return $this->spell(intdiv($n, 100)).' ratus '.$this->spell($n % 100);
        }
        if ($n < 2000) {
            return 'seribu '.$this->spell($n - 1000);
        }
        if ($n < 1000000) {
            return $this->spell(intdiv($n, 1000)).' ribu '.$this->spell($n % 1000);
        }
        if ($n < 1000000000) {
            return $this->spell(intdiv($n, 1000000)).' juta '.$this->spell($n % 1000000);
        }
        if ($n < 1000000000000) {
            return $this->spell(intdiv($n, 1000000000)).' miliar '.$this->spell($n % 1000000000);
        }

        return $this->spell(intdiv($n, 1000000000000)).' triliun '.$this->spell($n % 1000000000000);
    }

    private function header(Activity $activity): string
    {
        $province = $this->setting('bgtk_province') ?: (string) ($activity->region ?: '-');
        $address = $this->setting('bgtk_address') ?: '-';

        return '<div class="kop">'
            .'<div class="instansi">KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH</div>'
            .'<div class="unit">BALAI GURU DAN TENAGA KEPENDIDIKAN PROVINSI '.$this->e($province).'</div>'
            .'<div class="alamat">'.$this->e($address).'</div>'
            .'</div>';
    }

    /**
     * @return array{name: string, nip: string, id: ?string}
     */
    private function official(string $role, ?string $position = null): array
    {
        $query = DB::table('users')
            ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->where('user_roles.role', $role)
            ->where('users.is_active', true);
        if ($position !== null) {
            $query->where('users.leadership_position', $position);
        }
        $user = $query->select('users.id', 'users.name')->first();
        if (! $user) {
            return ['name' => '-', 'nip' => '-', 'id' => null];
        }
        $nip = DB::table('gtk_profiles')->where('user_id', $user->id)->value('nip');

        return ['name' => (string) $user->name, 'nip' => $nip ? (string) $nip : '-', 'id' => (string) $user->id];
    }

    /**
     * @param  array<int, string>  $positions
     * @return array{name: string, nip: string}
     */
    private function committeeByPosition(Activity $activity, array $positions): array
    {
        $row = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_committees.activity_id', $activity->id)
            ->whereIn('activity_committees.position', $positions)
            ->select('users.id', 'users.name')
            ->first();
        if (! $row) {
            return ['name' => '-', 'nip' => '-'];
        }
        $nip = DB::table('gtk_profiles')->where('user_id', $row->id)->value('nip');

        return ['name' => (string) $row->name, 'nip' => $nip ? (string) $nip : '-'];
    }

    /**
     * @return array{name: string, nip: string}
     */
    private function committeeHead(Activity $activity): array
    {
        $rows = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_committees.activity_id', $activity->id)
            ->whereIn('activity_committees.position', ['ketua', 'pj'])
            ->select('users.id', 'users.name', 'activity_committees.position')
            ->get();
        $head = $rows->first(fn ($row) => $row->position === 'ketua') ?: $rows->first();
        if (! $head) {
            return ['name' => '-', 'nip' => '-'];
        }
        $nip = DB::table('gtk_profiles')->where('user_id', $head->id)->value('nip');

        return ['name' => (string) $head->name, 'nip' => $nip ? (string) $nip : '-'];
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(\stdClass $item, Activity $activity): array
    {
        $isPeserta = (string) ($item->recipient_type ?? '') === 'peserta';
        $base = [
            'name' => (string) ($item->name ?? ''),
            'nip' => null,
            'nuptk' => null,
            'jabatan' => null,
            'pangkat' => null,
            'instansi' => null,
            'region' => null,
            'phone' => null,
            'bank' => null,
            'account' => null,
            'npwp' => null,
        ];
        if (! $isPeserta) {
            return $base;
        }

        $userId = (string) $item->user_id;
        $gtk = DB::table('gtk_profiles')->where('user_id', $userId)->first();
        $appProfile = null;
        if (! empty($item->application_id)) {
            $appProfile = DB::table('application_profiles')->where('application_id', $item->application_id)->first();
        }
        if (! $appProfile) {
            $appProfile = DB::table('application_profiles')
                ->join('applications', 'applications.id', '=', 'application_profiles.application_id')
                ->where('applications.user_id', $userId)
                ->where('applications.activity_id', $activity->id)
                ->select('application_profiles.*')
                ->first();
        }
        $school = null;
        if ($gtk && $gtk->school_id) {
            $school = DB::table('schools')
                ->leftJoin('regions', 'regions.id', '=', 'schools.region_id')
                ->where('schools.id', $gtk->school_id)
                ->select('schools.name', 'regions.name as region_name')
                ->first();
        }
        $financial = DB::table('financial_profiles')->where('user_id', $userId)->first();

        return [
            'name' => (string) ($item->name ?? ''),
            'nip' => $gtk->nip ?? null,
            'nuptk' => $gtk->nuptk ?? null,
            'jabatan' => $gtk->employment_status ?? null,
            'pangkat' => $gtk->rank_grade ?? ($appProfile->grade ?? null),
            'instansi' => $school->name ?? ($appProfile->school ?? null),
            'region' => $school->region_name ?? ($appProfile->region ?? ($activity->region ?? null)),
            'phone' => DB::table('users')->where('id', $userId)->value('phone'),
            'bank' => $financial->bank_name ?? null,
            'account' => $financial->account_number_masked ?? null,
            'npwp' => $financial->npwp_masked ?? null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function components(\stdClass $item): array
    {
        $raw = $item->components ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    private function componentQuantity(\stdClass $item, string $type): ?float
    {
        foreach ($this->components($item) as $component) {
            if (($component['component_type'] ?? '') === $type) {
                return isset($component['quantity']) ? (float) $component['quantity'] : null;
            }
        }

        return null;
    }

    private function componentRate(\stdClass $item, string $type): ?float
    {
        foreach ($this->components($item) as $component) {
            if (($component['component_type'] ?? '') === $type) {
                return isset($component['unit_rate']) ? (float) $component['unit_rate'] : null;
            }
        }

        return null;
    }

    private function spdSequence(\stdClass $item): string
    {
        return str_pad((string) ($item->id ?? 0), 4, '0', STR_PAD_LEFT);
    }

    private function spdNumber(Activity $activity, \stdClass $item): string
    {
        $year = (int) ($activity->fiscal_year ?: now()->format('Y'));
        $unit = $this->setting('bgtk_unit_code') ?: '-';

        return $this->spdSequence($item).'/B7.'.$unit.'/KU.01.02/'.$year;
    }

    private function kuitansiNumber(Activity $activity, \stdClass $listRow, \stdClass $item): string
    {
        $year = (int) ($activity->fiscal_year ?: now()->format('Y'));

        return 'KW/'.$year.'/'.($listRow->id ?? 0).'/'.$this->spdSequence($item);
    }

    /**
     * @return array{number: string, date: string}
     */
    private function suratTugas(Activity $activity, \stdClass $item): array
    {
        $row = DB::table('tte_documents')
            ->where('activity_id', $activity->id)
            ->where('doc_type', 'surat_tugas')
            ->when(! empty($item->user_id), fn ($q) => $q->where('user_id', $item->user_id))
            ->latest('id')
            ->first();
        if (! $row) {
            return ['number' => '-', 'date' => '-'];
        }

        return [
            'number' => (string) ($row->document_number ?: ($row->sinde_number ?: '-')),
            'date' => $this->tanggal($row->created_at ?? null),
        ];
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderSpd(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $province = $this->setting('bgtk_province') ?: (string) ($activity->region ?: '-');
        $city = $this->setting('bgtk_city') ?: (string) ($activity->region ?: '-');
        $address = $this->setting('bgtk_address') ?: '-';
        $ppk = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $days = max(1, $activity->starts_at->diffInDays($activity->ends_at) + 1);
        $online = strtolower((string) $activity->mode) === 'daring';
        $mak = (string) ($activity->mak_code ?: '-');
        $issueDate = $this->tanggal(now());

        $html = '';
        foreach ($items as $item) {
            $profile = $this->profile($item, $activity);
            $st = $this->suratTugas($activity, $item);
            $nomor = $this->spdNumber($activity, $item);
            $berangkat = (string) ($profile['region'] ?: ($activity->region ?: '-'));
            $tujuan = (string) ($activity->location ?: '-');
            $transport = $online ? 'Daring' : 'Angkutan Darat';
            $unitKerja = (string) ($profile['instansi'] ?: '-');
            $maksud = (string) ($item->recipient_type ?? '') === 'peserta'
                ? 'Mengikuti kegiatan '.$activity->title
                : 'Menjadi narasumber/fasilitator kegiatan '.$activity->title;

            $html .= '<div class="sheet">'.$this->header($activity)
                .'<table class="meta no-border" style="width:55%">'
                .'<tr><td style="width:90px">Lembar ke</td><td>: 1</td></tr>'
                .'<tr><td>Kode No.</td><td>: -</td></tr>'
                .'<tr><td>Nomor</td><td>: '.$this->e($nomor).'</td></tr>'
                .'</table>'
                .'<div class="doc-title">SURAT PERJALANAN DINAS (SPD)</div>'
                .'<table class="bordered">'
                .'<tr><td style="width:30px">1.</td><td style="width:30%">Pejabat Pembuat Komitmen</td><td>'.$this->e($ppk['name']).'</td></tr>'
                .'<tr><td>2.</td><td>Nama / NIP Pegawai yang melaksanakan perjalanan dinas</td><td>'.$this->e($profile['name']).' / '.$this->dash($profile['nip']).'</td></tr>'
                .'<tr><td>3.</td><td>a. Pangkat dan Golongan</td><td>'.$this->dash($profile['pangkat']).'</td></tr>'
                .'<tr><td></td><td>b. Jabatan / Instansi</td><td>'.$this->dash($profile['jabatan']).' / '.$this->dash($profile['instansi']).'</td></tr>'
                .'<tr><td></td><td>c. Tingkat Biaya Perjalanan Dinas</td><td>-</td></tr>'
                .'<tr><td>4.</td><td>Maksud Perjalanan Dinas</td><td>'.$this->e($maksud).'</td></tr>'
                .'<tr><td>5.</td><td>Alat angkutan yang dipergunakan</td><td>'.$this->e($transport).'</td></tr>'
                .'<tr><td>6.</td><td>a. Tempat berangkat</td><td>'.$this->dash($berangkat).'</td></tr>'
                .'<tr><td></td><td>b. Tempat tujuan</td><td>'.$this->dash($tujuan).'</td></tr>'
                .'<tr><td>7.</td><td>a. Lamanya Perjalanan Dinas</td><td>'.$days.' ('.$this->e($this->terbilang($days)).') hari</td></tr>'
                .'<tr><td></td><td>b. Tanggal berangkat</td><td>'.$this->tanggal($activity->starts_at).'</td></tr>'
                .'<tr><td></td><td>c. Tanggal harus kembali / tiba di tempat baru</td><td>'.$this->tanggal($activity->ends_at).'</td></tr>'
                .'<tr><td>8.</td><td>Pengikut : Nama / Tanggal Lahir / Keterangan</td><td>-</td></tr>'
                .'<tr><td>9.</td><td>Pembebanan Anggaran :<br>a. Instansi<br>b. Akun</td><td><br>Balai Guru dan Tenaga Kependidikan Provinsi '.$this->e($province).'<br>'.$this->e($mak).'</td></tr>'
                .'<tr><td>10.</td><td>Keterangan lain-lain</td><td>Surat Tugas Nomor '.$this->e($st['number']).' tanggal '.$this->e($st['date']).'</td></tr>'
                .'</table>'
                .'<table class="sig"><tr><td></td><td>'
                .'Dikeluarkan di : '.$this->dash($city).'<br>'
                .'Tanggal : '.$issueDate.'<br>'
                .'Pejabat Pembuat Komitmen,<div class="space"></div>'
                .'<strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip'])
                .'</td></tr></table>'

                .'<div class="page-break"></div>'
                .'<div class="kop">'
                .'<div class="instansi">KEMENTERIAN PENDIDIKAN DASAR DAN MENENGAH</div>'
                .'<div class="unit">BALAI GURU DAN TENAGA KEPENDIDIKAN PROVINSI '.$this->e($province).'</div>'
                .'<div class="alamat">'.$this->e($address).'</div>'
                .'</div>'
                .'<div class="sub-title">LEMBAR II — PENGESAHAN TIBA / BERANGKAT<br><span style="font-weight:normal;font-size:9px">SPD Nomor: '.$this->e($nomor).'</span></div>'
                .'<table class="bordered">'
                .'<tr>'
                .'<td style="width:50%">'
                .'<strong>I. Berangkat dari</strong> : '.$this->dash($berangkat).'<br>'
                .'<em>(Tempat Kedudukan)</em><br>'
                .'Ke : '.$this->dash($tujuan).'<br>'
                .'Pada Tanggal : '.$this->tanggal($activity->starts_at).'<br>'
                .'<div style="margin-top:8px">Kepala '.$this->e($unitKerja).',</div>'
                .'<div style="height:38px"></div>'
                .'<strong>-</strong><br>NIP. -'
                .'</td>'
                .'<td style="width:50%">'
                .'<strong>II. Tiba di</strong> : '.$this->dash($tujuan).'<br>'
                .'Pada Tanggal : '.$this->tanggal($activity->starts_at).'<br><br>'
                .'Kepala / Pejabat yang berwenang,<div style="height:38px"></div>'
                .'<strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'<br><br>'
                .'<strong>Berangkat dari</strong> : '.$this->dash($tujuan).'<br>'
                .'Ke : '.$this->dash($berangkat).'<br>'
                .'Pada Tanggal : '.$this->tanggal($activity->ends_at).'<br>'
                .'Kepala / Pejabat yang berwenang,<div style="height:38px"></div>'
                .'<strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip'])
                .'</td>'
                .'</tr>'
                .'<tr><td colspan="2">'
                .'<strong>III. Tiba kembali di</strong> : '.$this->dash($berangkat).'<br>'
                .'Pada Tanggal : '.$this->tanggal($activity->ends_at).'<br>'
                .'Telah diperiksa dengan keterangan bahwa perjalanan tersebut atas perintahnya dan semata-mata untuk kepentingan jabatan dalam waktu yang sesingkat-singkatnya.'
                .'<div style="margin-top:8px">Pejabat Pembuat Komitmen,</div>'
                .'<div style="height:38px"></div>'
                .'<strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip'])
                .'</td></tr>'
                .'<tr><td colspan="2"><strong>IV. Catatan Lain-Lain</strong><div style="height:30px"></div></td></tr>'
                .'<tr><td colspan="2" class="small"><strong>V. PERHATIAN:</strong><br>PPK yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, para pejabat yang mengesahkan tanggal berangkat/tiba, serta bendahara pengeluaran bertanggung jawab berdasarkan peraturan-peraturan Keuangan Negara apabila negara menderita rugi akibat kesalahan, kelalaian, dan kealpaannya.</td></tr>'
                .'</table>'
                .'</div>';
        }

        return $html;
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderKuitansi(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $province = $this->setting('bgtk_province') ?: (string) ($activity->region ?: '-');
        $city = $this->setting('bgtk_city') ?: (string) ($activity->region ?: '-');
        $ppk = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $bendahara = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $days = max(1, $activity->starts_at->diffInDays($activity->ends_at) + 1);
        $year = (int) ($activity->fiscal_year ?: now()->format('Y'));
        $mak = (string) ($activity->mak_code ?: '-');
        $location = (string) ($activity->location ?: '-');
        $issueDate = $this->tanggal(now());

        $html = '';
        foreach ($items as $item) {
            $profile = $this->profile($item, $activity);
            $nomorSpd = $this->spdNumber($activity, $item);
            $nomorBukti = $this->kuitansiNumber($activity, $listRow, $item);
            $gross = (float) $item->gross_amount;
            $tax = (float) $item->tax_amount;
            $net = (float) $item->net_amount;
            $paidDate = ! empty($item->paid_at) ? $this->tanggal($item->paid_at) : '-';
            $berangkat = (string) ($profile['region'] ?: ($activity->region ?: '-'));
            $tujuan = $location;

            $rows = '';
            $index = 1;
            $hasComponent = false;
            foreach ($this->components($item) as $component) {
                $type = (string) ($component['component_type'] ?? '');
                $qty = (float) ($component['quantity'] ?? 0);
                $rate = (float) ($component['unit_rate'] ?? 0);
                $subtotal = (float) ($component['subtotal'] ?? 0);
                $unit = (string) ($component['unit'] ?? '');
                $label = match ($type) {
                    'transport' => 'Transport PP ('.$berangkat.' - '.$tujuan.')',
                    'uang_harian' => 'Uang Harian ('.rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',').' '.($unit ?: 'hari').' x '.$this->rp($rate).')',
                    'akomodasi' => 'Biaya Penginapan ('.rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',').' '.($unit ?: 'malam').' x '.$this->rp($rate).')',
                    'honor_fasilitator' => 'Honor Fasilitator ('.rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',').' '.($unit ?: 'JP').' x '.$this->rp($rate).')',
                    default => ucfirst(str_replace('_', ' ', $type)),
                };
                $ket = match ($type) {
                    'transport' => 'At cost / Bukti terlampir',
                    'akomodasi' => 'Hotel / 30% Lumpsum',
                    default => 'Lumpsum',
                };
                $rows .= '<tr><td class="center">'.$index++.'</td><td>'.$this->e($label).'</td><td class="right nowrap">'.$this->rp($subtotal).'</td><td>'.$ket.'</td></tr>';
                $hasComponent = true;
            }
            if (! $hasComponent) {
                $rows .= '<tr><td class="center">1</td><td>Biaya Perjalanan Dinas</td><td class="right nowrap">'.$this->rp($gross).'</td><td>Lumpsum</td></tr>';
            }

            $html .= '<div class="sheet">'
                .'<table class="meta no-border">'
                .'<tr><td style="width:140px">TAHUN ANGGARAN</td><td>: '.$year.'</td></tr>'
                .'<tr><td>NOMOR BUKTI</td><td>: '.$this->e($nomorBukti).'</td></tr>'
                .'<tr><td>MATA ANGGARAN</td><td>: '.$this->e($mak).'</td></tr>'
                .'</table>'
                .'<div class="doc-title">KUITANSI / BUKTI PEMBAYARAN</div>'
                .'<table class="bordered">'
                .'<tr><td style="width:28%">Sudah terima dari</td><td>Kuasa Pengguna Anggaran / Pejabat Pembuat Komitmen<br>Balai Guru dan Tenaga Kependidikan Provinsi '.$this->e($province).'</td></tr>'
                .'<tr><td>Jumlah uang</td><td><strong>'.$this->rp($gross).',-</strong></td></tr>'
                .'<tr><td>Terbilang</td><td># '.$this->e($this->terbilang($gross)).' rupiah #</td></tr>'
                .'<tr><td>Untuk pembayaran</td><td>Biaya Perjalanan Dinas dalam rangka '.$this->e($activity->title).' di '.$this->e($location).' selama '.$days.' hari pada tanggal '.$this->tanggal($activity->starts_at).' s.d. '.$this->tanggal($activity->ends_at).' sesuai SPD Nomor '.$this->e($nomorSpd).' tanggal '.$issueDate.'.</td></tr>'
                .'</table>'
                .'<table class="sig"><tr><td></td><td>'
                .$this->dash($city).', '.$issueDate.'<br>Yang Menerima,<div class="space"></div>'
                .'<strong>'.$this->e($profile['name']).'</strong><br>NIP. '.$this->dash($profile['nip'])
                .'</td></tr></table>'
                .'<table class="sig" style="margin-top:6px"><tr>'
                .'<td style="text-align:left">Setuju dibebankan pada mata anggaran berkenaan,<br>An. Kuasa Pengguna Anggaran<br>Pejabat Pembuat Komitmen,<div class="space"></div><strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'</td>'
                .'<td style="text-align:left">Lunas dibayar tanggal '.$paidDate.'<br>Bendahara Pengeluaran,<div class="space"></div><strong>'.$this->e($bendahara['name']).'</strong><br>NIP. '.$this->e($bendahara['nip']).'</td>'
                .'</tr></table>'

                .'<div class="page-break"></div>'
                .'<div class="sub-title">RINCIAN BIAYA PERJALANAN DINAS</div>'
                .'<table class="meta no-border" style="width:65%">'
                .'<tr><td style="width:150px">Lampiran SPD Nomor</td><td>: '.$this->e($nomorSpd).'</td></tr>'
                .'<tr><td>Tanggal</td><td>: '.$issueDate.'</td></tr>'
                .'</table>'
                .'<table class="bordered" style="margin-top:6px">'
                .'<tr><th style="width:30px">No.</th><th>Perincian Biaya</th><th style="width:120px">Jumlah (Rp)</th><th style="width:140px">Keterangan</th></tr>'
                .$rows
                .'<tr><td colspan="2" class="bold right">JUMLAH</td><td class="bold right nowrap">'.$this->rp($gross).'</td><td></td></tr>'
                .'</table>'
                .'<p class="info-line">Terbilang : # '.$this->e($this->terbilang($gross)).' rupiah #</p>'
                .($tax > 0 ? '<p class="info-line small">Potongan PPh : '.$this->rp($tax).' &middot; Jumlah diterima (netto) : '.$this->rp($net).'</p>' : '')
                .'<table class="sig" style="margin-top:8px"><tr>'
                .'<td style="text-align:left">'.$this->dash($city).', '.$issueDate.'<br>Telah dibayar sejumlah<br><strong>'.$this->rp($gross).',-</strong><br>Bendahara Pengeluaran,<div class="space"></div><strong>'.$this->e($bendahara['name']).'</strong><br>NIP. '.$this->e($bendahara['nip']).'</td>'
                .'<td style="text-align:left">Telah menerima jumlah uang sebesar<br><strong>'.$this->rp($gross).',-</strong><br>Yang Menerima,<div class="space"></div><strong>'.$this->e($profile['name']).'</strong><br>NIP. '.$this->dash($profile['nip']).'</td>'
                .'</tr></table>'
                .'<div class="sub-title" style="margin-top:10px">PERHITUNGAN SPD RAMPUNG</div>'
                .'<table class="meta no-border" style="width:70%">'
                .'<tr><td style="width:160px">Ditetapkan sejumlah</td><td>: '.$this->rp($gross).',-</td></tr>'
                .'<tr><td>Yang telah dibayar semula</td><td>: '.$this->rp($gross).',-</td></tr>'
                .'<tr><td>Sisa kurang / lebih</td><td>: Rp 0,-</td></tr>'
                .'</table>'
                .'<table class="sig"><tr><td></td><td>Pejabat Pembuat Komitmen,<div class="space"></div><strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'</td></tr></table>'
                .'</div>';
        }

        return $html;
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderDaftarHadir(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $location = (string) ($activity->location ?: '-');
        $ketua = $this->committeeHead($activity);
        $participants = $items->filter(fn ($item) => (string) ($item->recipient_type ?? '') === 'peserta')->values();
        if ($participants->isEmpty()) {
            $participants = $items->values();
        }

        $rows = '';
        foreach ($participants as $index => $item) {
            $profile = $this->profile($item, $activity);
            $identitas = $profile['nip'] ?: ($profile['nuptk'] ?: null);
            $instansi = $profile['instansi'] ?: '-';
            if (! empty($profile['region'])) {
                $instansi .= ' / '.$profile['region'];
            }
            $rows .= '<tr>'
                .'<td class="center">'.($index + 1).'</td>'
                .'<td>'.$this->e($profile['name']).'</td>'
                .'<td>'.$this->dash($identitas).'</td>'
                .'<td>'.$this->dash($profile['jabatan']).'</td>'
                .'<td>'.$this->e($instansi).'</td>'
                .'<td>'.$this->dash($profile['phone']).'</td>'
                .'<td style="height:26px"></td>'
                .'</tr>';
        }

        $html = '';
        $cursor = $activity->starts_at->copy();
        $end = $activity->ends_at->copy();
        while ($cursor->lte($end)) {
            $html .= '<div class="sheet">'.$this->header($activity)
                .'<div class="doc-title">DAFTAR HADIR PESERTA</div>'
                .'<table class="meta no-border" style="width:75%">'
                .'<tr><td style="width:120px">Nama Kegiatan</td><td>: '.$this->e($activity->title).'</td></tr>'
                .'<tr><td>Hari / Tanggal</td><td>: '.$this->hariTanggal($cursor).'</td></tr>'
                .'<tr><td>Tempat</td><td>: '.$this->e($location).'</td></tr>'
                .'</table>'
                .'<table class="bordered" style="margin-top:6px">'
                .'<tr><th style="width:26px">No.</th><th>Nama Lengkap &amp; Gelar</th><th>NIP / NUPTK</th><th>Jabatan</th><th>Instansi / Asal Kab/Kota</th><th>No. HP</th><th style="width:90px">Tanda Tangan</th></tr>'
                .$rows
                .'</table>'
                .'<table class="sig"><tr><td></td><td>Mengetahui,<br>Ketua Panitia / Penanggung Jawab Kegiatan,<div class="space"></div><strong>'.$this->e($ketua['name']).'</strong><br>NIP. '.$this->dash($ketua['nip']).'</td></tr></table>'
                .'</div>';
            $cursor->addDay();
        }

        return $html;
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderDaftarNominatif(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $location = (string) ($activity->location ?: '-');
        $ppk = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $bendahara = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $days = max(1, $activity->starts_at->diffInDays($activity->ends_at) + 1);
        $mak = (string) ($activity->mak_code ?: '-');
        $paidDate = ! empty($listRow->paid_at) ? $this->tanggal($listRow->paid_at) : '-';
        $onlyPeserta = $items->every(fn ($item) => (string) ($item->recipient_type ?? '') === 'peserta');
        $judul = 'DAFTAR NOMINATIF PENERIMAAN UANG HARIAN / BIAYA TRANSPORT'.($onlyPeserta ? ' PESERTA' : ' PESERTA & FASILITATOR');

        $rows = '';
        $totalGross = 0.0;
        $totalTax = 0.0;
        $totalNet = 0.0;
        foreach ($items as $index => $item) {
            $profile = $this->profile($item, $activity);
            $gross = (float) $item->gross_amount;
            $tax = (float) $item->tax_amount;
            $net = (float) $item->net_amount;
            $totalGross += $gross;
            $totalTax += $tax;
            $totalNet += $net;
            $vol = $this->componentQuantity($item, 'uang_harian') ?? $days;
            $satuan = $this->componentRate($item, 'uang_harian');
            $instansi = $profile['instansi'] ?: '-';
            if (! empty($profile['region'])) {
                $instansi .= ' / '.$profile['region'];
            }
            $rekening = trim((string) ($profile['account'] ?? '').' '.(string) ($profile['bank'] ?? ''));
            $rows .= '<tr>'
                .'<td class="center">'.($index + 1).'</td>'
                .'<td>'.$this->e($profile['name']).'</td>'
                .'<td>'.$this->e($instansi).'</td>'
                .'<td class="center">'.$this->dash($profile['pangkat']).'</td>'
                .'<td class="center">'.rtrim(rtrim(number_format($vol, 2, ',', '.'), '0'), ',').'</td>'
                .'<td class="right nowrap">'.($satuan !== null ? $this->rp($satuan) : '-').'</td>'
                .'<td class="right nowrap">'.$this->rp($gross).'</td>'
                .'<td class="right nowrap">'.$this->rp($tax).'</td>'
                .'<td class="right nowrap">'.$this->rp($net).'</td>'
                .'<td>'.$this->dash($rekening).'</td>'
                .'<td style="height:26px"></td>'
                .'</tr>';
        }

        return '<div class="sheet">'.$this->header($activity)
            .'<div class="doc-title">'.$judul.'</div>'
            .'<table class="meta no-border" style="width:80%">'
            .'<tr><td style="width:120px">Kegiatan</td><td>: '.$this->e($activity->title).'</td></tr>'
            .'<tr><td>Tanggal</td><td>: '.$this->tanggal($activity->starts_at).' s.d. '.$this->tanggal($activity->ends_at).'</td></tr>'
            .'<tr><td>Tempat</td><td>: '.$this->e($location).'</td></tr>'
            .'<tr><td>Kode Anggaran</td><td>: '.$this->e($mak).'</td></tr>'
            .'</table>'
            .'<table class="bordered small" style="margin-top:6px">'
            .'<tr><th style="width:22px">No.</th><th>Nama Penerima</th><th>Instansi / Asal</th><th>Gol.</th><th>Vol (Hari)</th><th>Satuan (Rp)</th><th>Jumlah Bruto (Rp)</th><th>Potongan PPh (Rp)</th><th>Jumlah Diterima (Rp)</th><th>No. Rekening &amp; Nama Bank</th><th style="width:70px">Tanda Tangan</th></tr>'
            .$rows
            .'<tr class="bold"><td colspan="6" class="right">JUMLAH TOTAL</td><td class="right nowrap">'.$this->rp($totalGross).'</td><td class="right nowrap">'.$this->rp($totalTax).'</td><td class="right nowrap">'.$this->rp($totalNet).'</td><td colspan="2"></td></tr>'
            .'</table>'
            .'<table class="sig" style="margin-top:10px"><tr>'
            .'<td style="text-align:left">Setuju dibayar,<br>Pejabat Pembuat Komitmen,<div class="space"></div><strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'</td>'
            .'<td style="text-align:left">Lunas dibayar tanggal '.$paidDate.'<br>Bendahara Pengeluaran,<div class="space"></div><strong>'.$this->e($bendahara['name']).'</strong><br>NIP. '.$this->e($bendahara['nip']).'</td>'
            .'</tr></table>'
            .'</div>';
    }

    /**
     * E1: Surat Permintaan Pembayaran (SPP) untuk daftar nominatif.
     *
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderSpp(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $ppk = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $bendahara = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $totalNet = (float) $items->sum('net_amount');
        $number = (string) ($listRow->spp_number ?: '-');
        $date = $this->tanggal($listRow->verified_at ?? now());
        $year = (int) ($activity->fiscal_year ?: now()->format('Y'));
        $mak = (string) ($activity->mak_code ?: '-');

        return '<div class="sheet">'.$this->header($activity)
            .'<div class="doc-title">SURAT PERMINTAAN PEMBAYARAN (SPP)</div>'
            .'<table class="meta no-border" style="width:85%">'
            .'<tr><td style="width:130px">Nomor</td><td>: '.$this->e($number).'</td></tr>'
            .'<tr><td>Tanggal</td><td>: '.$this->e($date).'</td></tr>'
            .'<tr><td>Kegiatan</td><td>: '.$this->e($activity->title).'</td></tr>'
            .'<tr><td>Tahun Anggaran</td><td>: '.$year.'</td></tr>'
            .'<tr><td>Kode MAK</td><td>: '.$this->e($mak).'</td></tr>'
            .'</table>'
            .'<table class="bordered" style="margin-top:8px">'
            .'<tr><th style="width:30px">No.</th><th>Uraian</th><th style="width:160px">Jumlah (Rp)</th></tr>'
            .'<tr><td class="center">1</td><td>Pembayaran daftar nominatif kegiatan '.$this->e($activity->title).'</td><td class="right nowrap">'.$this->rp($totalNet).'</td></tr>'
            .'<tr class="bold"><td colspan="2" class="right">JUMLAH</td><td class="right nowrap">'.$this->rp($totalNet).'</td></tr>'
            .'</table>'
            .'<p>Terbilang: <em>'.$this->e($this->terbilang($totalNet)).' rupiah</em></p>'
            .'<table class="sig"><tr>'
            .'<td style="text-align:left">Mengetahui,<br>Pejabat Pembuat Komitmen,<div class="space"></div><strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'</td>'
            .'<td style="text-align:left">Menerima,<br>Bendahara Pengeluaran,<div class="space"></div><strong>'.$this->e($bendahara['name']).'</strong><br>NIP. '.$this->e($bendahara['nip']).'</td>'
            .'</tr></table>'
            .'</div>';
    }

    /**
     * E1: Surat Perintah Membayar (SPM) untuk daftar nominatif.
     *
     * @param  Collection<int, \stdClass>  $items
     */
    private function renderSpm(Activity $activity, \stdClass $listRow, Collection $items): string
    {
        $ppk = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $ppspm = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $bendahara = $this->committeeByPosition($activity, ['keuangan', 'ketua', 'pj']);
        $totalNet = (float) $items->sum('net_amount');
        $number = (string) ($listRow->spm_number ?: '-');
        $date = $this->tanggal($listRow->verified_at ?? now());
        $year = (int) ($activity->fiscal_year ?: now()->format('Y'));
        $mak = (string) ($activity->mak_code ?: '-');

        return '<div class="sheet">'.$this->header($activity)
            .'<div class="doc-title">SURAT PERINTAH MEMBAYAR (SPM)</div>'
            .'<table class="meta no-border" style="width:85%">'
            .'<tr><td style="width:130px">Nomor</td><td>: '.$this->e($number).'</td></tr>'
            .'<tr><td>Tanggal</td><td>: '.$this->e($date).'</td></tr>'
            .'<tr><td>Kegiatan</td><td>: '.$this->e($activity->title).'</td></tr>'
            .'<tr><td>Tahun Anggaran</td><td>: '.$year.'</td></tr>'
            .'<tr><td>Kode MAK</td><td>: '.$this->e($mak).'</td></tr>'
            .'</table>'
            .'<table class="bordered" style="margin-top:8px">'
            .'<tr><th style="width:30px">No.</th><th>Uraian</th><th style="width:160px">Jumlah (Rp)</th></tr>'
            .'<tr><td class="center">1</td><td>Perintah membayar daftar nominatif kegiatan '.$this->e($activity->title).'</td><td class="right nowrap">'.$this->rp($totalNet).'</td></tr>'
            .'<tr class="bold"><td colspan="2" class="right">JUMLAH</td><td class="right nowrap">'.$this->rp($totalNet).'</td></tr>'
            .'</table>'
            .'<p>Terbilang: <em>'.$this->e($this->terbilang($totalNet)).' rupiah</em></p>'
            .'<table class="sig"><tr>'
            .'<td style="text-align:left">Pejabat Pembuat Komitmen,<div class="space"></div><strong>'.$this->e($ppk['name']).'</strong><br>NIP. '.$this->e($ppk['nip']).'</td>'
            .'<td style="text-align:left">Pejabat Penanda Tangan SPM,<div class="space"></div><strong>'.$this->e($ppspm['name']).'</strong><br>NIP. '.$this->e($ppspm['nip']).'</td>'
            .'</tr></table>'
            .'<p class="small">Dibayarkan kepada Bendahara Pengeluaran: '.$this->e($bendahara['name']).' (NIP. '.$this->e($bendahara['nip']).')</p>'
            .'</div>';
    }
}
