<?php

namespace App\Http\Controllers;

use App\Models\ActivityClassMember;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Services\QrTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function screen(ClassSession $session, QrTokenService $qr): Response
    {
        $this->authorize('displayQr', $session);

        return Inertia::render('Attendance/Screen', [
            'session' => $session->only([
                'id', 'activity_id', 'activity_class_id', 'title', 'starts_at', 'ends_at',
                'total_jp', 'qr_interval_seconds', 'qr_open_before_minutes', 'qr_open_after_minutes',
            ]),
            'token' => $qr->token($session),
            'seconds' => $qr->interval($session),
            'secondsRemaining' => $qr->secondsRemaining($session),
            'presentCount' => AttendanceRecord::where('class_session_id', $session->id)
                ->whereIn('validation_status', ['pending', 'validated'])
                ->count(),
            'isOpen' => $qr->open($session),
        ]);
    }

    public function refreshToken(ClassSession $session, QrTokenService $qr): JsonResponse
    {
        $this->authorize('displayQr', $session);

        return response()->json([
            'token' => $qr->token($session),
            'seconds' => $qr->interval($session),
            'seconds_remaining' => $qr->secondsRemaining($session),
            'present_count' => AttendanceRecord::where('class_session_id', $session->id)
                ->whereIn('validation_status', ['pending', 'validated'])
                ->count(),
            'is_open' => $qr->open($session),
        ]);
    }

    public function scanPage(Request $request): Response
    {
        $request->validate(['activity_id' => ['nullable', 'integer']]);
        $userId = auth()->id();
        $mySessions = ClassSession::query()
            ->when($request->integer('activity_id') ?: null, fn ($q, $activityId) => $q->where('activity_id', $activityId))
            ->where(function ($q) use ($userId) {
                $q->whereIn('id', DB::table('class_session_participants')->where('user_id', $userId)->pluck('class_session_id'))
                    ->orWhereIn('activity_class_id', ActivityClassMember::where('user_id', $userId)->pluck('activity_class_id'));
            })
            ->where('ends_at', '>', now())
            ->with('activityClass:id,name')
            ->orderBy('starts_at')
            ->get(['id', 'activity_id', 'activity_class_id', 'title', 'starts_at', 'ends_at']);

        return Inertia::render('Attendance/Scan', [
            'sessions' => $mySessions,
        ]);
    }

    public function scan(Request $request, ClassSession $session, QrTokenService $qr): RedirectResponse
    {
        $request->validate(['token' => 'required|string|max:128']);
        $userId = auth()->id();

        $key = 'attendance:user:'.$userId;
        $ipKey = 'attendance:ip:'.$request->ip();
        $userLimit = (int) config('learning.attendance.rate_limit_user_per_minute', 10);
        $ipLimit = (int) config('learning.attendance.rate_limit_ip_per_minute', 30);

        abort_if(
            RateLimiter::tooManyAttempts($key, $userLimit) || RateLimiter::tooManyAttempts($ipKey, $ipLimit),
            429,
            'Terlalu banyak percobaan presensi. Silakan tunggu sebentar.',
        );
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 60);

        abort_if(now()->greaterThan($session->ends_at), 422, 'Sesi sudah berakhir. Presensi tidak dapat dilakukan.');
        abort_unless($qr->open($session), 422, 'Di luar waktu presensi.');
        abort_unless($qr->valid($session, $request->string('token')->toString()), 422, 'QR kedaluwarsa atau tidak valid.');

        $eligibleStatuses = ['selected', 'confirmed', 'active_participant'];
        $member = DB::table('class_session_participants')
            ->where('class_session_id', $session->id)
            ->where('user_id', $userId)
            ->first();

        $classMember = $session->activity_class_id
            ? ActivityClassMember::where('activity_class_id', $session->activity_class_id)
                ->where('user_id', $userId)
                ->with('application:id,status')
                ->first()
            : null;

        $app = Application::where('activity_id', $session->activity_id)
            ->where('user_id', $userId)
            ->first();

        $isMember = ($member && in_array($member->status, $eligibleStatuses, true))
            || ($classMember && in_array($classMember->application?->status, $eligibleStatuses, true));

        abort_unless($isMember, 403, 'Anda bukan peserta kelas pada sesi ini.');

        DB::transaction(function () use ($session, $member, $app, $request, $userId) {
            $existing = AttendanceRecord::where('class_session_id', $session->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            abort_if($existing !== null, 409, 'Presensi sudah tercatat.');

            $record = AttendanceRecord::create([
                'class_session_id' => $session->id,
                'user_id' => $userId,
                'checked_in_at' => now(),
                'source' => 'qr',
                'method' => 'qr_dynamic',
                'validation_status' => 'pending',
                'status' => 'present',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            if ($member) {
                $update = ['checked_in_at' => now(), 'updated_at' => now()];
                if (in_array($member->status, ['selected', 'confirmed'], true)) {
                    $update['status'] = 'active_participant';
                }
                DB::table('class_session_participants')->where('id', $member->id)->update($update);
            } elseif ($app) {
                DB::table('class_session_participants')->insert([
                    'class_session_id' => $session->id,
                    'user_id' => $userId,
                    'application_id' => $app->id,
                    'status' => 'active_participant',
                    'checked_in_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($app && in_array($app->status, ['selected', 'confirmed'], true)) {
                $from = $app->status;
                $app->update(['status' => 'active_participant']);
                DB::table('participant_status_histories')->insert([
                    'application_id' => $app->id,
                    'from_status' => $from,
                    'to_status' => 'active_participant',
                    'actor_id' => $userId,
                    'note' => 'Pembaruan otomatis saat scan presensi QR sesi '.$session->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Never log raw token or qr_secret
            DB::table('audit_logs')->insert([
                'user_id' => $userId,
                'event' => 'attendance.qr_checked_in',
                'ip_address' => $request->ip(),
                'metadata' => json_encode([
                    'attendance_record_id' => $record->id,
                    'class_session_id' => $session->id,
                    'user_agent' => $request->userAgent(),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Presensi berhasil tercatat dan menunggu validasi fasilitator.');
    }

    public function history(Request $request): Response
    {
        $request->validate(['activity_id' => ['nullable', 'integer']]);
        $userId = auth()->id();

        $records = DB::table('attendance_records as ar')
            ->join('class_sessions as cs', 'cs.id', '=', 'ar.class_session_id')
            ->join('activities as act', 'act.id', '=', 'cs.activity_id')
            ->leftJoin('activity_classes as ac', 'ac.id', '=', 'cs.activity_class_id')
            ->where('ar.user_id', $userId)
            ->when($request->integer('activity_id') ?: null, fn ($q, $activityId) => $q->where('act.id', $activityId))
            ->orderByDesc('ar.checked_in_at')
            ->select(
                'ar.id', 'ar.class_session_id', 'ar.checked_in_at', 'ar.method',
                'ar.validation_status', 'ar.status', 'ar.manual_reason',
                'cs.title as session_title', 'cs.starts_at', 'cs.total_jp',
                'act.title as activity_title', 'ac.name as class_name',
            )
            ->get();

        return Inertia::render('Attendance/History', [
            'records' => $records,
        ]);
    }
}
