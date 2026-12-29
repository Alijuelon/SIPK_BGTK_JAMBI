<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ActivityClassMember;
use App\Models\Application;
use App\Models\ClassSession;
use App\Services\NotificationDispatchService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LearningScheduleController extends Controller
{
    public function index(Activity $activity): Response
    {
        return Inertia::render('Panitia/Learning', $this->payload($activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Activity $activity): array
    {
        $this->authorizeCommittee($activity);

        $classes = ActivityClass::where('activity_id', $activity->id)
            ->withCount(['members', 'sessions', 'taskDefinitions'])
            ->with(['members.user:id,name,email', 'members.application:id,status'])
            ->orderBy('name')
            ->get();

        $sessions = ClassSession::where('activity_id', $activity->id)
            ->with('activityClass:id,name', 'facilitator:id,name')
            ->orderBy('starts_at')
            ->get()
            ->map(function (ClassSession $session) {
                $session->setAttribute('has_attendance', $session->hasAttendance());

                return $session;
            });

        $memberClassMap = ActivityClassMember::where('activity_id', $activity->id)
            ->pluck('activity_class_id', 'application_id');

        $eligibleParticipants = Application::where('activity_id', $activity->id)
            ->whereIn('status', ['selected', 'confirmed', 'active_participant'])
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->map(function (Application $app) use ($memberClassMap) {
                return [
                    'application_id' => $app->id,
                    'user_id' => $app->user_id,
                    'name' => $app->user?->name,
                    'email' => $app->user?->email,
                    'status' => $app->status,
                    'activity_class_id' => $memberClassMap[$app->id] ?? null,
                ];
            });

        return [
            'activity' => $activity->only(['id', 'title', 'starts_at', 'ends_at']),
            'canManage' => CommitteeAccess::canManageClasses(auth()->user(), $activity->id),
            'canManageMaterials' => CommitteeAccess::canManageMaterials(auth()->user(), $activity->id),
            'canDisplayQr' => auth()->user()->hasRole('admin_bgtk')
                || CommitteeAccess::canDisplayQr(auth()->user(), $activity->id)
                || CommitteeAccess::isActivityFacilitator(auth()->user(), $activity->id),
            'classes' => $classes,
            'sessions' => $sessions,
            'eligibleParticipants' => $eligibleParticipants,
            'facilitators' => DB::table('user_roles')
                ->join('users', 'users.id', '=', 'user_roles.user_id')
                ->where('role', 'fasilitator')
                ->where('users.is_active', true)
                ->select('users.id', 'users.name')
                ->distinct()
                ->orderBy('users.name')
                ->get(),
        ];
    }

    public function storeClass(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeCommittee($activity, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('activity_classes')->where('activity_id', $activity->id)],
        ]);

        $class = ActivityClass::create(['activity_id' => $activity->id, 'name' => $data['name']]);
        $this->audit($request, 'activity_class.created', ['activity_id' => $activity->id, 'class_id' => $class->id, 'name' => $class->name]);

        return back()->with('status', 'Kelas dibuat.');
    }

    public function updateClass(Request $request, ActivityClass $class): RedirectResponse
    {
        $this->authorize('manage', $class);
        $before = $class->name;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('activity_classes')->where('activity_id', $class->activity_id)->ignore($class->id)],
        ]);

        $class->update($data);
        $this->audit($request, 'activity_class.renamed', ['class_id' => $class->id, 'before' => $before, 'after' => $class->name]);

        return back()->with('status', 'Nama kelas diperbarui.');
    }

    public function destroyClass(Request $request, ActivityClass $class): RedirectResponse
    {
        $this->authorize('manage', $class);
        abort_if($class->members()->exists(), 422, 'Kelas yang masih memiliki peserta tidak dapat dihapus.');
        abort_if($class->sessions()->exists(), 422, 'Kelas yang masih memiliki jadwal sesi tidak dapat dihapus.');
        abort_if($class->taskDefinitions()->exists(), 422, 'Kelas yang masih memiliki tugas tidak dapat dihapus.');

        $id = $class->id;
        $name = $class->name;
        $class->delete();
        $this->audit($request, 'activity_class.deleted', ['class_id' => $id, 'name' => $name]);

        return back()->with('status', 'Kelas dihapus.');
    }

    public function assignMember(Request $request, ActivityClass $class): RedirectResponse
    {
        $this->authorize('manage', $class);
        $data = $request->validate(['application_id' => ['required', 'integer', 'exists:applications,id']]);

        $application = Application::whereKey($data['application_id'])
            ->where('activity_id', $class->activity_id)
            ->firstOrFail();

        abort_unless(
            in_array($application->status, ['selected', 'confirmed', 'active_participant'], true),
            422,
            'Peserta belum memenuhi status untuk penempatan kelas.',
        );

        DB::transaction(function () use ($request, $class, $application) {
            $existing = ActivityClassMember::where('activity_id', $class->activity_id)
                ->where('user_id', $application->user_id)
                ->lockForUpdate()
                ->first();

            $fromClassId = $existing?->activity_class_id;
            if ($fromClassId === $class->id) {
                return;
            }

            if ($existing) {
                $oldSessionIds = ClassSession::where('activity_class_id', $fromClassId)->pluck('id');
                if ($oldSessionIds->isNotEmpty()) {
                    DB::table('class_session_participants')
                        ->whereIn('class_session_id', $oldSessionIds)
                        ->where('user_id', $application->user_id)
                        ->whereNull('checked_in_at')
                        ->delete();
                }
                $existing->update(['activity_class_id' => $class->id, 'application_id' => $application->id]);
            } else {
                ActivityClassMember::create([
                    'activity_class_id' => $class->id,
                    'activity_id' => $class->activity_id,
                    'application_id' => $application->id,
                    'user_id' => $application->user_id,
                ]);
            }

            $newSessionIds = ClassSession::where('activity_class_id', $class->id)->pluck('id');
            foreach ($newSessionIds as $sessionId) {
                DB::table('class_session_participants')->updateOrInsert(
                    ['class_session_id' => $sessionId, 'user_id' => $application->user_id],
                    [
                        'application_id' => $application->id,
                        'status' => $application->status,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }

            $this->audit($request, $fromClassId ? 'class_member.moved' : 'class_member.assigned', [
                'activity_id' => $class->activity_id,
                'user_id' => $application->user_id,
                'application_id' => $application->id,
                'from_class_id' => $fromClassId,
                'to_class_id' => $class->id,
            ]);
        });

        return back()->with('status', 'Peserta ditempatkan ke kelas.');
    }

    public function removeMember(Request $request, ActivityClass $class, ActivityClassMember $member): RedirectResponse
    {
        $this->authorize('manage', $class);
        abort_unless($member->activity_class_id === $class->id, 404);

        DB::transaction(function () use ($request, $class, $member) {
            $sessionIds = ClassSession::where('activity_class_id', $class->id)->pluck('id');
            if ($sessionIds->isNotEmpty()) {
                DB::table('class_session_participants')
                    ->whereIn('class_session_id', $sessionIds)
                    ->where('user_id', $member->user_id)
                    ->whereNull('checked_in_at')
                    ->delete();
            }

            $userId = $member->user_id;
            $member->delete();

            $this->audit($request, 'class_member.removed', [
                'activity_id' => $class->activity_id,
                'class_id' => $class->id,
                'user_id' => $userId,
            ]);
        });

        return back()->with('status', 'Peserta dikeluarkan dari kelas.');
    }

    public function storeSession(Request $request, Activity $activity, NotificationDispatchService $notifier): RedirectResponse
    {
        $this->authorizeCommittee($activity, true);
        $data = $this->validateSession($request, $activity);

        $start = $data['date'].' '.$data['starts_at'].':00';
        $end = $data['date'].' '.$data['ends_at'].':00';

        $this->assertNoFacilitatorOverlap($data['facilitator_id'] ?? null, $start, $end);

        $session = DB::transaction(function () use ($activity, $data, $start, $end) {
            $session = ClassSession::create([
                'activity_id' => $activity->id,
                'activity_class_id' => $data['activity_class_id'],
                'facilitator_id' => $data['facilitator_id'] ?? null,
                'title' => $data['title'],
                'starts_at' => $start,
                'ends_at' => $end,
                'total_jp' => $data['total_jp'],
                'meeting_url' => $data['meeting_url'] ?? null,
                'qr_interval_seconds' => config('learning.attendance.qr_interval_seconds', 30),
                'qr_open_before_minutes' => config('learning.attendance.open_before_minutes', 15),
                'qr_open_after_minutes' => config('learning.attendance.open_after_minutes', 15),
                'qr_secret_encrypted' => bin2hex(random_bytes(16)),
            ]);

            $this->syncSessionFacilitator($session, $data['facilitator_id'] ?? null);
            $this->syncClassParticipantsToSession($session);

            return $session;
        });

        $this->audit($request, 'class_session.created', [
            'activity_id' => $activity->id,
            'session_id' => $session->id,
            'activity_class_id' => $session->activity_class_id,
            'facilitator_id' => $session->facilitator_id,
        ]);

        $recipients = collect([$session->facilitator_id])
            ->merge(ActivityClassMember::where('activity_class_id', $session->activity_class_id)->pluck('user_id'));

        $notifier->send(
            $recipients,
            $activity->id,
            'schedule_created',
            'Jadwal Sesi Baru: '.$session->title,
            'Sesi dijadwalkan pada '.$session->starts_at->format('d M Y H:i').' - '.$session->ends_at->format('H:i').' ('.$session->total_jp.' JP).',
        );

        return back()->with('status', 'Jadwal sesi dibuat.');
    }

    public function updateSession(Request $request, ClassSession $session, NotificationDispatchService $notifier): RedirectResponse
    {
        $this->authorize('manage', $session);
        abort_if($session->hasAttendance(), 422, 'Jadwal atau kelas sesi terkunci karena sudah terdapat presensi peserta.');

        $activity = $session->activity;
        $data = $this->validateSession($request, $activity);

        $start = $data['date'].' '.$data['starts_at'].':00';
        $end = $data['date'].' '.$data['ends_at'].':00';

        $this->assertNoFacilitatorOverlap($data['facilitator_id'] ?? null, $start, $end, $session->id);

        $before = $session->only(['title', 'activity_class_id', 'facilitator_id', 'starts_at', 'ends_at', 'total_jp', 'meeting_url']);

        DB::transaction(function () use ($session, $data, $start, $end) {
            $classChanged = (int) $session->activity_class_id !== (int) $data['activity_class_id'];
            if ($classChanged) {
                DB::table('class_session_participants')->where('class_session_id', $session->id)->whereNull('checked_in_at')->delete();
            }

            $session->update([
                'activity_class_id' => $data['activity_class_id'],
                'facilitator_id' => $data['facilitator_id'] ?? null,
                'title' => $data['title'],
                'starts_at' => $start,
                'ends_at' => $end,
                'total_jp' => $data['total_jp'],
                'meeting_url' => $data['meeting_url'] ?? null,
            ]);

            $this->syncSessionFacilitator($session, $data['facilitator_id'] ?? null);
            $this->syncClassParticipantsToSession($session);
        });

        $session->refresh();

        $this->audit($request, 'class_session.updated', [
            'session_id' => $session->id,
            'before' => $before,
            'after' => $session->only(['title', 'activity_class_id', 'facilitator_id', 'starts_at', 'ends_at', 'total_jp', 'meeting_url']),
        ]);

        $recipients = collect([$session->facilitator_id])
            ->merge(ActivityClassMember::where('activity_class_id', $session->activity_class_id)->pluck('user_id'));

        $notifier->send(
            $recipients,
            $activity->id,
            'schedule_updated',
            'Perubahan Jadwal Sesi: '.$session->title,
            'Jadwal diperbarui ke '.$session->starts_at->format('d M Y H:i').' - '.$session->ends_at->format('H:i').' ('.$session->total_jp.' JP).',
        );

        return back()->with('status', 'Jadwal sesi diperbarui.');
    }

    public function destroySession(Request $request, ClassSession $session): RedirectResponse
    {
        $this->authorize('manage', $session);
        abort_if($session->hasAttendance(), 422, 'Sesi yang sudah memiliki presensi tidak dapat dihapus.');

        $id = $session->id;
        $title = $session->title;
        $session->delete();
        $this->audit($request, 'class_session.deleted', ['session_id' => $id, 'title' => $title]);

        return back()->with('status', 'Sesi dihapus.');
    }

    private function validateSession(Request $request, Activity $activity): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'activity_class_id' => ['required', 'integer', 'exists:activity_classes,id'],
            'facilitator_id' => ['nullable', 'string', 'exists:users,id'],
            'date' => [
                'required',
                'date',
                'after_or_equal:'.$activity->starts_at->format('Y-m-d'),
                'before_or_equal:'.$activity->ends_at->format('Y-m-d'),
            ],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'total_jp' => ['required', 'integer', 'min:1'],
            'meeting_url' => ['nullable', 'url', 'max:500'],
        ]);

        abort_unless(
            ActivityClass::whereKey($data['activity_class_id'])->where('activity_id', $activity->id)->exists(),
            422,
            'Kelas tidak termasuk dalam kegiatan ini.',
        );

        if (! empty($data['facilitator_id'])) {
            $isFacilitator = DB::table('user_roles')
                ->where('user_id', $data['facilitator_id'])
                ->where('role', 'fasilitator')
                ->exists();
            abort_unless($isFacilitator, 422, 'Pengguna yang dipilih bukan fasilitator.');
        }

        return $data;
    }

    private function assertNoFacilitatorOverlap(?string $facilitatorId, string $start, string $end, ?int $ignoreSessionId = null): void
    {
        if (! $facilitatorId) {
            return;
        }

        $conflict = ClassSession::query()
            ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
            ->where(function ($q) use ($facilitatorId) {
                $q->where('facilitator_id', $facilitatorId)
                    ->orWhereExists(function ($sub) use ($facilitatorId) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'class_sessions.id')
                            ->where('sf.user_id', $facilitatorId);
                    });
            })
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();

        abort_if($conflict, 422, 'Jadwal fasilitator bentrok dengan sesi lain.');
    }

    private function syncSessionFacilitator(ClassSession $session, ?string $facilitatorId): void
    {
        DB::table('session_facilitators')->where('class_session_id', $session->id)->delete();
        if ($facilitatorId) {
            DB::table('session_facilitators')->insert([
                'class_session_id' => $session->id,
                'user_id' => $facilitatorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function syncClassParticipantsToSession(ClassSession $session): void
    {
        if (! $session->activity_class_id) {
            return;
        }

        $members = ActivityClassMember::where('activity_class_id', $session->activity_class_id)
            ->with('application:id,status')
            ->get();

        foreach ($members as $member) {
            DB::table('class_session_participants')->updateOrInsert(
                ['class_session_id' => $session->id, 'user_id' => $member->user_id],
                [
                    'application_id' => $member->application_id,
                    'status' => $member->application?->status ?? 'confirmed',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    private function authorizeCommittee(Activity $activity, bool $manage = false): void
    {
        if (auth()->user()->hasRole('admin_bgtk') && ! $manage) {
            return;
        }

        $allowed = $manage
            ? CommitteeAccess::canManageClasses(auth()->user(), $activity->id)
            : CommitteeAccess::hasAnyPosition(auth()->user(), $activity->id, ['pj', 'ketua', 'anggota'])
                || CommitteeAccess::isActivityFacilitator(auth()->user(), $activity->id);

        abort_unless($allowed, 403);
    }

    private function audit(Request $request, string $event, array $metadata): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => $event,
            'ip_address' => $request->ip(),
            'metadata' => json_encode($metadata),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
