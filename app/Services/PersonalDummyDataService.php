<?php

namespace App\Services;

use App\Http\Controllers\FinanceController;
use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\FinancialProfile;
use App\Models\GraduationResult;
use App\Models\User;
use App\Support\OfficeIdentity;
use App\Support\PanitiaPosition;
use App\Support\ParticipantStatus;
use App\Support\ReferenceOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Data contoh per menu untuk peran di luar ruang kerja kegiatan (peserta,
 * fasilitator, admin, pimpinan). Semua memakai kegiatan khusus berkode
 * `DUMMY-*`, sehingga kegiatan lain tidak tersentuh.
 */
class PersonalDummyDataService
{
    /** Peran => [kunci menu => label]. */
    public const MENUS = [
        'peserta' => ['program' => 'Program', 'kegiatan-saya' => 'Kegiatan Saya', 'surat' => 'Surat & SPD', 'sertifikat' => 'Sertifikat'],
        'fasilitator' => ['kelas' => 'Kelas & Kegiatan', 'riwayat' => 'Riwayat Mengajar', 'pembayaran' => 'Biodata & Data Penerima'],
        'admin_bgtk' => ['kegiatan' => 'Kegiatan', 'persuratan' => 'Persuratan'],
        'pimpinan' => ['persetujuan' => 'Persetujuan'],
    ];

    private const NOTE = FinanceDummyDataService::NOTE;

    private const CLASSMATES = 3;

    /** @var array<string, string>|null posisi => id akun yang ditetapkan pemanggil */
    private ?array $team = null;

    public function __construct(
        private readonly FinanceDummyDataService $finance,
        private readonly PanitiaDummyDataService $panitia,
        private readonly OfficialDocumentService $letters,
        private readonly TteSigningService $signing,
    ) {}

    /**
     * Tetapkan susunan panitia untuk kegiatan yang dibuat berikutnya.
     *
     * @param  array<string, string>  $team  posisi => id akun
     */
    public function useTeam(array $team): self
    {
        $this->team = $team;

        return $this;
    }

    public function fill(Request $request, User $actor, string $role, string $menu): void
    {
        match ("{$role}.{$menu}") {
            'peserta.program' => $this->fillPrograms($actor),
            'peserta.kegiatan-saya' => $this->fillMyActivity($actor),
            'peserta.surat' => $this->fillMyLetters($request, $actor),
            'peserta.sertifikat' => $this->fillMyCertificate($actor),
            'fasilitator.kelas' => $this->fillTeaching($this->runningActivity($actor), $actor),
            'fasilitator.riwayat' => $this->fillTeachingHistory($actor),
            'fasilitator.pembayaran' => $this->fillPaymentProfile($actor),
            'admin_bgtk.kegiatan' => $this->createActivity('DUMMY-KEGIATAN', 'Kegiatan Dummy', $actor),
            'admin_bgtk.persuratan' => $this->fillOutgoingLetters(),
            'pimpinan.persetujuan' => $this->fillProposal($actor),
            default => throw new InvalidArgumentException("Menu dummy tidak dikenal: {$role}.{$menu}"),
        };
    }

    private function fillPrograms(User $actor): void
    {
        foreach (['Luring', 'Daring'] as $mode) {
            $prefix = 'DUMMY-PROGRAM-'.strtoupper($mode);
            $open = Activity::where('code', 'like', $prefix.'%')->where('status', 'open')
                ->whereDate('registration_closes_at', '>=', today())->exists();
            if (! $open) {
                $this->createActivity($prefix, "Program Dummy {$mode}", $actor, ['mode' => $mode, 'targets' => null] + $this->approved('open'));
            }
        }
    }

    private function fillMyActivity(User $actor): void
    {
        $activity = $this->runningActivity($actor);
        $this->enroll($activity, $actor);
        $this->panitia->fillMaterials($activity, $this->facilitatorId($activity) ?? (string) $actor->id);
        $grader = $this->member($activity, 'anggota', $actor);
        $this->panitia->fillQuestionBank($activity, $grader);
        $this->panitia->fillTaskDefinition($activity, $grader);
    }

    private function fillMyLetters(Request $request, User $actor): void
    {
        $activity = $this->running();
        $application = $activity ? Application::where('activity_id', $activity->id)->where('user_id', $actor->id)
            ->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->first() : null;
        if ($activity === null || $application === null) {
            throw ValidationException::withMessages(['dummy' => 'Anda belum mengikuti kegiatan dummy. Isi menu Kegiatan Saya terlebih dahulu.']);
        }

        $this->signedLetter($activity, 'surat_pemanggilan', $actor, 'Pemanggilan Peserta', (int) $application->id);

        // SPD dibuat dari daftar nominatif yang sudah diverifikasi Keuangan.
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        $listed = $list && DB::table('nominative_items')->where('list_id', $list->id)->where('user_id', $actor->id)->exists();
        if ($listed || ($list && $list->status === 'paid')) {
            return;
        }
        $finance = $this->member($activity, 'keuangan', $actor);
        $this->finance->fillPlanning($activity, $finance);
        app(FinanceController::class)->buildNominative($request, (int) $activity->id)->update([
            'status' => 'verified',
            'created_by' => $finance->id,
            'verified_by' => $finance->id,
            'verified_at' => now(),
            'note' => self::NOTE,
        ]);
    }

    private function fillMyCertificate(User $actor): void
    {
        $activity = $this->completedActivity($actor);
        $this->enroll($activity, $actor);
        $this->graduate($activity, $actor);

        $application = Application::where('activity_id', $activity->id)->where('user_id', $actor->id)->firstOrFail();
        if ($application->status !== ParticipantStatus::PASSED
            || DB::table('tte_documents')->where('application_id', $application->id)->where('doc_type', 'sertifikat')->exists()) {
            return;
        }
        $document = $this->letters->createCertificate($activity, $application, $this->member($activity, 'anggota', $actor)->id);
        $this->sign((int) $document->id);
    }

    /** Pastikan fasilitator mengampu sesi dan kelasnya memiliki peserta. */
    private function fillTeaching(Activity $activity, User $actor): void
    {
        $sessions = $this->finance->fillSessions($activity);
        foreach ($sessions as $session) {
            if ($session->facilitator_id === null) {
                $session->update(['facilitator_id' => $actor->id]);
            }
            DB::table('session_facilitators')->insertOrIgnore(['class_session_id' => $session->id, 'user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $missing = self::CLASSMATES - Application::where('activity_id', $activity->id)->count();
        if ($missing > 0) {
            User::where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('role', 'peserta'))
                ->whereNotIn('id', DB::table('applications')->where('activity_id', $activity->id)->select('user_id'))
                ->whereNotIn('id', DB::table('activity_committees')->where('activity_id', $activity->id)->select('user_id'))
                ->orderBy('name')->limit($missing)->get()
                ->each(fn (User $user) => $this->enroll($activity, $user));
        }
    }

    private function fillTeachingHistory(User $actor): void
    {
        $activity = $this->completedActivity($actor);
        $this->fillTeaching($activity, $actor);
        $this->panitia->fillMaterials($activity, (string) $actor->id);
        $this->graduate($activity, $actor);
        $this->signedLetter($activity, 'surat_tugas', $actor, 'Surat Tugas Fasilitator');
    }

    /** Hanya kolom yang masih kosong yang dilengkapi. */
    private function fillPaymentProfile(User $actor): void
    {
        $gtk = DB::table('gtk_profiles')->leftJoin('schools', 'schools.id', '=', 'gtk_profiles.school_id')
            ->where('gtk_profiles.user_id', $actor->id)
            ->first(['gtk_profiles.nip', 'gtk_profiles.position', 'gtk_profiles.rank_grade', 'schools.name as school']);
        $serial = sprintf('%08d', crc32((string) $actor->id) % 100000000);
        $account = '0000'.$serial;
        $npwp = '0000000'.$serial;

        $profile = FinancialProfile::firstOrNew(['user_id' => $actor->id]);
        $values = [
            'recipient_type' => 'fasilitator',
            'recipient_tax_status' => $this->finance->taxStatus((string) $actor->id),
            'nip' => ($gtk->nip ?? null) ?: '0000000000'.$serial,
            'birth_place' => OfficeIdentity::get('city'),
            'birth_date' => '1985-01-01',
            'gender' => ReferenceOptions::GENDERS[0],
            'position' => ($gtk->position ?? null) ?: 'Widyaiswara',
            'rank_grade' => ($gtk->rank_grade ?? null) ?: 'III/c',
            'work_unit' => ($gtk->school ?? null) ?: OfficeIdentity::name(),
            'office_address' => OfficeIdentity::get('address') ?: OfficeIdentity::get('city'),
            'email' => $actor->email,
            'account_holder' => $actor->name,
            'bank_name' => 'Bank Dummy',
        ];
        if (! $profile->account_number_encrypted) {
            $values += ['account_number_encrypted' => Crypt::encryptString($account), 'account_number_masked' => FinancialProfile::mask($account), 'verification_note' => self::NOTE];
        }
        if (! $profile->npwp_encrypted) {
            $values += ['npwp_encrypted' => Crypt::encryptString($npwp), 'npwp_masked' => FinancialProfile::mask($npwp)];
        }
        foreach ($values as $column => $value) {
            if (blank($profile->getAttribute($column))) {
                $profile->setAttribute($column, $value);
            }
        }
        if ($profile->isDirty()) {
            $profile->fill(['updated_by' => $actor->id])->save();
        }
    }

    private function fillOutgoingLetters(): void
    {
        $activity = Activity::where('code', 'like', 'DUMMY-%')
            ->whereNotIn('status', ['completed', 'archived'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tte_documents')
                ->whereColumn('tte_documents.activity_id', 'activities.id')->where('doc_type', '!=', 'sertifikat'))
            ->latest('id')->first();
        if ($activity === null) {
            throw ValidationException::withMessages(['dummy' => 'Tidak ada kegiatan dummy yang belum bersurat. Isi menu Kegiatan terlebih dahulu.']);
        }

        $this->panitia->fillLetters($activity);
    }

    /** Usulan lengkap dengan KAK, RAB, dan pagu tervalidasi yang menunggu Pimpinan. */
    private function fillProposal(User $actor): void
    {
        if (Activity::where('code', 'like', 'DUMMY-USULAN%')->where('approval_status', 'pending_approval')->exists()) {
            return;
        }

        $activity = $this->createActivity('DUMMY-USULAN', 'Usulan Kegiatan Dummy', $actor);
        $finance = $this->member($activity, 'keuangan', $actor);
        $this->finance->fillPlanning($activity, $finance);
        $activity->update([
            'status' => 'pending_approval',
            'approval_status' => 'pending_approval',
            'budget_validated_at' => now(),
            'budget_validated_by' => $finance->id,
            'submitted_at' => now(),
        ]);
    }

    private function running(): ?Activity
    {
        return Activity::where('code', 'like', 'DUMMY-BERJALAN%')->where('status', 'ongoing')->whereNull('graduation_finalized_at')->latest('id')->first();
    }

    private function runningActivity(User $actor): Activity
    {
        $activity = $this->running() ?? $this->createActivity('DUMMY-BERJALAN', 'Kegiatan Dummy Berjalan', $actor, [
            'starts_at' => today()->subDay(),
            'ends_at' => today()->addDays(3),
            'registration_opens_at' => today()->subDays(20),
            'registration_closes_at' => today()->subDays(5),
        ] + $this->approved('ongoing'));
        $this->finance->fillSessions($activity);

        return $activity;
    }

    private function completedActivity(User $actor): Activity
    {
        $activity = Activity::where('code', 'like', 'DUMMY-SELESAI%')->where('status', 'completed')->latest('id')->first()
            ?? $this->createActivity('DUMMY-SELESAI', 'Kegiatan Dummy Selesai', $actor, [
                'starts_at' => today()->subDays(20),
                'ends_at' => today()->subDays(16),
                'registration_opens_at' => today()->subDays(45),
                'registration_closes_at' => today()->subDays(30),
                'rtl_due_date' => today()->addDays(14),
                'completed_at' => now()->subDays(10),
                'graduation_finalized_at' => now()->subDays(12),
            ] + $this->approved('completed'));
        $this->finance->fillSessions($activity);

        return $activity;
    }

    /** @return array<string, mixed> */
    public function approved(string $status): array
    {
        return ['status' => $status, 'approval_status' => 'approved', 'submitted_at' => now(), 'approved_at' => now()];
    }

    /** @param array<string, mixed> $attributes */
    public function createActivity(string $prefix, string $title, User $actor, array $attributes = []): Activity
    {
        $team = $this->committee();
        $number = Activity::where('code', 'like', $prefix.'-%')->count() + 1;
        while (Activity::where('code', "{$prefix}-{$number}")->exists()) {
            $number++;
        }

        $starts = $attributes['starts_at'] ?? today()->addDays(14);
        $level = ReferenceOptions::educationLevelCodes()[0] ?? 'SD';
        $region = OfficeIdentity::get('province') ?: 'Nasional';
        $admin = User::whereHas('roles', fn ($q) => $q->where('role', 'admin_bgtk'))->value('id');

        $activity = Activity::create($attributes + [
            'code' => "{$prefix}-{$number}",
            'title' => "{$title} {$number}",
            'fiscal_year' => $starts->year,
            'mak_code' => 'DUMMY-001',
            'sinde_reference' => 'DUMMY',
            'registration_mode' => 'public',
            'type' => 'Pelatihan',
            'mode' => 'Luring',
            'description' => self::NOTE,
            'location' => OfficeIdentity::get('city') ?: '-',
            'level' => $level,
            'region' => $region,
            'gtk_type' => ActivityService::GTK_TYPES[0],
            'targets' => [['level' => $level, 'region' => $region, 'gtk_type' => ActivityService::GTK_TYPES[0]]],
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addDays(4),
            'registration_opens_at' => today()->subDay(),
            'registration_closes_at' => today()->addDays(10),
            'quota' => 30,
            'minimum_attendance' => 80,
            'passing_score' => 70,
            'status' => 'draft',
            'approval_status' => 'draft',
            'required_documents' => ['Surat Tugas'],
            'requirements' => [['name' => 'Surat Tugas', 'notes' => '', 'required' => true]],
            'created_by' => $actor->hasRole('admin_bgtk') ? $actor->id : ($admin ?? $team['ketua']),
        ]);
        foreach ($team as $position => $userId) {
            $activity->committees()->create(['user_id' => $userId, 'position' => $position]);
        }

        return $activity->refresh();
    }

    /**
     * Satu akun panitia per posisi; posisi terakhir tiap akun dipertahankan.
     *
     * @return array<string, string>
     */
    private function committee(): array
    {
        if ($this->team !== null) {
            return $this->team;
        }

        $users = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('role', 'panitia'))->orderBy('name')->get();
        $positions = PanitiaPosition::POSITIONS;
        if ($users->count() < count($positions)) {
            throw ValidationException::withMessages(['dummy' => 'Kegiatan dummy membutuhkan '.count($positions).' akun panitia aktif (PJ, Ketua, Anggota, Keuangan).']);
        }

        $team = [];
        foreach ($users as $user) {
            $latest = PanitiaPosition::positions($user)[0] ?? null;
            if ($latest !== null && ! isset($team[$latest])) {
                $team[$latest] = (string) $user->id;
            }
        }
        foreach ($positions as $position) {
            $team[$position] ??= (string) $users->first(fn (User $user) => ! in_array((string) $user->id, $team, true))?->id;
        }

        return $team;
    }

    private function member(Activity $activity, string $position, User $fallback): User
    {
        $id = DB::table('activity_committees')->where('activity_id', $activity->id)->where('position', $position)->value('user_id');

        return User::whereKey($id)->first() ?? $fallback;
    }

    private function facilitatorId(Activity $activity): ?string
    {
        return ClassSession::where('activity_id', $activity->id)->whereNotNull('facilitator_id')->value('facilitator_id');
    }

    /** Daftarkan satu peserta aktif lengkap dengan kelas, berkas, dan presensinya. */
    private function enroll(Activity $activity, User $user): void
    {
        if (Application::where('activity_id', $activity->id)->where('user_id', $user->id)->exists()) {
            return;
        }

        $application = $this->finance->createApplication($activity, $user, ParticipantStatus::ACTIVE_PARTICIPANT);
        $this->finance->enrollParticipants($activity, collect([$application]), $this->member($activity, 'anggota', $user));
    }

    /** Nilai, keputusan, dan status akhir untuk peserta kegiatan dummy yang selesai. */
    private function graduate(Activity $activity, User $actor): void
    {
        $this->panitia->fillScores($activity, $this->member($activity, 'anggota', $actor), allowFailure: false);
        $this->panitia->fillDecisions($activity);

        GraduationResult::where('activity_id', $activity->id)->where('locked', false)->get()
            ->each(function (GraduationResult $result) {
                Application::whereKey($result->application_id)->update(['status' => $result->result, 'updated_at' => now()]);
                $result->update(['locked' => true]);
            });
    }

    private function signedLetter(Activity $activity, string $type, User $recipient, string $subject, ?int $applicationId = null): void
    {
        $exists = DB::table('tte_documents')->where('activity_id', $activity->id)->where('doc_type', $type)
            ->where('user_id', $recipient->id)->where('tte_status', 'signed')->exists();
        if ($exists) {
            return;
        }

        $letter = $this->letters->create($activity, $type, (string) $recipient->id, ['subject' => $subject, 'notes' => self::NOTE], $applicationId);
        $letterId = (int) data_get($letter, 'id');
        DB::table('tte_documents')->where('id', $letterId)->update(['tte_status' => 'pending_tte', 'submitted_at' => now(), 'updated_at' => now()]);
        $this->sign($letterId);
    }

    /** Penanda tangan contoh: PDF diberi tanda "tidak sah" oleh FakeSigner. */
    private function sign(int $documentId): void
    {
        $result = $this->signing->signDocument($documentId, 'dummy', 'fake');
        if (! $result['success']) {
            throw ValidationException::withMessages(['dummy' => 'Dokumen dummy belum dapat ditandatangani: '.$result['error']]);
        }
        $leader = User::whereHas('roles', fn ($q) => $q->where('role', 'pimpinan'))->value('id');
        DB::table('tte_documents')->where('id', $documentId)->update(['signed_by' => $leader]);
    }
}
