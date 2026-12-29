<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Services\AttendancePercentageService;
use App\Support\CommitteeAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AttendanceReviewController extends Controller
{
    public function index(ClassSession $session): Response
    {
        abort_unless(
            auth()->user()->hasRole('admin_bgtk')
            || CommitteeAccess::isSessionFacilitator(auth()->user(), $session)
            || CommitteeAccess::canViewAttendance(auth()->user(), $session->activity_id),
            403,
        );

        $participants = $session->activity_class_id
            ? DB::table('activity_class_members as acm')
                ->join('users', 'users.id', '=', 'acm.user_id')
                ->where('acm.activity_class_id', $session->activity_class_id)
                ->select('users.id', 'users.name', 'users.email')
                ->get()
            : DB::table('class_session_participants as csp')
                ->join('users', 'users.id', '=', 'csp.user_id')
                ->where('csp.class_session_id', $session->id)
                ->select('users.id', 'users.name', 'users.email')
                ->get();

        return Inertia::render('Attendance/Review', [
            'session' => $session->load('activityClass:id,name')->only(['id', 'activity_id', 'activity_class_id', 'title', 'starts_at', 'ends_at', 'total_jp', 'activity_class']),
            'records' => AttendanceRecord::where('class_session_id', $session->id)->with('user:id,name')->get(),
            'participants' => $participants,
            'canValidate' => CommitteeAccess::canManageAttendance(auth()->user(), $session->activity_id),
            'canCorrect' => CommitteeAccess::canManageAttendance(auth()->user(), $session->activity_id),
        ]);
    }

    public function validateRecord(Request $r, ClassSession $session, AttendanceRecord $record): RedirectResponse
    {
        $method = $r->input('method', 'validation');
        if ($method === 'manual_correction') {
            $this->authorize('correctAttendance', $session);
        } else {
            $this->authorize('validateAttendance', $session);
        }

        $v = $r->validate([
            'status' => 'required|in:present,rejected',
            'reason' => $method === 'manual_correction' ? 'required|string|max:1000' : 'nullable|string|max:1000',
            'method' => 'nullable|in:validation,manual_correction',
        ]);

        abort_unless($record->class_session_id === $session->id, 404);
        $before = $record->toArray();
        $validationStatus = $v['status'] === 'present' ? 'validated' : 'rejected';

        $record->update([
            'status' => $v['status'],
            'validation_status' => $validationStatus,
            'method' => $method,
            'validated_at' => now(),
            'validated_by' => auth()->id(),
            'manual_reason' => $v['reason'] ?? null,
        ]);

        DB::table('attendance_audits')->insert([
            'attendance_record_id' => $record->id,
            'actor_id' => auth()->id(),
            'before_values' => json_encode($before),
            'after_values' => json_encode($record->fresh()->toArray()),
            'reason' => $v['reason'] ?? 'Validasi fasilitator',
            'event' => $method === 'manual_correction' ? 'attendance.manual_corrected' : 'attendance.validated',
            'ip_address' => $r->ip(),
            'user_agent' => $r->userAgent(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Status presensi diperbarui.');
    }

    public function bulkValidate(Request $r, ClassSession $session): RedirectResponse
    {
        $this->authorize('validateAttendance', $session);
        $v = $r->validate([
            'record_ids' => 'required|array|min:1',
            'record_ids.*' => 'integer',
            'validation_status' => 'required|in:validated,rejected',
            'reason' => 'nullable|string|max:1000',
        ]);

        $status = $v['validation_status'] === 'validated' ? 'present' : 'rejected';
        $reason = $v['reason'] ?? ($v['validation_status'] === 'validated' ? 'Validasi massal fasilitator' : 'Penolakan massal fasilitator');

        DB::transaction(function () use ($r, $session, $v, $status, $reason) {
            $records = AttendanceRecord::where('class_session_id', $session->id)
                ->whereIn('id', $v['record_ids'])
                ->get();

            foreach ($records as $record) {
                $before = $record->toArray();
                $record->update([
                    'status' => $status,
                    'validation_status' => $v['validation_status'],
                    'validated_at' => now(),
                    'validated_by' => auth()->id(),
                    'manual_reason' => $reason,
                ]);

                DB::table('attendance_audits')->insert([
                    'attendance_record_id' => $record->id,
                    'actor_id' => auth()->id(),
                    'before_values' => json_encode($before),
                    'after_values' => json_encode($record->fresh()->toArray()),
                    'reason' => $reason,
                    'event' => 'attendance.bulk_validated',
                    'ip_address' => $r->ip(),
                    'user_agent' => $r->userAgent(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('status', 'Validasi massal berhasil disimpan.');
    }

    public function manualCorrect(Request $r, ClassSession $session): RedirectResponse
    {
        $this->authorize('correctAttendance', $session);
        $v = $r->validate([
            'user_id' => 'required|string|exists:users,id',
            'status' => 'required|in:present,rejected',
            'reason' => 'required|string|max:1000',
        ]);

        $enrolled = DB::table('class_session_participants')->where('class_session_id', $session->id)->where('user_id', $v['user_id'])->exists()
            || ($session->activity_class_id && DB::table('activity_class_members')->where('activity_class_id', $session->activity_class_id)->where('user_id', $v['user_id'])->exists());
        abort_unless($enrolled, 422, 'Pengguna bukan peserta sesi ini.');

        DB::transaction(function () use ($r, $session, $v) {
            $record = AttendanceRecord::where('class_session_id', $session->id)->where('user_id', $v['user_id'])->first();
            $before = $record?->toArray();
            $validationStatus = $v['status'] === 'present' ? 'validated' : 'rejected';

            if ($record) {
                $record->update([
                    'status' => $v['status'],
                    'validation_status' => $validationStatus,
                    'method' => 'manual_correction',
                    'validated_at' => now(),
                    'validated_by' => auth()->id(),
                    'manual_reason' => $v['reason'],
                ]);
            } else {
                $record = AttendanceRecord::create([
                    'class_session_id' => $session->id,
                    'user_id' => $v['user_id'],
                    'checked_in_at' => now(),
                    'source' => 'manual',
                    'method' => 'manual_correction',
                    'status' => $v['status'],
                    'validation_status' => $validationStatus,
                    'validated_at' => now(),
                    'validated_by' => auth()->id(),
                    'manual_reason' => $v['reason'],
                    'ip_address' => $r->ip(),
                    'user_agent' => $r->userAgent(),
                ]);
            }

            if ($validationStatus === 'validated') {
                $app = Application::where('activity_id', $session->activity_id)->where('user_id', $v['user_id'])->first();
                if ($app && in_array($app->status, ['selected', 'confirmed'], true)) {
                    $app->update(['status' => 'active_participant']);
                }
            }

            DB::table('attendance_audits')->insert([
                'attendance_record_id' => $record->id,
                'actor_id' => auth()->id(),
                'before_values' => json_encode($before),
                'after_values' => json_encode($record->fresh()->toArray()),
                'reason' => $v['reason'],
                'event' => 'attendance.manual_corrected',
                'ip_address' => $r->ip(),
                'user_agent' => $r->userAgent(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Koreksi presensi manual tersimpan.');
    }

    public function summary(ClassSession $session, AttendancePercentageService $pctService): Response
    {
        abort_unless(
            auth()->user()->hasRole('admin_bgtk')
            || CommitteeAccess::isSessionFacilitator(auth()->user(), $session)
            || CommitteeAccess::canViewAttendance(auth()->user(), $session->activity_id),
            403,
        );

        $recap = $pctService->forSession($session);

        return Inertia::render('Attendance/Summary', [
            'session' => $session->only(['id', 'activity_id', 'activity_class_id', 'title', 'total_jp']),
            'percentage' => $recap['percentage'],
            'recap' => $recap,
        ]);
    }

    public function exportActivityRecap(Request $r, Activity $activity, AttendancePercentageService $pctService): SymfonyResponse
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::canViewAttendanceRecap($user, $activity->id)
            || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            403,
        );

        $isCommitteeOrAdmin = $user->hasRole('admin_bgtk') || CommitteeAccess::canViewAttendanceRecap($user, $activity->id);
        $allowedClassIds = $isCommitteeOrAdmin ? null : CommitteeAccess::facilitatorClassIds($user, $activity->id);

        $classes = ActivityClass::where('activity_id', $activity->id)
            ->when($allowedClassIds !== null, fn ($q) => $q->whereIn('id', $allowedClassIds))
            ->with(['members.user:id,name', 'sessions'])
            ->get();
        $csv = "class,participant_or_session,attendance_pct,session_stats\n";
        foreach ($classes as $class) {
            foreach ($class->members as $member) {
                $pct = $pctService->forParticipant($class->id, $member->user_id);
                $csv .= '"'.str_replace('"', '""', $class->name).'","'.str_replace('"', '""', (string) ($member->user->name ?? $member->user_id)).'",'.$pct.",\n";
            }
            foreach ($class->sessions as $session) {
                $stats = json_encode($pctService->forSession($session), JSON_THROW_ON_ERROR);
                $csv .= '"'.str_replace('"', '""', $class->name).'","'.str_replace('"', '""', $session->title).'","","'.str_replace('"', '""', $stats).'"'."\n";
            }
        }

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'attendance_recap.exported',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="rekap-presensi-'.$activity->id.'.csv"',
        ]);
    }

    public function activityRecap(Request $request, Activity $activity, AttendancePercentageService $pctService): Response|JsonResponse
    {
        $payload = $this->recapPayload($activity, $pctService);

        return $request->boolean('embedded')
            ? response()->json($payload)
            : Inertia::render('Attendance/Recap', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function recapPayload(Activity $activity, ?AttendancePercentageService $pctService = null): array
    {
        $pctService ??= app(AttendancePercentageService::class);
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::canViewAttendanceRecap($user, $activity->id)
            || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            403,
        );

        $isCommitteeOrAdmin = $user->hasRole('admin_bgtk') || CommitteeAccess::canViewAttendanceRecap($user, $activity->id);
        $allowedClassIds = $isCommitteeOrAdmin ? null : CommitteeAccess::facilitatorClassIds($user, $activity->id);

        $classes = ActivityClass::where('activity_id', $activity->id)
            ->when($allowedClassIds !== null, fn ($q) => $q->whereIn('id', $allowedClassIds))
            ->with(['members.user:id,name', 'sessions'])
            ->get()
            ->map(function (ActivityClass $class) use ($pctService) {
                $totalJp = (int) $class->sessions->sum('total_jp');
                $participants = $class->members->map(fn ($m) => [
                    'user_id' => $m->user_id,
                    'name' => $m->user?->name,
                    'attendance_pct' => $pctService->forParticipant($class->id, $m->user_id),
                ]);

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'total_jp' => $totalJp,
                    'sessions' => $class->sessions->map(fn (ClassSession $session) => [
                        'id' => $session->id,
                        'title' => $session->title,
                        'total_jp' => $session->total_jp,
                        'stats' => $pctService->forSession($session),
                    ]),
                    'participants' => $participants,
                ];
            });

        return [
            'activity' => $activity->only(['id', 'title']),
            'classes' => $classes,
            'canOpenSessions' => $user->hasRole('admin_bgtk')
                || CommitteeAccess::canViewAttendance($user, $activity->id)
                || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            'formulaNote' => 'Asumsi: persentase kehadiran = total JP sesi berstatus validated dibagi total JP seluruh sesi kelas.',
        ];
    }
}
