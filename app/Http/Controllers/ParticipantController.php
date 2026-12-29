<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Application;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\ApplicationReviewService;
use App\Services\AttendanceConfirmationService;
use App\Services\ParticipantStatusService;
use App\Services\QuotaService;
use App\Support\CommitteeAccess;
use App\Support\ParticipantStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ParticipantController extends Controller
{
    /** @var array<int, string> */
    private const REVIEWABLE = [
        ParticipantStatus::SUBMITTED,
        ParticipantStatus::UNDER_REVIEW,
        ParticipantStatus::NEEDS_REVISION,
        ParticipantStatus::VALID,
    ];

    private function ensureUnlocked(Activity $activity): void
    {
        abort_if($activity->participants_locked_at !== null, 422, 'Daftar peserta sudah dikunci. Buka kunci terlebih dahulu.');
    }

    private function authorizeCommittee(int $activityId): void
    {
        $assigned = auth()->user()->hasRole('admin_bgtk') || DB::table('activity_committees')
            ->where('activity_id', $activityId)
            ->where('user_id', auth()->id())
            ->exists();
        abort_unless($assigned, 403);
    }

    /**
     * Hanya panitia dengan posisi tertentu (atau admin BGTK) yang boleh mengakses aksi.
     *
     * @param  array<int, string>  $positions
     */
    private function authorizeCommitteePositions(int $activityId, array $positions): void
    {
        $user = auth()->user();
        if ($user->hasRole('admin_bgtk')) {
            return;
        }

        abort_unless(
            CommitteeAccess::hasAnyPosition($user, $activityId, $positions),
            403,
            'Posisi kepanitiaan Anda tidak berwenang untuk aksi ini.',
        );
    }

    public function index(Request $r, Activity $activity): Response
    {
        return Inertia::render('Participants/Index', $this->payload($r, $activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Request $r, Activity $activity): array
    {
        $this->authorizeCommitteePositions($activity->id, ['pj', 'ketua', 'anggota']);

        $filters = [
            'q' => is_string($r->query('q')) ? trim((string) $r->query('q')) : '',
            'status' => is_string($r->query('status')) ? trim((string) $r->query('status')) : '',
        ];

        /** @var LengthAwarePaginator<int, Application> $applications */
        $applications = Application::query()
            ->where('activity_id', $activity->id)
            ->with(['profile', 'user:id,name,email', 'documents'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = '%'.$filters['q'].'%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('registration_code', 'like', $term)
                        ->orWhereHas('profile', fn ($p) => $p->where('name', 'like', $term)->orWhere('school', 'like', $term))
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term));
                });
            })
            ->when($filters['status'] === ParticipantStatus::REPLACED, function ($query) {
                $query->where('status', ParticipantStatus::WITHDRAWN)
                    ->whereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('participant_status_histories as psh')
                            ->whereColumn('psh.application_id', 'applications.id')
                            ->where('psh.to_status', ParticipantStatus::WITHDRAWN)
                            ->whereNotNull('psh.replacement_application_id');
                    });
            })
            ->when($filters['status'] !== '' && $filters['status'] !== ParticipantStatus::REPLACED, function ($query) use ($filters) {
                $query->where('status', $filters['status']);
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $isReviewer = $r->user()?->hasRole('admin_bgtk') === true
            || CommitteeAccess::canReviewApplications($r->user(), $activity->id);
        $canSelect = $r->user()?->hasRole('admin_bgtk') === true
            || CommitteeAccess::canManageParticipants($r->user(), $activity->id);
        $canInvite = $r->user()?->hasRole('admin_bgtk') === true
            || CommitteeAccess::canManageInvitations($r->user(), $activity->id);

        $pageIds = collect($applications->items())->pluck('id')->all();
        $replacedIds = DB::table('participant_status_histories')
            ->whereIn('application_id', $pageIds)
            ->where('to_status', ParticipantStatus::WITHDRAWN)
            ->whereNotNull('replacement_application_id')
            ->pluck('application_id')
            ->all();

        $applications->through(function (Application $app) use ($isReviewer, $canSelect, $replacedIds) {
            $displayStatus = $app->status === ParticipantStatus::WITHDRAWN && in_array($app->id, $replacedIds, true)
                ? ParticipantStatus::REPLACED
                : $app->status;

            return [
                'id' => $app->id,
                'status' => $app->status,
                'display_status' => $displayStatus,
                'status_label' => ParticipantStatus::label($displayStatus),
                'registration_code' => $app->registration_code,
                'name' => $app->profile->name ?? $app->user->name ?? 'Peserta #'.$app->id,
                'school' => $app->profile?->school,
                'level' => $app->profile?->level,
                'region' => $app->profile?->region,
                'user' => [
                    'id' => $app->user?->id,
                    'name' => $app->user?->name,
                    'email' => $app->user?->email,
                ],
                'submitted_at' => $app->submitted_at?->toIso8601String(),
                'revision_note' => $app->revision_note,
                'status_notes' => $app->status_notes,
                'documents' => $app->documents->map(fn ($doc) => [
                    'id' => $doc->id,
                    'type' => $doc->type,
                    'status' => $doc->status,
                    'review_note' => $doc->review_note,
                    'verified_at' => $doc->verified_at,
                    'download_url' => '/pendaftaran/'.$app->id.'/dokumen/'.$doc->id,
                ])->values()->all(),
                'can' => [
                    'review' => $isReviewer && in_array($app->status, self::REVIEWABLE, true),
                    'select' => $canSelect && in_array($app->status, [
                        ParticipantStatus::VALID,
                        ParticipantStatus::WAITLISTED,
                        ParticipantStatus::SELECTED,
                        ParticipantStatus::CONFIRMED,
                    ], true),
                    'manage' => $canSelect && in_array($app->status, [
                        ParticipantStatus::SELECTED,
                        ParticipantStatus::CONFIRMED,
                        ParticipantStatus::WAITLISTED,
                    ], true),
                ],
            ];
        });

        $counts = Application::query()
            ->where('activity_id', $activity->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $candidates = Application::query()
            ->where('activity_id', $activity->id)
            ->with(['profile:application_id,name', 'user:id,name'])
            ->orderByDesc('id')
            ->get(['id', 'user_id', 'status', 'registration_code'])
            ->map(fn (Application $app) => [
                'id' => $app->id,
                'name' => $app->profile->name ?? $app->user->name ?? 'Peserta #'.$app->id,
                'status' => $app->status,
                'status_label' => ParticipantStatus::label($app->status),
                'registration_code' => $app->registration_code,
            ])
            ->values()
            ->all();

        $sessions = DB::table('class_sessions')
            ->where('activity_id', $activity->id)
            ->get(['id', 'title', 'starts_at', 'ends_at', 'total_jp'])
            ->map(function ($s) {
                $s->facilitators = DB::table('session_facilitators')
                    ->join('users', 'users.id', '=', 'session_facilitators.user_id')
                    ->where('session_facilitators.class_session_id', $s->id)
                    ->pluck('users.name');
                $s->participants_count = DB::table('class_session_participants')
                    ->where('class_session_id', $s->id)
                    ->count();

                return $s;
            });

        $facilitators = User::whereHas('roles', fn ($q) => $q->where('role', 'fasilitator'))
            ->where('is_active', true)
            ->get(['id', 'name']);

        $proposals = DB::table('selection_proposals')
            ->where('activity_id', $activity->id)
            ->latest()
            ->get();

        $histories = DB::table('participant_status_histories')
            ->join('applications', 'applications.id', '=', 'participant_status_histories.application_id')
            ->leftJoin('users', 'users.id', '=', 'participant_status_histories.actor_id')
            ->where('applications.activity_id', $activity->id)
            ->select(
                'participant_status_histories.id',
                'participant_status_histories.application_id',
                'participant_status_histories.from_status',
                'participant_status_histories.to_status',
                'participant_status_histories.replacement_application_id',
                'participant_status_histories.note',
                'participant_status_histories.created_at',
                'users.name as actor_name',
            )
            ->latest('participant_status_histories.id')
            ->limit(50)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'application_id' => $row->application_id,
                'from_status' => $row->from_status,
                'from_label' => ParticipantStatus::label($row->from_status),
                'to_status' => $row->to_status,
                'to_label' => ParticipantStatus::label($row->to_status),
                'replacement_application_id' => $row->replacement_application_id,
                'note' => $row->note,
                'actor_name' => $row->actor_name,
                'created_at' => $row->created_at,
            ]);

        return [
            'activity' => $activity,
            'applications' => $applications,
            'filters' => $filters,
            'statuses' => collect(ParticipantStatus::all())
                ->map(fn (string $value): array => ['value' => $value, 'label' => ParticipantStatus::label($value)])
                ->values(),
            'counts' => $counts,
            'candidates' => $candidates,
            'sessions' => $sessions,
            'facilitators' => $facilitators,
            'proposals' => $proposals,
            'histories' => $histories,
            'canLock' => $r->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canManageParticipants($r->user(), $activity->id),
            'canInvite' => $canInvite,
            'canManageParticipants' => $r->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canManageParticipants($r->user(), $activity->id),
            'canManageSessions' => $r->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canManageClasses($r->user(), $activity->id),
            'isReadOnly' => ! $canSelect && ! $isReviewer,
            'lockedAt' => $activity->participants_locked_at?->toIso8601String(),
        ];
    }

    public function review(Request $r, Application $application, ApplicationReviewService $reviews): RedirectResponse
    {
        $this->authorizeCommitteePositions($application->activity_id, ['ketua', 'anggota']);
        $this->ensureUnlocked($application->activity);
        $v = $r->validate([
            'status' => 'required|in:valid,needs_revision,rejected',
            'note' => 'nullable|required_if:status,needs_revision,rejected|string|max:2000',
            'document_id' => 'nullable|integer|min:1',
        ]);

        /** @var array{status: string, note?: string|null, document_id?: int|null} $v */
        /** @var User $actor */
        $actor = $r->user();
        $status = $reviews->review($application, $v, $actor);

        Inertia::flash('toast', [
            'type' => $status === ParticipantStatus::VALID ? 'success' : 'info',
            'message' => 'Verifikasi berkas tersimpan. Status pendaftaran: '.ParticipantStatus::label($status).'.',
        ]);

        return back();
    }

    public function select(Request $r, Application $application, QuotaService $quota): RedirectResponse
    {
        $this->authorizeCommittee($application->activity_id);
        abort_unless(
            $r->user()->hasRole('admin_bgtk')
                || CommitteeAccess::canManageParticipants($r->user(), $application->activity_id),
            403,
            'Hanya Ketua panitia yang dapat menetapkan peserta.',
        );
        $this->ensureUnlocked($application->activity);
        $v = $r->validate([
            'status' => 'required|in:selected,waitlisted,confirmed',
            'note' => 'nullable|string|max:1000',
        ]);

        /** @var array{status: string, note?: string|null} $v */
        /** @var User $actor */
        $actor = $r->user();
        $final = $quota->select($application, $v, $actor);

        Inertia::flash('toast', [
            'type' => $final === 'waitlisted' ? 'info' : 'success',
            'message' => $final === 'waitlisted'
                ? 'Kuota kegiatan penuh; pendaftar ditempatkan di daftar cadangan.'
                : 'Status peserta diperbarui.',
        ]);

        return back();
    }

    public function confirm(Request $r, Application $application, AttendanceConfirmationService $confirmations): RedirectResponse
    {
        $this->authorize('confirm', $application);

        /** @var User $actor */
        $actor = $r->user();
        $confirmations->confirm($application, $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Konfirmasi kehadiran tersimpan. Sampai jumpa di kegiatan.',
        ]);

        return back();
    }

    public function withdraw(Request $r, Application $application, AttendanceConfirmationService $confirmations): RedirectResponse
    {
        $this->authorize('withdraw', $application);
        abort_if($application->activity?->participants_locked_at !== null, 422, 'Daftar peserta sudah dikunci. Pengunduran diri tidak dapat diproses.');
        $v = $r->validate([
            'reason' => 'required|string|min:3|max:1000',
        ]);

        /** @var User $actor */
        $actor = $r->user();
        $confirmations->withdraw($application, $actor, $v['reason'], false);

        Inertia::flash('toast', [
            'type' => 'info',
            'message' => 'Pengunduran diri tersimpan. Jika Anda menempati kursi, peserta cadangan akan dipromosikan.',
        ]);

        return back();
    }

    public function managerWithdraw(Request $r, Application $application, AttendanceConfirmationService $confirmations): RedirectResponse
    {
        $this->authorizeCommitteePositions($application->activity_id, ['ketua']);
        $this->ensureUnlocked($application->activity);
        $v = $r->validate([
            'reason' => 'required|string|min:3|max:1000',
        ]);

        /** @var User $actor */
        $actor = $r->user();
        $confirmations->withdraw($application, $actor, $v['reason'], true);

        Inertia::flash('toast', [
            'type' => 'info',
            'message' => 'Peserta ditandai mundur. Cadangan tertua otomatis dipromosikan bila ada.',
        ]);

        return back();
    }

    public function proposeSelection(Request $r, Activity $activity): RedirectResponse
    {
        $this->authorizeCommittee($activity->id);
        abort_unless(
            $r->user()->hasRole('admin_bgtk')
                || CommitteeAccess::canManageParticipants($r->user(), $activity->id),
            403,
            'Hanya PJ atau Ketua panitia yang dapat mengusulkan penetapan peserta.',
        );
        $this->ensureUnlocked($activity);
        $v = $r->validate([
            'selected_ids' => 'array',
            'selected_ids.*' => 'integer|exists:applications,id',
            'waitlisted_ids' => 'array',
            'waitlisted_ids.*' => 'integer|exists:applications,id',
            'note' => 'nullable|string|max:1000',
        ]);

        /** @var array{selected_ids?: array<int, int>, waitlisted_ids?: array<int, int>, note?: string|null} $v */
        $selectedIds = collect($v['selected_ids'] ?? [])->unique()->values();
        $waitlistedIds = collect($v['waitlisted_ids'] ?? [])->diff($selectedIds)->unique()->values();
        abort_if($selectedIds->isEmpty() && $waitlistedIds->isEmpty(), 422, 'Pilih minimal satu peserta.');
        abort_if($selectedIds->count() > $activity->quota, 422, 'Jumlah usulan melebihi kuota kegiatan.');

        $invalid = Application::query()
            ->whereIn('id', $selectedIds->merge($waitlistedIds)->all())
            ->where('activity_id', '!=', $activity->id)
            ->exists();
        abort_if($invalid, 422, 'Peserta yang dipilih harus berasal dari kegiatan ini.');

        DB::transaction(function () use ($activity, $selectedIds, $waitlistedIds, $v) {
            $proposalId = DB::table('selection_proposals')->insertGetId([
                'activity_id' => $activity->id,
                'created_by' => auth()->id(),
                'status' => 'pending_finance_check',
                'commitment_status' => 'pending',
                'note' => $v['note'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($selectedIds->values() as $idx => $appId) {
                DB::table('selection_items')->insert([
                    'proposal_id' => $proposalId,
                    'application_id' => $appId,
                    'list_type' => 'selected',
                    'position' => $idx + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($waitlistedIds->values() as $idx => $appId) {
                DB::table('selection_items')->insert([
                    'proposal_id' => $proposalId,
                    'application_id' => $appId,
                    'list_type' => 'waitlisted',
                    'position' => $idx + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('selection_approval_histories')->insert([
                'proposal_id' => $proposalId,
                'actor_id' => auth()->id(),
                'action' => 'submitted',
                'note' => $v['note'] ?? null,
                'acted_as_plh' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back();
    }

    public function replaceParticipant(
        Request $r,
        Activity $activity,
        ParticipantStatusService $statuses,
    ): RedirectResponse {
        $this->authorizeCommitteePositions($activity->id, ['ketua']);
        $this->ensureUnlocked($activity);
        $v = $r->validate([
            'withdrawn_application_id' => 'required|integer|exists:applications,id',
            'replacement_application_id' => 'required|integer|exists:applications,id|different:withdrawn_application_id',
            'note' => 'nullable|string|max:1000',
        ]);

        /** @var User $actor */
        $actor = $r->user();

        DB::transaction(function () use ($activity, $v, $actor, $statuses) {
            Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $withdrawn = Application::query()->whereKey($v['withdrawn_application_id'])->where('activity_id', $activity->id)->lockForUpdate()->firstOrFail();
            $replacement = Application::query()->whereKey($v['replacement_application_id'])->where('activity_id', $activity->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $replacement->status === ParticipantStatus::WAITLISTED,
                422,
                'Peserta pengganti harus berstatus cadangan (waitlisted).',
            );
            abort_unless(
                in_array($withdrawn->status, [
                    ParticipantStatus::SELECTED,
                    ParticipantStatus::CONFIRMED,
                    ParticipantStatus::WAITLISTED,
                    ParticipantStatus::WITHDRAWN,
                ], true),
                422,
                'Peserta yang diganti tidak berada pada status yang dapat diganti.',
            );

            $note = isset($v['note']) && $v['note'] !== '' ? (string) $v['note'] : 'Digantikan peserta cadangan';

            if ($withdrawn->status !== ParticipantStatus::WITHDRAWN) {
                $statuses->applyLocked($withdrawn, ParticipantStatus::WITHDRAWN, $actor, $note, $replacement->id);
                DB::table('attendance_confirmations')->updateOrInsert(
                    ['application_id' => $withdrawn->id],
                    ['decision' => 'withdrawn', 'withdrawal_reason' => $note, 'created_at' => now(), 'updated_at' => now()],
                );
            } else {
                DB::table('participant_status_histories')
                    ->where('application_id', $withdrawn->id)
                    ->where('to_status', ParticipantStatus::WITHDRAWN)
                    ->update(['replacement_application_id' => $replacement->id, 'updated_at' => now()]);
            }

            $statuses->applyLocked($replacement, ParticipantStatus::SELECTED, $actor, $note, $withdrawn->id);

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'event' => 'application.replaced',
                'ip_address' => request()->ip(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'withdrawn_application_id' => $withdrawn->id,
                    'replacement_application_id' => $replacement->id,
                ]),
                'before_values' => json_encode(['replacement_status' => ParticipantStatus::WAITLISTED]),
                'after_values' => json_encode(['replacement_status' => ParticipantStatus::SELECTED]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $statuses->notifyApplicant(
                $replacement,
                'application_promoted',
                'Anda dipromosikan dari daftar cadangan',
                $note,
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Peserta pengganti ditetapkan.',
        ]);

        return back();
    }

    public function createSession(Request $r, Activity $activity): RedirectResponse
    {
        abort_unless($r->user()->hasRole('admin_bgtk') || CommitteeAccess::canManageClasses($r->user(), $activity->id), 403);
        $v = $r->validate([
            'title' => 'required|string|max:255',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'total_jp' => 'required|integer|min:1|max:100',
        ]);

        ClassSession::create([
            'activity_id' => $activity->id,
            'title' => $v['title'],
            'starts_at' => $v['starts_at'],
            'ends_at' => $v['ends_at'],
            'total_jp' => $v['total_jp'],
            'qr_secret_encrypted' => Str::random(32),
        ]);

        return back();
    }

    public function assignFacilitator(Request $r, Activity $activity): RedirectResponse
    {
        abort_unless($r->user()->hasRole('admin_bgtk') || CommitteeAccess::canManageClasses($r->user(), $activity->id), 403);
        $v = $r->validate([
            'class_session_id' => 'required|exists:class_sessions,id',
            'user_id' => 'required|exists:users,id',
        ]);

        abort_unless(
            DB::table('class_sessions')->where('id', $v['class_session_id'])->where('activity_id', $activity->id)->exists(),
            404,
        );
        abort_unless(
            DB::table('user_roles')->where('user_id', $v['user_id'])->where('role', 'fasilitator')->exists(),
            422,
        );

        DB::table('session_facilitators')->updateOrInsert(
            ['class_session_id' => $v['class_session_id'], 'user_id' => $v['user_id']],
            ['created_at' => now(), 'updated_at' => now()],
        );

        return back();
    }

    public function enrollSession(Request $r, ClassSession $session): RedirectResponse
    {
        abort_unless($r->user()->hasRole('admin_bgtk') || CommitteeAccess::canManageClasses($r->user(), $session->activity_id), 403);
        $v = $r->validate(['application_id' => 'required|exists:applications,id']);
        $app = Application::whereKey($v['application_id'])->where('activity_id', $session->activity_id)->firstOrFail();

        DB::table('class_session_participants')->updateOrInsert(
            ['class_session_id' => $session->id, 'user_id' => $app->user_id],
            ['application_id' => $app->id, 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()],
        );

        return back();
    }

    public function lock(Request $r, Activity $activity): RedirectResponse
    {
        $this->authorizeCommittee($activity->id);
        abort_unless(
            $r->user()->hasRole('admin_bgtk')
                || CommitteeAccess::canManageParticipants($r->user(), $activity->id),
            403,
            'Hanya Ketua panitia yang dapat mengunci daftar peserta.',
        );

        DB::transaction(function () use ($r, $activity) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->participants_locked_at !== null, 422, 'Daftar peserta sudah dikunci.');
            abort_unless(in_array($locked->status, ['open', 'ongoing'], true), 422, 'Daftar peserta hanya dapat dikunci saat kegiatan dibuka atau berlangsung.');

            $pending = DB::table('selection_proposals')
                ->where('activity_id', $activity->id)
                ->whereIn('status', ['pending_finance_check', 'pending_approval'])
                ->exists();
            abort_if($pending, 422, 'Masih ada usulan penetapan yang belum disetujui.');

            $unreviewed = DB::table('applications')
                ->where('activity_id', $activity->id)
                ->whereIn('status', [ParticipantStatus::SUBMITTED, ParticipantStatus::UNDER_REVIEW, ParticipantStatus::NEEDS_REVISION])
                ->exists();
            abort_if($unreviewed, 422, 'Masih ada pendaftaran yang belum diverifikasi atau perlu revisi.');

            $finalCount = DB::table('applications')
                ->where('activity_id', $activity->id)
                ->whereIn('status', [ParticipantStatus::SELECTED, ParticipantStatus::CONFIRMED, ParticipantStatus::ACTIVE_PARTICIPANT])
                ->count();
            abort_if($finalCount === 0, 422, 'Belum ada peserta yang ditetapkan.');

            DB::table('activities')->where('id', $activity->id)->update([
                'participants_locked_at' => now(),
                'participants_locked_by' => $r->user()?->id,
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $r->user()?->id,
                'event' => 'activity.participants_locked',
                'ip_address' => $r->ip(),
                'metadata' => json_encode(['activity_id' => $activity->id, 'final_count' => $finalCount]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Daftar peserta final dikunci.']);

        return back();
    }

    public function unlock(Request $r, Activity $activity): RedirectResponse
    {
        $this->authorizeCommittee($activity->id);
        abort_unless(
            $r->user()->hasRole('admin_bgtk')
                || CommitteeAccess::canManageParticipants($r->user(), $activity->id),
            403,
            'Hanya Ketua panitia yang dapat membuka kunci daftar peserta.',
        );
        $v = $r->validate(['reason' => 'required|string|min:3|max:1000']);

        DB::transaction(function () use ($r, $activity, $v) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->participants_locked_at === null, 422, 'Daftar peserta belum dikunci.');

            DB::table('activities')->where('id', $activity->id)->update([
                'participants_locked_at' => null,
                'participants_locked_by' => null,
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $r->user()?->id,
                'event' => 'activity.participants_unlocked',
                'ip_address' => $r->ip(),
                'metadata' => json_encode(['activity_id' => $activity->id, 'reason' => $v['reason']]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kunci daftar peserta dibuka.']);

        return back();
    }
}
