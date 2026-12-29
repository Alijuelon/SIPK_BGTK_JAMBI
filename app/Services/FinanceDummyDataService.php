<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\FinancialProfile;
use App\Models\User;
use App\Support\OfficeIdentity;
use App\Support\PanitiaPosition;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Data contoh untuk menguji alur Keuangan di lingkungan pengembangan.
 * Hanya melengkapi bagian yang kosong; data yang sudah ada tidak ditimpa.
 */
class FinanceDummyDataService
{
    public const NOTE = 'Data dummy untuk pengujian.';

    /** Sesi yang presensi pesertanya dibiarkan menunggu validasi Anggota. */
    public const PENDING_SESSION = 'Sesi Dummy Validasi Presensi';

    private const MAX_PARTICIPANTS = 10;

    private const FINAL_STATUSES = ['selected', 'confirmed', 'active_participant', 'passed'];

    /** Komponen => [satuan, tarif, kode akun, uraian]. */
    private const COMPONENTS = [
        'uang_harian' => ['OH', 150000, '524114.01', 'Uang harian peserta (dummy)'],
        'transport' => ['OK', 250000, '524114.02', 'Transport peserta (dummy)'],
        'akomodasi' => ['Malam', 450000, '524114.03', 'Akomodasi peserta (dummy)'],
        'honor_fasilitator' => ['JP', 150000, '522151.01', 'Honor fasilitator (dummy)'],
    ];

    public function __construct(private readonly FinanceFoundationService $finance) {}

    public static function available(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public static function fillable(Activity $activity): bool
    {
        return self::available()
            && ! in_array($activity->status, ['completed', 'archived'], true)
            && ! DB::table('nominative_lists')->where('activity_id', $activity->id)->where('status', 'paid')->exists();
    }

    /**
     * Kelas, peserta, dan presensi yang dipakai bersama oleh semua posisi.
     *
     * @return array{0: Collection<int, ClassSession>, 1: Collection<int, Application>}
     */
    public function prepareLearning(Activity $activity, User $actor): array
    {
        $sessions = $this->fillSessions($activity);
        $participants = $this->participants($activity);
        $this->enrollParticipants($activity, $participants, $actor);

        return [$sessions, $participants];
    }

    /**
     * Berkas, kelas, dan presensi untuk peserta yang diberikan.
     *
     * @param  Collection<int, Application>  $participants
     */
    public function enrollParticipants(Activity $activity, Collection $participants, User $actor): void
    {
        $this->fillParticipantDocuments($activity, $participants);
        $this->fillAttendance($activity, $this->fillSessions($activity), $participants, $actor);
    }

    /**
     * Menu Validasi RAB. Jadwal sesi dan daftar peserta ikut dibuat karena
     * menjadi dasar hitungan RAB. Untuk Keuangan, KAK dibuat sudah disetujui
     * PJ; untuk posisi lain KAK baru dibiarkan menunggu PJ.
     */
    public function fillPlanning(Activity $activity, User $actor, bool $approved = true): void
    {
        $pjId = DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', 'pj')->value('user_id');
        if ($pjId === null) {
            throw ValidationException::withMessages(['dummy' => 'Kegiatan ini belum memiliki PJ. Lengkapi susunan panitia terlebih dahulu.']);
        }

        $this->fillTariffs($activity);
        $this->fillSessions($activity);
        $participants = $this->participants($activity);
        $this->fillBudget($activity, $participants->count(), $actor);
        $planning = $approved ? 'approved' : 'pending';
        $this->fillPlanningDocuments($activity, $actor, (string) $pjId, $participants->count(), ['kak' => $planning, 'tor' => $planning, 'rab' => 'pending']);
        $this->fillCommitment($activity, $participants, $actor);
    }

    /** Menu Verifikasi SPJ: rekening, berkas, presensi, klaim, dan dokumen SPJ. */
    public function fillVerification(Activity $activity, User $actor): void
    {
        if (! DB::table('budget_lines')->where('activity_id', $activity->id)->exists()) {
            throw ValidationException::withMessages(['dummy' => 'Pagu anggaran belum ada. Isi menu Validasi RAB terlebih dahulu.']);
        }

        [, $participants] = $this->prepareLearning($activity, $actor);
        $this->fillRecipients($activity, $participants, $actor);
        $this->fillPlanningDocuments($activity, $actor, null, $participants->count(), ['spj' => 'pending']);
        $this->fillClaims($activity, $participants, $actor);
    }

    /** Nominatif baru dihitung setelah presensi dan rekening penerima tersedia. */
    public function assertReadyForNominative(Activity $activity): void
    {
        $recipients = DB::table('applications')->where('activity_id', $activity->id)
            ->whereIn('status', self::FINAL_STATUSES)->pluck('user_id');
        $ready = $recipients->isNotEmpty()
            && FinancialProfile::whereIn('user_id', $recipients)->count() === $recipients->count()
            && DB::table('attendance_records')->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
                ->where('class_sessions.activity_id', $activity->id)->exists();

        if (! $ready) {
            throw ValidationException::withMessages(['dummy' => 'Presensi atau rekening penerima belum lengkap. Isi menu Verifikasi SPJ terlebih dahulu.']);
        }
    }

    /** Menu Pencairan & Arsip: bukti transfer untuk nominatif yang sudah diverifikasi. */
    public function fillDisbursement(Activity $activity): void
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        if (! $list || $list->status !== 'verified') {
            throw ValidationException::withMessages(['dummy' => 'Daftar nominatif belum diverifikasi. Buat dan verifikasi di menu Nominatif & Kuitansi terlebih dahulu.']);
        }
        if (! empty($list->payment_reference) || ! empty($list->payment_proof_path)) {
            return;
        }

        $reference = self::paymentReference($activity);
        $file = $this->storeDocument($activity, 'bukti-transfer', 'Bukti Transfer', $this->table([
            'Referensi' => $reference,
            'Tanggal transfer' => today()->translatedFormat('d F Y'),
            'Jumlah penerima' => DB::table('nominative_items')->where('list_id', $list->id)->count().' orang',
            'Total bersih' => $this->rupiah((float) $list->total_net),
        ]));
        DB::table('nominative_lists')->where('id', $list->id)->update([
            'payment_reference' => $reference,
            'payment_proof_path' => $file['path'],
            'payment_proof_name' => 'bukti-transfer-dummy.pdf',
            'transfer_date' => today()->toDateString(),
            'updated_at' => now(),
        ]);
    }

    public static function paymentReference(Activity $activity): string
    {
        return 'SP2D-DUMMY-'.$activity->id;
    }

    /**
     * PDF contoh berisi data kegiatan yang sebenarnya; satu berkas per dokumen
     * agar menghapus satu dokumen tidak merusak dokumen lain.
     *
     * @return array{path: string, mime: string, size: int, sha256: string}
     */
    public function storeDocument(Activity $activity, string $slug, string $title, string $body): array
    {
        $period = $activity->starts_at->translatedFormat('d F Y').' s.d. '.$activity->ends_at->translatedFormat('d F Y');
        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233C}'
            .'.kop{text-align:center;font-weight:bold;text-transform:uppercase;border-bottom:2px solid #17233C;padding-bottom:6px}h1{font-size:14px;text-align:center}'
            .'table{width:100%;border-collapse:collapse;margin:8px 0}td,th{border:1px solid #CBD5E1;padding:4px 6px;text-align:left}th{background:#EFF6FF}.r{text-align:right}</style></head><body>'
            .'<div class="kop">'.e(OfficeIdentity::name()).'</div><h1>'.e($title).'</h1>'
            .$this->table(['Kegiatan' => $activity->title, 'Kode' => $activity->code, 'Waktu' => $period, 'Tempat' => $activity->location ?: '-'])
            .$body.'<p><em>'.self::NOTE.' Bukan dokumen resmi.</em></p></body></html>';

        $path = 'dummy-keuangan/'.$activity->id.'/'.$slug.'.pdf';
        $contents = Pdf::loadHTML($html)->output();
        Storage::disk('private')->put($path, $contents);

        return ['path' => $path, 'mime' => 'application/pdf', 'size' => strlen($contents), 'sha256' => hash('sha256', $contents)];
    }

    /** @param array<string, string|int|null> $rows */
    public function table(array $rows): string
    {
        return '<table>'.collect($rows)->map(fn ($value, $label) => '<tr><td style="width:32%">'.e($label).'</td><td>'.e((string) ($value ?? '-')).'</td></tr>')->implode('').'</table>';
    }

    private function rupiah(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * Surat tugas sekolah atau pakta integritas sesuai data pendaftar.
     *
     * @return array{path: string, mime: string, size: int, sha256: string}
     */
    public function participantDocument(Activity $activity, Application $application, string $type): array
    {
        $profile = DB::table('application_profiles')->where('application_id', $application->id)->first();
        $nip = DB::table('gtk_profiles')->where('user_id', $application->user_id)->value('nip');

        return $this->storeDocument($activity, Str::slug($type).'-'.$application->id, $type, $this->table([
            'Nama' => $profile->name ?? $application->user?->name,
            'NIP' => $nip,
            'Instansi asal' => $profile->school ?? null,
            'Wilayah' => $profile->region ?? null,
        ]).'<p>'.($type === 'Surat Tugas'
            ? 'Menugaskan nama di atas untuk mengikuti kegiatan tersebut sampai selesai.'
            : 'Menyatakan bersedia mengikuti seluruh rangkaian kegiatan dan mematuhi ketentuan yang berlaku.').'</p>');
    }

    private function fillTariffs(Activity $activity): void
    {
        $region = $activity->region ?: 'Nasional';
        $date = $activity->starts_at->toDateString();

        foreach (self::COMPONENTS as $type => [$unit, $amount]) {
            $exists = DB::table('tariff_rates')
                ->where('component_type', $type)
                ->where('is_active', true)
                ->whereIn('region_scope', [$region, 'Nasional'])
                ->whereDate('effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('tariff_rates')->insert([
                'component_type' => $type,
                'region_scope' => $region,
                'unit' => $unit,
                'amount' => $amount,
                'effective_from' => $activity->starts_at->copy()->startOfYear()->toDateString(),
                'effective_to' => $activity->ends_at->copy()->endOfYear()->toDateString(),
                'is_active' => true,
                'notes' => self::NOTE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @param array<string, string> $categories kategori => status tinjauan */
    private function fillPlanningDocuments(Activity $activity, User $actor, ?string $pjId, int $participantCount, array $categories): void
    {
        foreach ($categories as $category => $review) {
            $latest = DB::table('activity_documents')->where('activity_id', $activity->id)->where('category', $category)->latest('id')->first();
            // KAK wajib disetujui PJ agar pagu dapat divalidasi.
            $usable = $latest && ($category !== 'kak' || $review !== 'approved' || ($latest->review_status === 'approved' && $latest->reviewed_by === $pjId));
            if ($usable) {
                continue;
            }

            DB::table('activity_documents')->insert([
                'activity_id' => $activity->id,
                'category' => $category,
                'title' => strtoupper($category).' Dummy',
                'notes' => self::NOTE,
                'review_status' => $review,
                'reviewed_by' => $review === 'approved' ? $pjId : null,
                'reviewed_at' => $review === 'approved' ? now() : null,
                'original_name' => $category.'-dummy.pdf',
                'uploaded_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ] + $this->planningFile($activity, $category, $participantCount));
        }
    }

    /** @return array{path: string, mime: string, size: int, sha256: string} */
    private function planningFile(Activity $activity, string $category, int $participantCount): array
    {
        $titles = ['kak' => 'Kerangka Acuan Kerja (KAK)', 'tor' => 'Term of Reference (TOR)', 'rab' => 'Rencana Anggaran Biaya (RAB)', 'spj' => 'Surat Pertanggungjawaban (SPJ)'];
        $items = DB::table('activity_rab_items')->where('activity_id', $activity->id)->orderBy('id')->get();
        $total = $this->rupiah((float) $items->sum('total'));

        $body = match ($category) {
            'rab' => '<table><tr><th>Uraian</th><th>Volume</th><th>Harga satuan</th><th>Jumlah</th></tr>'
                .$items->map(fn ($item) => '<tr><td>'.e($item->description).'</td><td>'.e((float) $item->volume.' '.$item->unit).'</td><td class="r">'.$this->rupiah((float) $item->unit_price).'</td><td class="r">'.$this->rupiah((float) $item->total).'</td></tr>')->implode('')
                .'<tr><th colspan="3">Jumlah</th><th class="r">'.$total.'</th></tr></table>',
            'spj' => $this->table(['Kode MAK' => $activity->mak_code, 'Tahun anggaran' => $activity->fiscal_year, 'Peserta dibiayai' => $participantCount.' orang', 'Total RAB' => $total]),
            default => '<p><strong>Tujuan.</strong> Meningkatkan kompetensi guru dan tenaga kependidikan melalui '.e($activity->title).'.</p>'
                .$this->table(['Sasaran' => (int) $activity->quota.' peserta', 'Moda' => $activity->mode, 'Kode MAK' => $activity->mak_code, 'Tahun anggaran' => $activity->fiscal_year, 'Kebutuhan anggaran' => $total])
                .($category === 'kak'
                    ? '<p><strong>Susunan panitia</strong></p>'.$this->table(DB::table('activity_committees')->join('users', 'users.id', '=', 'activity_committees.user_id')->where('activity_id', $activity->id)->pluck('users.name', 'position')->mapWithKeys(fn ($name, $position) => [PanitiaPosition::label((string) $position) => $name])->all())
                    : '<p><strong>Jadwal</strong></p>'.$this->table(ClassSession::where('activity_id', $activity->id)->orderBy('starts_at')->get()->mapWithKeys(fn (ClassSession $session) => [$session->title => $session->starts_at->translatedFormat('d F Y H:i').' - '.$session->ends_at->format('H:i').' ('.(float) $session->total_jp.' JP)'])->all())),
        };

        return $this->storeDocument($activity, $category.'-dummy', $titles[$category], $body);
    }

    /** @return Collection<int, ClassSession> */
    public function fillSessions(Activity $activity): Collection
    {
        $sessions = ClassSession::where('activity_id', $activity->id)->orderBy('starts_at')->get();
        if ($sessions->isNotEmpty()) {
            return $sessions;
        }

        $class = ActivityClass::firstOrCreate(['activity_id' => $activity->id, 'name' => 'Kelas A']);
        $facilitatorId = User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('role', 'fasilitator'))
            ->value('id');

        $schedule = [
            ['Sesi Dummy 1', $activity->starts_at, '08:00', '12:00', 4],
            [self::PENDING_SESSION, $activity->starts_at, '19:00', '19:45', 1],
            ['Sesi Dummy 2', $activity->ends_at, '13:00', '17:00', 4],
        ];
        foreach ($schedule as [$title, $day, $start, $end, $jp]) {
            $session = ClassSession::create([
                'activity_id' => $activity->id,
                'activity_class_id' => $class->id,
                'facilitator_id' => $facilitatorId,
                'title' => $title,
                'starts_at' => $day->copy()->setTimeFromTimeString($start),
                'ends_at' => $day->copy()->setTimeFromTimeString($end),
                'total_jp' => $jp,
                'qr_secret_encrypted' => Str::random(40),
            ]);
            if ($facilitatorId) {
                DB::table('session_facilitators')->insert(['class_session_id' => $session->id, 'user_id' => $facilitatorId, 'created_at' => now(), 'updated_at' => now()]);
            }
            $sessions->push($session);
        }

        return $sessions;
    }

    /**
     * Pakai peserta final yang sudah ada; bila belum ada, daftarkan akun peserta.
     *
     * @return Collection<int, Application>
     */
    public function participants(Activity $activity): Collection
    {
        $final = Application::with('user')
            ->where('activity_id', $activity->id)
            ->whereIn('status', self::FINAL_STATUSES)
            ->orderBy('id')
            ->get();

        if ($final->isEmpty()) {
            $users = User::where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('role', 'peserta'))
                ->whereNotIn('id', DB::table('applications')->where('activity_id', $activity->id)->select('user_id'))
                ->whereNotIn('id', DB::table('activity_committees')->where('activity_id', $activity->id)->select('user_id'))
                ->orderBy('name')
                ->limit(min(self::MAX_PARTICIPANTS, max(1, (int) $activity->quota)))
                ->get();

            foreach ($users as $user) {
                $final->push($this->createApplication($activity, $user, 'active_participant'));
            }
        }

        if ($final->isEmpty()) {
            throw ValidationException::withMessages(['dummy' => 'Tidak ada akun peserta aktif yang dapat dipakai sebagai data dummy.']);
        }

        return $final;
    }

    /** @param Collection<int, Application> $participants */
    private function fillParticipantDocuments(Activity $activity, Collection $participants): void
    {
        foreach ($participants->values() as $index => $application) {
            if (DB::table('application_documents')->where('application_id', $application->id)->exists()) {
                continue;
            }
            DB::table('application_documents')->insert([
                'application_id' => $application->id,
                'type' => 'Surat Tugas',
                'status' => $index % 2 === 0 ? 'uploaded' : 'valid',
                'verification_status' => $index % 2 === 0 ? 'pending' : 'valid',
                'created_at' => now(),
                'updated_at' => now(),
            ] + $this->participantDocument($activity, $application, 'Surat Tugas'));
        }
    }

    public function createApplication(Activity $activity, User $user, string $status): Application
    {
        $application = Application::create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'status' => $status,
            'registration_code' => 'DUMMY-'.$activity->id.'-'.Str::upper(Str::random(6)),
            'status_notes' => self::NOTE,
            'submitted_at' => now(),
        ]);
        // Sama dengan data GTK agar surat, SPD, dan nominatif menampilkan identitas yang sama.
        $gtk = DB::table('gtk_profiles')
            ->leftJoin('schools', 'schools.id', '=', 'gtk_profiles.school_id')
            ->leftJoin('regions', 'regions.id', '=', 'schools.region_id')
            ->where('gtk_profiles.user_id', $user->id)
            ->first(['gtk_profiles.employment_status', 'gtk_profiles.rank_grade', 'schools.name as school', 'regions.name as region']);
        DB::table('application_profiles')->insert([
            'application_id' => $application->id,
            'name' => $user->name,
            'asn_status' => $gtk->employment_status ?? 'Non-ASN',
            'grade' => $gtk->rank_grade ?? null,
            'school' => $gtk->school ?? 'Sekolah Dummy',
            'level' => $activity->level,
            'region' => $gtk->region ?? $activity->region,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $application->setRelation('user', $user);
    }

    /**
     * @param  Collection<int, ClassSession>  $sessions
     * @param  Collection<int, Application>  $participants
     */
    private function fillAttendance(Activity $activity, Collection $sessions, Collection $participants, User $actor): void
    {
        $class = ActivityClass::firstOrCreate(
            ['activity_id' => $activity->id, 'id' => $sessions->first()?->activity_class_id],
            ['name' => 'Kelas A'],
        );
        $committee = DB::table('activity_committees')->where('activity_id', $activity->id)->pluck('user_id')->unique();
        $stamp = ['created_at' => now(), 'updated_at' => now()];

        foreach ($participants as $application) {
            if (! DB::table('activity_class_members')->where('activity_id', $activity->id)->where('user_id', $application->user_id)->exists()) {
                DB::table('activity_class_members')->insert(['activity_id' => $activity->id, 'activity_class_id' => $class->id, 'application_id' => $application->id, 'user_id' => $application->user_id] + $stamp);
            }
        }

        foreach ($sessions as $session) {
            $pending = $session->title === self::PENDING_SESSION;
            foreach ($participants as $application) {
                DB::table('class_session_participants')->insertOrIgnore(['class_session_id' => $session->id, 'user_id' => $application->user_id, 'application_id' => $application->id, 'status' => 'active_participant'] + $stamp);
                // Pada kegiatan berjalan, sesi mendatang dibiarkan untuk dipindai peserta.
                if ($activity->status === 'ongoing' && $session->starts_at->isFuture()) {
                    continue;
                }

                if (! DB::table('attendance_records')->where('class_session_id', $session->id)->where('user_id', $application->user_id)->exists()) {
                    DB::table('attendance_records')->insert([
                        'class_session_id' => $session->id,
                        'user_id' => $application->user_id,
                        'checked_in_at' => $session->starts_at,
                        'validated_at' => $pending ? null : now(),
                        'validated_by' => $pending ? null : $actor->id,
                        'status' => 'present',
                        'validation_status' => $pending ? 'pending' : 'validated',
                        'source' => $pending ? 'qr' : 'manual',
                        'method' => $pending ? 'qr' : 'manual',
                        'manual_reason' => $pending ? null : self::NOTE,
                    ] + $stamp);
                }
            }

            $attendees = $committee->map(fn ($id) => [$id, 'panitia']);
            if ($session->facilitator_id) {
                $attendees->push([$session->facilitator_id, 'narasumber']);
            }
            foreach ($attendees as [$userId, $type]) {
                if (! DB::table('session_attendees')->where('class_session_id', $session->id)->where('user_id', $userId)->exists()) {
                    DB::table('session_attendees')->insert(['class_session_id' => $session->id, 'user_id' => $userId, 'attendee_type' => $type, 'status' => 'present', 'note' => self::NOTE, 'recorded_by' => $actor->id, 'recorded_at' => now()] + $stamp);
                }
            }
        }
    }

    /** @param Collection<int, Application> $participants */
    private function fillRecipients(Activity $activity, Collection $participants, User $actor): void
    {
        $recipients = $participants->map(fn (Application $application) => [$application->user_id, 'peserta']);
        ClassSession::where('activity_id', $activity->id)->whereNotNull('facilitator_id')->distinct()->pluck('facilitator_id')
            ->each(fn ($id) => $recipients->push([$id, 'fasilitator']));

        foreach ($recipients->values() as $index => [$userId, $type]) {
            if (FinancialProfile::where('user_id', $userId)->exists()) {
                continue;
            }
            $account = sprintf('0000%08d', $activity->id * 1000 + $index + 1);
            $npwp = sprintf('000000000%06d', $activity->id * 1000 + $index + 1);
            $valid = $index % 2 === 1;

            // Bentuk enkripsi disamakan dengan FinanceController::profile() agar dapat dibuka.
            FinancialProfile::create([
                'user_id' => $userId,
                'recipient_type' => $type,
                'recipient_tax_status' => $this->taxStatus($userId),
                'bank_name' => 'Bank Dummy',
                'account_number_encrypted' => Crypt::encryptString($account),
                'account_number_masked' => FinancialProfile::mask($account),
                'account_holder' => User::whereKey($userId)->value('name'),
                'npwp_encrypted' => Crypt::encryptString($npwp),
                'npwp_masked' => FinancialProfile::mask($npwp),
                'verification_status' => $valid ? 'valid' : 'unverified',
                'verification_note' => self::NOTE,
                'verified_by' => $valid ? $actor->id : null,
                'verified_at' => $valid ? now() : null,
                'updated_by' => $actor->id,
            ]);
        }
    }

    /** Status pajak mengikuti golongan pada data GTK. */
    public function taxStatus(string $userId): string
    {
        $grade = (string) DB::table('gtk_profiles')->where('user_id', $userId)->value('rank_grade');

        return match (true) {
            str_starts_with($grade, 'IV') => 'asn_gol_4',
            str_starts_with($grade, 'III') => 'asn_gol_3',
            default => 'non_asn_npwp',
        };
    }

    private function fillBudget(Activity $activity, int $participantCount, User $actor): void
    {
        // Perkiraan yang sama dengan pemeriksaan Validasi Pagu (memakai kuota).
        $estimate = $this->finance->estimate($activity, max(1, (int) $activity->quota, $participantCount));
        $stamp = ['created_at' => now(), 'updated_at' => now()];

        if (! DB::table('activity_rab_items')->where('activity_id', $activity->id)->exists()) {
            foreach ($estimate['components'] as $component) {
                DB::table('activity_rab_items')->insert([
                    'activity_id' => $activity->id,
                    'description' => self::COMPONENTS[$component['component_type']][3],
                    'volume' => $component['quantity'],
                    'unit' => $component['unit'],
                    'unit_price' => $component['unit_rate'],
                    'total' => $component['subtotal'],
                    'notes' => self::NOTE,
                    'created_by' => $actor->id,
                ] + $stamp);
            }
        }

        if ($activity->budget_validated_at !== null) {
            return;
        }

        $addLine = fn (string $code, string $description, string $component, float $ceiling) => DB::table('budget_lines')->insert([
            'activity_id' => $activity->id,
            'account_code' => $code,
            'account_name' => $description,
            'description' => $description,
            'component_type' => $component,
            'ceiling' => $ceiling,
            'committed' => 0,
            'realized' => 0,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ] + $stamp);

        foreach ($estimate['components'] as $component) {
            $type = $component['component_type'];
            [, , $code, $description] = self::COMPONENTS[$type];
            $exists = DB::table('budget_lines')->where('activity_id', $activity->id)
                ->where(fn ($q) => $q->where('component_type', $type)->orWhere('account_code', $code))->exists();
            if (! $exists) {
                $addLine($code, $description, $type, ceil($component['subtotal'] * 1.25 / 100000) * 100000);
            }
        }

        $shortfall = $estimate['total'] - (float) DB::table('budget_lines')->where('activity_id', $activity->id)->sum('ceiling');
        if ($shortfall > 0) {
            $addLine('521211.'.now()->format('His'), 'Tambahan pagu (dummy)', 'umum', $shortfall);
        }
    }

    /** @param Collection<int, Application> $participants */
    private function fillCommitment(Activity $activity, Collection $participants, User $actor): void
    {
        if (DB::table('selection_proposals')->where('activity_id', $activity->id)->exists()) {
            return;
        }

        $proposalId = DB::table('selection_proposals')->insertGetId([
            'activity_id' => $activity->id,
            'created_by' => $actor->id,
            'status' => 'pending_finance_check',
            'note' => self::NOTE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ($participants->values() as $index => $application) {
            DB::table('selection_items')->insert(['proposal_id' => $proposalId, 'application_id' => $application->id, 'list_type' => 'selected', 'position' => $index + 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        try {
            $this->finance->commit($activity, $proposalId, $actor->id);
        } catch (ValidationException) {
            // Pagu asli tidak cukup: usulan tetap menunggu Cek Komitmen.
            return;
        }

        // Peserta dummy sudah aktif, jadi usulannya tidak masuk antrean Pimpinan.
        DB::table('selection_proposals')->where('id', $proposalId)->update(['status' => 'approved', 'updated_at' => now()]);
    }

    /**
     * @param  Collection<int, Application>  $participants
     */
    private function fillClaims(Activity $activity, Collection $participants, User $actor): void
    {
        if (DB::table('financial_claims')->where('activity_id', $activity->id)->exists()) {
            return;
        }

        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $amount = 200000;
        $tax = $amount * 0.02;
        $net = $amount - $tax;

        foreach (['draft', 'returned', 'verified'] as $index => $status) {
            $application = $participants->values()->get($index);
            if (! $application) {
                break;
            }

            $origin = (string) (DB::table('application_profiles')->where('application_id', $application->id)->value('region') ?: 'Kota asal');
            $file = $this->storeDocument($activity, 'bukti-transport-'.$application->id, 'Bukti Transport', $this->table([
                'Nama' => $application->user?->name,
                'Rute' => $origin.' - '.$activity->location,
                'Jumlah' => $this->rupiah($amount),
            ]));
            $line = null;
            if ($status === 'verified') {
                $line = DB::table('budget_lines')->where('activity_id', $activity->id)
                    ->orderBy('id')->lockForUpdate()->first();
                // Sama seperti verifikasi klaim biasa: nilai bersih menjadi komitmen.
                if (! $line || (float) $line->ceiling - (float) $line->committed - (float) $line->realized < $net) {
                    $status = 'draft';
                    $line = null;
                }
            }

            $claimId = DB::table('financial_claims')->insertGetId([
                'activity_id' => $activity->id,
                'user_id' => $application->user_id,
                'amount' => $amount,
                'gross_amount' => $amount,
                'tax_amount' => $tax,
                'net_amount' => $net,
                'routes' => json_encode([['from' => $origin, 'to' => $activity->location, 'amount' => $amount]]),
                'receipts' => json_encode([['path' => $file['path'], 'name' => 'bukti-transport-dummy.pdf', 'mime' => $file['mime'], 'size' => $file['size']]]),
                'note' => self::NOTE,
                'status' => $status,
                'revision_note' => $status === 'returned' ? 'Contoh revisi: lengkapi bukti perjalanan.' : null,
                'reviewed_by' => $status === 'draft' ? null : $actor->id,
            ] + $stamp);

            DB::table('financial_claim_receipts')->insert([
                'claim_id' => $claimId,
                'route_index' => 0,
                'route_from' => $origin,
                'route_to' => $activity->location,
                'amount' => $amount,
                'path' => $file['path'],
                'original_name' => 'bukti-transport-dummy.pdf',
                'mime' => $file['mime'],
                'size' => $file['size'],
                'verification_status' => ['draft' => 'pending', 'returned' => 'kurang_bukti', 'verified' => 'valid'][$status],
                'verified_by' => $status === 'draft' ? null : $actor->id,
                'verified_at' => $status === 'draft' ? null : now(),
            ] + $stamp);

            if ($status !== 'draft') {
                DB::table('financial_claim_histories')->insert(['claim_id' => $claimId, 'actor_id' => $actor->id, 'from_status' => 'draft', 'to_status' => $status, 'note' => self::NOTE] + $stamp);
            }
            if ($line) {
                DB::table('budget_lines')->where('id', $line->id)->increment('committed', $net);
            }
        }
    }
}
