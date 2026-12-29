<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClassMember;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\GraduationResult;
use App\Models\LearningMaterial;
use App\Models\SurveyCompletion;
use App\Models\TaskDefinition;
use App\Models\TteDocument;
use App\Models\User;
use App\Services\ApplicationProfileService;
use App\Services\ApplicationReviewService;
use App\Services\ApplicationTemplateService;
use App\Services\AttendancePercentageService;
use App\Services\FinalScoreService;
use App\Services\KtpOcrService;
use App\Services\ParticipantStatusService;
use App\Services\RtlService;
use App\Support\ParticipantStatus;
use App\Support\ReferenceOptions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function create(Request $request, Activity $activity, ApplicationProfileService $profiles): Response
    {
        abort_unless($activity->status === 'open' && now()->between($activity->registration_opens_at->startOfDay(), $activity->registration_closes_at->endOfDay()), 403);

        if (($error = $this->eligibilityError($activity, $request->user())) !== null) {
            abort(422, $error);
        }

        if (($activity->registration_mode ?? 'public') === 'invitation') {
            $user = $request->user();
            $alreadyEnrolled = Application::where('activity_id', $activity->id)->where('user_id', $user->id)->exists();
            if (! $alreadyEnrolled) {
                $personal = DB::table('activity_invitations')
                    ->where('activity_id', $activity->id)
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id);
                        if ($user->email) {
                            $q->orWhereRaw('LOWER(email) = ?', [strtolower((string) $user->email)]);
                        }
                    })
                    ->whereIn('status', ['invited', 'used'])
                    ->first();

                if ($personal !== null) {
                    if ($personal->status === 'invited') {
                        DB::table('activity_invitations')->where('id', $personal->id)->update([
                            'user_id' => $user->id,
                            'status' => 'used',
                            'used_count' => max(1, (int) $personal->used_count + 1),
                            'used_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                } else {
                    $quotaRow = DB::table('activity_invitations')
                        ->where('activity_id', $activity->id)
                        ->where('identifier', 'KUOTA-DINAS')
                        ->where('status', 'invited')
                        ->whereColumn('used_count', '<', 'quota')
                        ->lockForUpdate()
                        ->first();

                    if ($quotaRow !== null) {
                        $used = (int) $quotaRow->used_count + 1;
                        DB::table('activity_invitations')->where('id', $quotaRow->id)->update([
                            'used_count' => $used,
                            'status' => $used >= (int) $quotaRow->quota ? 'used' : 'invited',
                            'used_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        return Inertia::render('Applications/InvitationGate', [
                            'activity' => $activity->only(['id', 'title']),
                        ]);
                    }
                }
            }
        }

        $app = Application::firstOrCreate(
            ['activity_id' => $activity->id, 'user_id' => auth()->id()],
            ['status' => 'draft'],
        );
        $app->refresh();
        $app->load('profile', 'documents');

        $requirementList = collect($activity->requirements ?? [])
            ->filter(fn ($item) => is_array($item) && ! empty($item['name']))
            ->map(fn ($item) => [
                'name' => (string) $item['name'],
                'required' => (bool) ($item['required'] ?? true),
                'notes' => (string) ($item['notes'] ?? ''),
            ])
            ->values();

        if ($requirementList->isEmpty()) {
            $requirementList = collect($activity->required_documents ?? [])
                ->map(fn ($name) => ['name' => (string) $name, 'required' => true, 'notes' => ''])
                ->values();
        }

        return Inertia::render('Applications/Wizard', [
            'activity' => $activity,
            'application' => $app,
            'documents' => $app->documents->map(fn ($doc) => [
                'id' => $doc->id,
                'type' => $doc->type,
                'status' => $doc->status,
                'review_note' => $doc->review_note,
                'size' => $doc->size,
                'download_url' => '/pendaftaran/'.$app->id.'/dokumen/'.$doc->id,
            ])->values(),
            'requirements' => $requirementList,
            'profileMasked' => [
                'nik' => $app->profile?->nik_encrypted ? $profiles->mask((string) $app->profile->nik_encrypted) : null,
                'account' => $app->profile?->account_masked,
                'tax_id' => $app->profile?->tax_id_masked,
            ],
            'ktp' => [
                'uploaded' => $app->ktp_image_path_encrypted !== null,
                'download_url' => '/pendaftaran/'.$app->id.'/ktp',
                'prefill' => $request->session()->get('ktp_ocr'),
            ],
            'masterPrefill' => $this->masterPrefill($request->user()),
            'options' => $this->formOptions($app),
        ]);
    }

    /**
     * Opsi dropdown profil pendaftaran (jenjang, wilayah, status ASN, golongan).
     * Nilai lama yang sudah tersimpan tetap dimasukkan agar dapat dipilih ulang.
     *
     * @return array{levels: array<int, array{value: string, label: string}>, regions: array<int, string>, asn_statuses: array<int, string>, grades: array<int, string>}
     */
    private function formOptions(Application $application): array
    {
        $profile = $application->profile;

        $levels = ReferenceOptions::educationLevels();
        $levelValues = array_column($levels, 'value');
        $regions = ReferenceOptions::regions();
        $asnStatuses = ReferenceOptions::ASN_STATUSES;
        $grades = ReferenceOptions::GRADES;

        if ($profile !== null) {
            if ($profile->level && ! in_array($profile->level, $levelValues, true)) {
                $levels[] = ['value' => (string) $profile->level, 'label' => (string) $profile->level];
            }

            if ($profile->region && ! in_array($profile->region, $regions, true)) {
                $regions[] = (string) $profile->region;
            }

            if ($profile->asn_status && ! in_array($profile->asn_status, $asnStatuses, true)) {
                $asnStatuses[] = (string) $profile->asn_status;
            }

            if ($profile->grade && ! in_array($profile->grade, $grades, true)) {
                $grades[] = (string) $profile->grade;
            }
        }

        return [
            'levels' => $levels,
            'regions' => $regions,
            'asn_statuses' => $asnStatuses,
            'grades' => $grades,
        ];
    }

    /**
     * Data awal formulir pendaftaran dari profil master GTK user (prefill).
     *
     * @return array<string, string>
     */
    private function masterPrefill(User $user): array
    {
        $gtk = DB::table('gtk_profiles')->where('user_id', $user->id)
            ->first(['name', 'employment_status', 'rank_grade', 'school_id', 'nik_encrypted']);

        if ($gtk === null) {
            return [];
        }

        $school = $gtk->school_id
            ? DB::table('schools')->where('id', $gtk->school_id)
                ->first(['name', 'education_level_id', 'region_id'])
            : null;

        $finance = DB::table('financial_profiles')->where('user_id', $user->id)
            ->first(['account_number_encrypted', 'npwp_encrypted']);

        return array_filter([
            'name' => $gtk->name ?: $user->name,
            'nik' => $this->decryptOrNull($gtk->nik_encrypted),
            'asn_status' => $gtk->employment_status,
            'grade' => $gtk->rank_grade,
            'school' => $school?->name,
            'level' => $school?->education_level_id
                ? DB::table('education_levels')->where('id', $school->education_level_id)->value('code')
                : null,
            'region' => $school?->region_id
                ? DB::table('regions')->where('id', $school->region_id)->value('name')
                : null,
            'account' => $this->decryptOrNull($finance?->account_number_encrypted),
            'tax_id' => $this->decryptOrNull($finance?->npwp_encrypted),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * Cek kesesuaian profil master (jenjang/wilayah sekolah) dengan sasaran kegiatan.
     * sasaran: array of {level, region, gtk_type}; dimensi gtk_type dilewati karena
     * profil master tidak menyimpannya.
     */
    private function eligibilityError(Activity $activity, User $user): ?string
    {
        $targets = collect($activity->targets ?? [])->filter(fn ($target) => is_array($target));

        if ($targets->isEmpty()) {
            return null;
        }

        $school = $this->schoolOf($user);

        if ($school === null) {
            return null;
        }

        if (self::targetsMatch($targets, (string) $school['level'], (string) $school['region'])) {
            return null;
        }

        return 'Profil GTK Anda (Jenjang '.($school['level'] ?: '-').', Wilayah '.($school['region'] ?: '-').') belum sesuai sasaran kegiatan ini. Sasaran: '.self::targetSummary($targets).'.';
    }

    /**
     * Cek yang sama terhadap data pada formulir pendaftaran saat diajukan.
     */
    private function submittedEligibilityError(Application $application): ?string
    {
        $targets = collect($application->activity->targets ?? [])->filter(fn ($target) => is_array($target));
        $profile = $application->profile;

        if ($targets->isEmpty() || $profile === null) {
            return null;
        }

        $level = mb_strtolower(trim((string) $profile->level));
        $region = mb_strtolower(trim((string) $profile->region));

        if (($level === '' && $region === '') || self::targetsMatch($targets, $level, $region)) {
            return null;
        }

        return 'Data jenjang/wilayah pada formulir belum sesuai sasaran kegiatan. Sasaran: '.self::targetSummary($targets).'.';
    }

    /**
     * @return array{level: ?string, region: ?string}|null
     */
    private function schoolOf(User $user): ?array
    {
        $schoolId = DB::table('gtk_profiles')->where('user_id', $user->id)->value('school_id');

        if ($schoolId === null) {
            return null;
        }

        $school = DB::table('schools')->where('id', $schoolId)
            ->first(['education_level_id', 'region_id']);

        if ($school === null) {
            return null;
        }

        return [
            'level' => $school->education_level_id
                ? (string) DB::table('education_levels')->where('id', $school->education_level_id)->value('code')
                : null,
            'region' => $school->region_id
                ? (string) DB::table('regions')->where('id', $school->region_id)->value('name')
                : null,
        ];
    }

    /**
     * @param  iterable<mixed>  $targets
     */
    private static function targetsMatch(iterable $targets, string $level, string $region): bool
    {
        $level = mb_strtolower(trim($level));
        $region = mb_strtolower(trim($region));

        foreach ($targets as $target) {
            $targetLevel = mb_strtolower(trim((string) ($target['level'] ?? '')));
            $targetRegion = mb_strtolower(trim((string) ($target['region'] ?? '')));

            $levelOk = $targetLevel === '' || $level === '' || $targetLevel === $level;
            $regionOk = $targetRegion === '' || $region === '' || $targetRegion === $region;

            if ($levelOk && $regionOk) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<mixed>  $targets
     */
    private static function targetSummary(iterable $targets): string
    {
        $pairs = [];

        foreach ($targets as $target) {
            $level = trim((string) ($target['level'] ?? '')) ?: '-';
            $region = trim((string) ($target['region'] ?? '')) ?: '-';
            $pairs[] = $level.' — '.$region;
        }

        return implode('; ', array_unique($pairs));
    }

    private function decryptOrNull(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function save(Request $r, Application $application, ApplicationProfileService $profiles): RedirectResponse
    {
        $this->authorize('update', $application);

        $profile = $application->profile;
        $levels = array_values(array_unique(array_merge(
            ReferenceOptions::educationLevelCodes(),
            array_filter([(string) ($profile?->level ?? '')]),
        )));
        $regions = array_values(array_unique(array_merge(
            ReferenceOptions::regions(),
            array_filter([(string) ($profile?->region ?? '')]),
        )));
        $asnStatuses = array_values(array_unique(array_merge(
            ReferenceOptions::ASN_STATUSES,
            array_filter([(string) ($profile?->asn_status ?? '')]),
        )));
        $grades = array_values(array_unique(array_merge(
            ReferenceOptions::GRADES,
            array_filter([(string) ($profile?->grade ?? '')]),
        )));

        $v = $r->validate([
            'name' => 'nullable|string|max:255',
            'nik' => 'nullable|digits:16',
            'asn_status' => ['nullable', Rule::in($asnStatuses)],
            'grade' => ['nullable', Rule::in($grades)],
            'school' => 'nullable|string|max:255',
            'level' => ['nullable', Rule::in($levels)],
            'region' => ['nullable', Rule::in($regions)],
            'account' => 'nullable|string|max:100',
            'tax_id' => 'nullable|string|max:50',
            'class_choice' => 'nullable|string|max:100',
            'departure_point' => 'nullable|string|max:255',
            'emergency_contact' => 'nullable|string|max:255',
        ]);
        $profiles->save($application, $v);

        return back()->with('status', 'Draf pendaftaran disimpan.');
    }

    public function uploadKtp(Request $r, Application $application, KtpOcrService $ktp): RedirectResponse
    {
        $this->authorize('update', $application);
        $r->validate([
            'ktp' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        try {
            $result = $ktp->storeAndExtract($application, $r->file('ktp'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['ktp' => $e->getMessage()]);
        }

        return back()
            ->with('ktp_ocr', [
                'name' => $result['ocr']['name'],
                'nik' => $result['ocr']['nik'],
                'error' => $result['ocr']['error'],
            ])
            ->with('status', $result['ocr']['error'] === null
                ? 'Foto KTP tersimpan. Periksa hasil pindai lalu simpan draf.'
                : 'Foto KTP tersimpan, tetapi data tidak terbaca otomatis. Lengkapi secara manual.');
    }

    public function downloadKtp(Application $application): StreamedResponse
    {
        $this->authorize('download', $application);
        $path = $application->ktp_image_path_encrypted;
        abort_if(! is_string($path) || $path === '' || ! Storage::disk('private')->exists($path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'application_ktp.downloaded',
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['application_id' => $application->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return Storage::disk('private')->download($path, 'ktp-'.$application->id.'.'.$extension);
    }

    public function uploadDocument(Request $request, Application $application, ApplicationReviewService $reviews): RedirectResponse
    {
        $request->validate([
            'type' => 'required|string|max:255',
            'file' => 'required|file|max:5120',
        ]);

        $reviews->uploadDocument($application, (string) $request->input('type'), $request->file('file'), auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen persyaratan terunggah.']);

        return back();
    }

    public function deleteDocument(Request $request, Application $application, int $document, ApplicationReviewService $reviews): RedirectResponse
    {
        $reviews->deleteDocument($application, $document, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen persyaratan dihapus.']);

        return back();
    }

    public function submit(Request $r, Application $application, ParticipantStatusService $statuses): RedirectResponse
    {
        $this->authorize('update', $application);
        abort_unless(now()->between($application->activity->registration_opens_at->startOfDay(), $application->activity->registration_closes_at->endOfDay()), 422);

        if (($error = $this->submittedEligibilityError($application)) !== null) {
            return back()->withErrors(['profile' => $error])->withInput();
        }

        DB::transaction(function () use ($application, $statuses) {
            $app = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($app->status, ParticipantStatus::EDITABLE_STATUSES, true), 422, 'Pendaftaran tidak dapat diajukan pada status ini.');

            if ($app->registration_code === null) {
                $code = 'REG-'.$app->activity_id.'-'.str_pad((string) $app->id, 5, '0', STR_PAD_LEFT);
                DB::table('applications')->where('id', $app->id)->update([
                    'registration_code' => $code,
                    'submitted_at' => now(),
                    'locked_at' => now(),
                    'revision_note' => null,
                    'updated_at' => now(),
                ]);
                $app->setAttribute('registration_code', $code);
            } else {
                DB::table('applications')->where('id', $app->id)->update([
                    'submitted_at' => now(),
                    'locked_at' => now(),
                    'revision_note' => null,
                    'updated_at' => now(),
                ]);
            }

            $statuses->applyLocked($app, ParticipantStatus::SUBMITTED, auth()->user(), 'Pendaftaran diajukan oleh peserta');
        });

        return redirect('/kegiatan-saya');
    }

    /**
     * Penukaran kode undangan kegiatan registration_mode=invitation menjadi
     * undangan personal yang terikat ke user ini.
     */
    public function useInvitationCode(Request $request, Activity $activity): RedirectResponse
    {
        $v = $request->validate([
            'code' => 'required|string|max:100',
        ]);

        $code = mb_strtolower(trim((string) $v['code']));

        $row = DB::table('activity_invitations')
            ->where('activity_id', $activity->id)
            ->whereRaw('LOWER(identifier) = ?', [$code])
            ->where('status', 'invited')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->first();

        if ($row === null) {
            return back()
                ->withErrors(['code' => 'Kode undangan tidak valid atau sudah digunakan.'])
                ->withInput();
        }

        DB::table('activity_invitations')->where('id', $row->id)->update([
            'user_id' => $request->user()->id,
            'status' => 'used',
            'used_count' => max(1, (int) $row->used_count + 1),
            'used_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect("/kegiatan/{$activity->id}/daftar");
    }

    /**
     * Template berkas terdaftar (Biodata, Pakta Integritas, SPPD) terisi data peserta.
     */
    public function template(Application $application, string $type, ApplicationTemplateService $templates): SymfonyResponse
    {
        $this->authorize('view', $application);
        abort_unless(in_array($type, ApplicationTemplateService::TYPES, true), 404);

        $pdf = Pdf::loadHTML($templates->render($application, $type))->setPaper('a4')->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="template-'.$type.'.pdf"',
        ]);
    }

    /**
     * Kartu peserta (bukti penetapan) dengan QR verifikasi publik.
     */
    public function card(Application $application): Response
    {
        $this->authorize('view', $application);

        abort_unless(in_array($application->status, [
            ParticipantStatus::SELECTED,
            ParticipantStatus::CONFIRMED,
            ParticipantStatus::ACTIVE_PARTICIPANT,
            ParticipantStatus::PASSED,
        ], true), 422, 'Kartu peserta tersedia setelah peserta ditetapkan.');

        $app = $application->loadMissing(['activity', 'profile', 'user']);
        $member = ActivityClassMember::where('application_id', $app->id)->with('class:id,name')->first();
        $gtk = DB::table('gtk_profiles')->where('user_id', $app->user_id)->first(['nuptk', 'nip', 'position']);

        return Inertia::render('Applications/Card', [
            'application' => [
                'id' => $app->id,
                'registration_code' => $app->registration_code,
                'status' => $app->status,
                'status_label' => ParticipantStatus::label($app->status),
                'participant_name' => $app->user?->name,
                'nuptk' => $gtk?->nuptk,
                'nip' => $gtk?->nip,
                'position' => $gtk?->position,
                'class_name' => $member?->class?->name,
                'verify_url' => $app->registration_code ? url('/kartu-verifikasi/'.$app->registration_code) : null,
            ],
            'activity' => $app->activity->only(['id', 'title', 'type', 'mode', 'location', 'starts_at', 'ends_at', 'group_link']),
        ]);
    }

    /**
     * Halaman verifikasi publik dari QR kartu peserta.
     */
    public function verifyCard(string $code): Response
    {
        $app = Application::where('registration_code', $code)->with(['activity', 'user'])->firstOrFail();

        return Inertia::render('Applications/CardVerify', [
            'application' => [
                'participant_name' => $app->user?->name,
                'status' => $app->status,
                'status_label' => ParticipantStatus::label($app->status),
                'submitted_at' => $app->submitted_at?->toDateString(),
            ],
            'activity' => $app->activity->only(['id', 'title', 'location', 'starts_at', 'ends_at']),
        ]);
    }

    public function mine(AttendancePercentageService $attendance, FinalScoreService $scores): Response
    {
        $userId = (string) auth()->id();

        $applications = $this->participantApplications(
            Application::where('user_id', $userId)
                ->with(['activity', 'documents'])
                ->latest()
                ->get(),
            $attendance,
            $scores,
        );

        return Inertia::render('Applications/Mine', ['applications' => $applications]);
    }

    public function show(Application $application, AttendancePercentageService $attendance, FinalScoreService $scores): Response
    {
        abort_unless((string) $application->user_id === (string) auth()->id(), 403);

        $payload = $this->participantApplications(
            Application::whereKey($application->id)->with(['activity', 'documents'])->get(),
            $attendance,
            $scores,
        )->firstOrFail();

        return Inertia::render('Applications/Detail', ['application' => $payload]);
    }

    /**
     * @param  Collection<int, Application>  $applications
     * @return Collection<int, Application>
     */
    private function participantApplications(Collection $applications, AttendancePercentageService $attendance, FinalScoreService $scores): Collection
    {
        $userId = (string) auth()->id();
        $sessionsByApp = DB::table('class_session_participants')
            ->where('user_id', $userId)
            ->pluck('class_session_id', 'application_id');

        $classMembersByApp = ActivityClassMember::where('user_id', $userId)
            ->with('class:id,name')
            ->get()
            ->keyBy('application_id');

        $confirmationsByApp = DB::table('attendance_confirmations')
            ->whereIn('application_id', $applications->pluck('id'))
            ->get()
            ->keyBy('application_id');

        $historyByApp = DB::table('participant_status_histories')
            ->whereIn('application_id', $applications->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('application_id');

        $appIds = $applications->pluck('id');
        $gradResults = GraduationResult::whereIn('application_id', $appIds)->get()->keyBy('application_id');
        $tteDocs = TteDocument::whereIn('application_id', $appIds)->where('doc_type', 'sertifikat')->orderBy('id')->get()->keyBy('application_id');

        $scanSessionIds = DB::table('class_session_participants')->where('user_id', $userId)->pluck('class_session_id');
        $scanClassIds = ActivityClassMember::where('user_id', $userId)->pluck('activity_class_id');
        $scanSessionsByActivity = ClassSession::query()
            ->whereIn('activity_id', $applications->pluck('activity_id'))
            ->where(function ($q) use ($scanSessionIds, $scanClassIds) {
                $q->whereIn('id', $scanSessionIds);
                if ($scanClassIds->isNotEmpty()) {
                    $q->orWhereIn('activity_class_id', $scanClassIds);
                }
            })
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get(['id', 'activity_id', 'activity_class_id', 'title', 'starts_at', 'ends_at'])
            ->groupBy('activity_id');

        $rtl = app(RtlService::class);
        $rtl->ensureForUser(auth()->user());
        $rtlReports = EvaluationTask::where('task_type', 'rtl')
            ->where('user_id', $userId)
            ->with('activity:id,title,rtl_due_date')
            ->get()
            ->keyBy('activity_id');

        $applications = $applications->map(function (Application $app) use ($sessionsByApp, $classMembersByApp, $userId, $attendance, $scores, $gradResults, $tteDocs, $rtlReports, $rtl, $confirmationsByApp, $historyByApp, $scanSessionsByActivity) {
            $app->setAttribute('session_id', $sessionsByApp[$app->id] ?? null);
            $app->setAttribute('scan_sessions', $scanSessionsByActivity->get($app->activity_id, collect())->values());
            $app->setAttribute('status_label', ParticipantStatus::label((string) $app->status));
            $app->setAttribute('confirmation', ($confirmation = $confirmationsByApp->get($app->id)) ? [
                'decision' => $confirmation->decision,
                'withdrawal_reason' => $confirmation->withdrawal_reason,
            ] : null);
            $app->setAttribute('histories', collect($historyByApp->get($app->id, []))->map(fn ($row) => [
                'from_status' => $row->from_status,
                'from_label' => ParticipantStatus::label($row->from_status),
                'to_status' => $row->to_status,
                'to_label' => ParticipantStatus::label($row->to_status),
                'note' => $row->note,
                'created_at' => $row->created_at,
            ])->values()->all());
            $app->setAttribute('documents', $app->documents->map(fn ($doc) => [
                'id' => $doc->id,
                'type' => $doc->type,
                'status' => $doc->status,
                'review_note' => $doc->review_note,
                'download_url' => '/pendaftaran/'.$app->id.'/dokumen/'.$doc->id,
            ])->values()->all());
            $app->setAttribute('can', [
                'confirm' => $app->status === ParticipantStatus::SELECTED,
                'withdraw' => in_array($app->status, [
                    ParticipantStatus::SELECTED,
                    ParticipantStatus::CONFIRMED,
                    ParticipantStatus::WAITLISTED,
                ], true),
                'edit' => in_array($app->status, ParticipantStatus::EDITABLE_STATUSES, true),
            ]);

            $member = $classMembersByApp->get($app->id);
            $classId = $member?->activity_class_id;
            $canSeeSchedule = in_array($app->status, ['confirmed', 'active_participant', 'passed', 'failed'], true);
            $canSeeMaterialsAndLearning = $app->status === 'active_participant';

            $app->setAttribute('class_info', $canSeeSchedule && $member?->class ? [
                'id' => $member->class->id,
                'name' => $member->class->name,
            ] : null);

            $sessions = collect();
            if ($canSeeSchedule) {
                $sessions = ClassSession::query()
                    ->where('activity_id', $app->activity_id)
                    ->when($classId, fn ($q) => $q->where('activity_class_id', $classId))
                    ->when(! $classId && isset($sessionsByApp[$app->id]), fn ($q) => $q->where('id', $sessionsByApp[$app->id]))
                    ->with('facilitator:id,name')
                    ->orderBy('starts_at')
                    ->get(['id', 'activity_class_id', 'facilitator_id', 'title', 'starts_at', 'ends_at', 'total_jp', 'meeting_url']);
            }
            $app->setAttribute('sessions', $sessions);

            $materials = collect();
            if ($canSeeMaterialsAndLearning && ($classId || $sessions->isNotEmpty())) {
                $sessionIds = $sessions->pluck('id')->all();
                $materials = LearningMaterial::query()
                    ->where(function ($q) use ($classId, $sessionIds) {
                        if ($classId) {
                            $q->where('activity_class_id', $classId);
                        }
                        if ($sessionIds !== []) {
                            $q->orWhereIn('class_session_id', $sessionIds);
                        }
                    })
                    ->latest()
                    ->get(['id', 'title', 'description', 'material_type', 'mime', 'size', 'created_at']);
            }
            $app->setAttribute('materials', $materials);

            $assessments = collect();
            $tasks = collect();
            if ($canSeeMaterialsAndLearning) {
                $assessments = Assessment::where('activity_id', $app->activity_id)
                    ->where('status', '!=', 'draft')
                    ->with('setting')
                    ->get(['id', 'activity_id', 'type', 'title', 'opens_at', 'closes_at', 'duration_minutes', 'status'])
                    ->map(function (Assessment $a) use ($userId) {
                        $attempt = EvaluationTask::where('assessment_id', $a->id)
                            ->where('user_id', $userId)
                            ->latest('attempt_number')
                            ->first();
                        $surveyDone = $a->type === 'survey'
                            ? SurveyCompletion::where('assessment_id', $a->id)->where('user_id', $userId)->exists()
                            : false;

                        return [
                            'id' => $a->id,
                            'type' => $a->type,
                            'title' => $a->title,
                            'opens_at' => $a->opens_at,
                            'closes_at' => $a->closes_at,
                            'duration_minutes' => $a->duration_minutes,
                            'attempt_status' => $attempt?->status,
                            'score' => $attempt?->score,
                            'survey_completed' => $surveyDone,
                        ];
                    });

                $tasks = TaskDefinition::where('activity_id', $app->activity_id)
                    ->where(function ($q) use ($classId) {
                        $q->whereNull('activity_class_id');
                        if ($classId) {
                            $q->orWhere('activity_class_id', $classId);
                        }
                    })
                    ->orderBy('due_at')
                    ->get()
                    ->map(function (TaskDefinition $t) use ($userId) {
                        $sub = EvaluationTask::where('task_definition_id', $t->id)
                            ->where('user_id', $userId)
                            ->first();
                        $file = $sub
                            ? DB::table('task_submissions')->where('evaluation_id', $sub->id)->first(['size', 'mime', 'updated_at'])
                            : null;

                        return [
                            'id' => $t->id,
                            'title' => $t->title,
                            'instructions' => $t->instructions,
                            'due_at' => $t->due_at,
                            'allowed_mimes' => $t->allowed_mimes,
                            'max_size_kb' => $t->max_size_kb,
                            'status' => $sub->status ?? (now()->greaterThan($t->due_at) ? 'late' : 'pending'),
                            'submitted_at' => $sub?->submitted_at,
                            'score' => $sub?->score,
                            'feedback' => $sub?->feedback,
                            'file' => $file,
                            'is_past_due' => now()->greaterThan($t->due_at),
                            'download_url' => $file ? '/tugas/'.$t->id.'/unduh' : null,
                        ];
                    });
            }

            $sessionTasks = collect();
            $sessionId = $sessionsByApp[$app->id] ?? null;
            if ($sessionId) {
                $sessionTasks = DB::table('class_tasks')
                    ->leftJoin('evaluations_and_tasks', function ($join) use ($userId) {
                        $join->on('evaluations_and_tasks.task_id', '=', 'class_tasks.id')
                            ->where('evaluations_and_tasks.user_id', '=', $userId);
                    })
                    ->where('class_tasks.class_session_id', $sessionId)
                    ->orderBy('class_tasks.due_at')
                    ->get([
                        'class_tasks.id as task_id',
                        'class_tasks.title',
                        'class_tasks.instructions',
                        'class_tasks.due_at',
                        'evaluations_and_tasks.id as id',
                        'evaluations_and_tasks.status',
                        'evaluations_and_tasks.submitted_at',
                        'evaluations_and_tasks.score',
                        'evaluations_and_tasks.feedback',
                    ])
                    ->map(fn ($t) => [
                        'session_id' => $sessionId,
                        'session_title' => $sessions->firstWhere('id', $sessionId)?->title,
                        'task_id' => $t->task_id,
                        'id' => $t->id,
                        'title' => $t->title,
                        'instructions' => $t->instructions,
                        'due_at' => $t->due_at,
                        'status' => $t->id ? $t->status : 'pending',
                        'submitted_at' => $t->submitted_at,
                        'score' => $t->score,
                        'feedback' => $t->feedback,
                        'is_past_due' => $t->due_at ? now()->greaterThan(\Carbon\Carbon::parse($t->due_at)) : false,
                        'download_url' => $t->id && $t->submitted_at ? '/sesi/'.$sessionId.'/tugas/'.$t->id.'/unduh' : null,
                    ]);
            }

            $app->setAttribute('assessments', $assessments);
            $app->setAttribute('task_definitions', $tasks);
            $app->setAttribute('session_tasks', $sessionTasks);

            $attendanceRecords = collect();
            $certificates = collect();
            if (in_array($app->status, ['selected', 'confirmed', 'active_participant', 'passed', 'failed'], true)) {
                $attendanceRecords = DB::table('attendance_records as ar')
                    ->join('class_sessions as cs', 'cs.id', '=', 'ar.class_session_id')
                    ->where('ar.user_id', $userId)
                    ->where('cs.activity_id', $app->activity_id)
                    ->orderByDesc('ar.checked_in_at')
                    ->get([
                        'ar.id', 'ar.class_session_id', 'ar.checked_in_at', 'ar.method',
                        'ar.validation_status', 'ar.status', 'cs.title as session_title',
                        'cs.starts_at', 'cs.total_jp',
                    ]);

                $certificates = DB::table('tte_documents')
                    ->where('user_id', $userId)
                    ->where('activity_id', $app->activity_id)
                    ->where('doc_type', 'sertifikat')
                    ->whereIn('tte_status', ['signed', 'revoked', 'pending_tte'])
                    ->orderByDesc('id')
                    ->get(['id', 'activity_id', 'document_number', 'tte_status', 'signed_at', 'revoked_at', 'verification_code'])
                    ->map(fn ($doc) => [
                        'id' => $doc->id,
                        'activity_id' => $doc->activity_id,
                        'document_number' => $doc->document_number,
                        'tte_status' => $doc->tte_status,
                        'signed_at' => $doc->signed_at,
                        'revoked_at' => $doc->revoked_at,
                        'verification_url' => url('/sertifikat/verifikasi/'.$doc->verification_code),
                        'download_url' => '/sertifikat/'.$doc->id.'/unduh',
                        'preview_url' => '/sertifikat/'.$doc->id.'/pratinjau',
                        'can_download' => $doc->tte_status === 'signed' && app(CertificateController::class)->hasCompletedFinalEvaluation((int) $doc->activity_id, $userId),
                    ]);
            }
            $app->setAttribute('attendance_records', $attendanceRecords);
            $app->setAttribute('certificates', $certificates);

            $claims = collect();
            $claimWindow = null;
            if ($app->status === 'active_participant') {
                $claims = DB::table('financial_claims')
                    ->where('activity_id', $app->activity_id)
                    ->where('user_id', $userId)
                    ->latest('id')
                    ->get()
                    ->map(function ($claim) {
                        $claim->histories = DB::table('financial_claim_histories')
                            ->leftJoin('users', 'users.id', '=', 'financial_claim_histories.actor_id')
                            ->where('financial_claim_histories.claim_id', $claim->id)
                            ->orderBy('financial_claim_histories.id')
                            ->get(['financial_claim_histories.*', 'users.name as actor_name']);
                        $claim->receipt_rows = DB::table('financial_claim_receipts')->where('claim_id', $claim->id)->orderBy('id')->get();

                        return $claim;
                    });
                $activityModel = $app->activity;
                $now = now();
                $claimWindow = [
                    'opens_at' => $activityModel->claim_opens_at?->toDateTimeString(),
                    'closes_at' => $activityModel->claim_closes_at?->toDateTimeString(),
                    'is_open' => ! (($activityModel->claim_opens_at && $now->lt($activityModel->claim_opens_at))
                        || ($activityModel->claim_closes_at && $now->gt($activityModel->claim_closes_at))),
                ];
            }
            $app->setAttribute('claims', $claims);
            $app->setAttribute('claim_window', $claimWindow);

            $report = $rtlReports->get($app->activity_id);
            $reportState = $report ? $rtl->stateFor($report, $report->activity) : null;
            $app->setAttribute('rtl_report', $report ? [
                'id' => $report->id,
                'title' => $report->title,
                'plan_text' => $report->plan_text,
                'implementation_text' => $report->implementation_text,
                'result_text' => $report->result_text,
                'status' => $report->status,
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'is_late' => (bool) $report->is_late,
                'score' => $report->score,
                'score_label' => $rtl->formatScore($report->score),
                'feedback' => $report->feedback,
                'revision_count' => (int) $report->revision_count,
                'state' => $reportState,
                'state_label' => $rtl->stateLabel((string) $reportState),
                'due_date' => $report->activity?->rtl_due_date?->toDateString(),
                'remaining_days' => $rtl->remainingDays($report->activity),
            ] : null);

            $isParticipantTrack = in_array($app->status, ['active_participant', 'passed', 'failed'], true);
            $isFinalized = $app->activity?->graduation_finalized_at !== null;
            $grad = $gradResults->get($app->id);
            $tte = $tteDocs->get($app->id);

            if ($isFinalized && $grad) {
                $snapshot = $grad->calculation_snapshot ?? [];
                $app->setAttribute('attendance_pct', (float) ($snapshot['attendance_pct'] ?? $grad->attendance_pct));
                $app->setAttribute('score_summary', [
                    'pretest' => $snapshot['pre_test_score'] ?? $grad->pre_test_score,
                    'posttest' => $snapshot['post_test_score'] ?? $grad->post_test_score,
                    'task_average' => $snapshot['task_average'] ?? $grad->task_average,
                    'final_score' => $snapshot['final_score'] ?? $grad->final_score,
                ]);

                $certLabel = match ($tte?->tte_status) {
                    'pending_tte' => 'Menunggu penerbitan',
                    'signed' => 'Sudah diterbitkan',
                    'revoked' => 'Dicabut',
                    default => $grad->result === 'passed' ? 'Belum diajukan' : null,
                };

                $reasons = $snapshot['recommendation_reasons'] ?? ($grad->recommendation_reasons ?? []);
                $failureReason = $grad->override_reason ?: ($grad->reason ?: implode(' ', is_array($reasons) ? $reasons : []));

                $app->setAttribute('graduation_summary', [
                    'finalized' => true,
                    'result' => $grad->result,
                    'result_label' => $grad->result === 'passed' ? 'Lulus' : 'Tidak Lulus',
                    'reason' => $grad->result === 'failed' ? ($failureReason ?: 'Tidak memenuhi kriteria kelulusan.') : ($grad->override_reason ?: null),
                    'reasons' => is_array($reasons) ? $reasons : [],
                    'certificate_status' => $certLabel,
                    'tte_status' => $tte?->tte_status,
                    'document_number' => $tte?->document_number,
                ]);
                $app->setAttribute('certificate', $tte ? [
                    'id' => $tte->id,
                    'document_number' => $tte->document_number,
                    'verification_code' => $tte->verification_code,
                    'verification_url' => $tte->verification_url ?: url('/sertifikat/verifikasi/'.$tte->verification_code),
                    'tte_status' => $tte->tte_status,
                    'status_label' => $certLabel,
                    'can_download' => $tte->tte_status === 'signed' && $this->hasCompletedFinalEvaluation($app->activity_id, $userId),
                    'download_url' => '/sertifikat/'.$tte->id.'/unduh',
                ] : null);
            } elseif ($isParticipantTrack) {
                $breakdown = $scores->breakdown($userId, $app->activity_id);
                $app->setAttribute('attendance_pct', $attendance->forParticipantInActivity($app->activity_id, $userId));
                $app->setAttribute('score_summary', [
                    'pretest' => $breakdown['pretest'],
                    'posttest' => $breakdown['posttest'],
                    'task_average' => $breakdown['task_average'],
                    'final_score' => $breakdown['final_score'],
                ]);
                $app->setAttribute('graduation_summary', null);
                $app->setAttribute('certificate', null);
            } else {
                $app->setAttribute('attendance_pct', null);
                $app->setAttribute('score_summary', null);
                $app->setAttribute('graduation_summary', null);
                $app->setAttribute('certificate', null);
            }

            return $app;
        });

        $applications = $applications->map(function (Application $app) {
            $app->unsetRelation('documents');

            return $app;
        });

        return $applications;
    }

    public function downloadMaterial(Request $request, LearningMaterial $material): StreamedResponse
    {
        $this->authorize('view', $material);
        abort_unless(Storage::disk('private')->exists($material->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'learning_material.downloaded',
            'ip_address' => $request->ip(),
            'metadata' => json_encode([
                'material_id' => $material->id,
                'activity_class_id' => $material->activity_class_id,
                'class_session_id' => $material->class_session_id,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ext = pathinfo($material->path, PATHINFO_EXTENSION);
        $name = $ext ? $material->title.'.'.$ext : $material->title;

        return Storage::disk('private')->download($material->path, $name);
    }

    public function download(Application $application, int $document): StreamedResponse
    {
        if (auth()->user()?->hasRole('panitia')) {
            abort_unless(
                DB::table('activity_committees')
                    ->where('activity_id', $application->activity_id)
                    ->where('user_id', auth()->id())
                    ->exists(),
                403,
            );
        }
        $this->authorize('download', $application);
        $file = $application->documents()->findOrFail($document);
        abort_unless(Storage::disk('private')->exists($file->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'application_document.downloaded',
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['application_id' => $application->id, 'document_id' => $document]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($file->path);
    }

    private function hasCompletedFinalEvaluation(int $activityId, string $userId): bool
    {
        $surveyIds = DB::table('assessments')
            ->where('activity_id', $activityId)
            ->where('type', 'survey')
            ->where('status', '!=', 'draft')
            ->pluck('id');

        if ($surveyIds->isEmpty()) {
            return true;
        }

        $completed = DB::table('survey_completions')
            ->where('user_id', $userId)
            ->whereIn('assessment_id', $surveyIds)
            ->distinct()
            ->count('assessment_id');

        return $completed >= $surveyIds->count();
    }
}
