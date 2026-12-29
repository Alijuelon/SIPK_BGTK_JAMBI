<?php

namespace App\Support;

use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CommitteeAccess
{
    public static function position(User $user, int $activityId): ?string
    {
        $pos = DB::table('activity_committees')
            ->where('activity_id', $activityId)
            ->where('user_id', $user->id)
            ->value('position');

        return $pos !== null ? strtolower((string) $pos) : null;
    }

    /**
     * Pengelolaan peserta: Ketua penuh; Anggota terbatas (verifikasi berkas &
     * lihat daftar/kelas/sesi); PJ hanya lihat; Keuangan tidak boleh.
     */
    public static function canViewParticipants(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'anggota']);
    }

    public static function canReviewApplications(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua', 'anggota']);
    }

    public static function canManageParticipants(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua']);
    }

    /**
     * Pembelajaran, kelas, sesi, bank soal, tugas, penilaian, dan RTL:
     * panitia hanya memantau; pengelolaannya oleh fasilitator.
     */
    public static function canViewLearning(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'anggota']);
    }

    public static function canManageClasses(User $user, int $activityId): bool
    {
        return self::isActivityFacilitator($user, $activityId);
    }

    public static function canManageLearning(User $user, int $activityId): bool
    {
        return self::isActivityFacilitator($user, $activityId);
    }

    /** Undangan kegiatan tetap menjadi kewenangan Ketua & Anggota panitia. */
    public static function canManageInvitations(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua', 'anggota']);
    }

    /**
     * Presensi & dokumentasi: Ketua & Anggota penuh; PJ hanya lihat;
     * Keuangan tidak boleh.
     */
    public static function canViewAttendance(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'anggota']);
    }

    public static function canManageAttendance(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua', 'anggota']);
    }

    public static function canDisplayQr(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'anggota']);
    }

    /**
     * Dokumen & operasional kegiatan: PJ, Ketua, Anggota, dan Keuangan dapat
     * melihat; Ketua & Anggota mengelola; Keuangan hanya dokumen SPJ.
     */
    public static function canViewOperations(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'anggota', 'keuangan']);
    }

    public static function canManageOperations(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua', 'anggota']);
    }

    public static function canManageFinanceDocuments(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['keuangan']);
    }

    public static function canReviewDocuments(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'keuangan']);
    }

    /** Pengesahan notula/berita acara hanya oleh PJ. */
    public static function canSignMinute(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj']);
    }

    /** Surat resmi dan rencana program hanya PJ & Ketua. */
    public static function canManageLetters(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua']);
    }

    /**
     * Keuangan: Keuangan penuh; PJ & Ketua hanya lihat/pantau;
     * Anggota tidak boleh.
     */
    public static function canViewFinance(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj', 'ketua', 'keuangan']);
    }

    public static function canManageFinance(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['keuangan']);
    }

    /**
     * Kelulusan & laporan: penetapan kelulusan oleh Ketua; finalisasi,
     * buka kembali, dan persetujuan internal laporan akhir oleh PJ.
     */
    public static function canDecideGraduation(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua']);
    }

    public static function canFinalizeGraduation(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj']);
    }

    public static function canApproveInternal(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['pj']);
    }

    public static function canSubmitFinalReport(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['ketua']);
    }

    public static function canAssistFinalReport(User $user, int $activityId): bool
    {
        return self::hasAnyPosition($user, $activityId, ['anggota']);
    }

    public static function isCommitteeMember(User $user, int $activityId): bool
    {
        return self::position($user, $activityId) !== null;
    }

    /**
     * @param  array<int, string>  $positions
     */
    public static function hasAnyPosition(User $user, int $activityId, array $positions): bool
    {
        return in_array(self::position($user, $activityId), $positions, true);
    }

    public static function isSessionFacilitator(User $user, ClassSession $session): bool
    {
        return self::isSessionFacilitatorId($user, (int) $session->id, $session->facilitator_id);
    }

    public static function isSessionFacilitatorId(User $user, int $classSessionId, ?string $facilitatorId = null): bool
    {
        if ($facilitatorId !== null && (string) $facilitatorId === (string) $user->id) {
            return true;
        }

        return DB::table('session_facilitators')
            ->where('class_session_id', $classSessionId)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function isClassFacilitator(User $user, int $activityClassId): bool
    {
        return DB::table('class_sessions as cs')
            ->where('cs.activity_class_id', $activityClassId)
            ->where(function ($q) use ($user) {
                $q->where('cs.facilitator_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'cs.id')
                            ->where('sf.user_id', $user->id);
                    });
            })
            ->exists();
    }

    public static function isActivityFacilitator(User $user, int $activityId): bool
    {
        return DB::table('class_sessions as cs')
            ->where('cs.activity_id', $activityId)
            ->where(function ($q) use ($user) {
                $q->where('cs.facilitator_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'cs.id')
                            ->where('sf.user_id', $user->id);
                    });
            })
            ->exists();
    }

    public static function hasFacilitatorAssignment(User $user): bool
    {
        return DB::table('class_sessions as cs')
            ->where(function ($q) use ($user) {
                $q->where('cs.facilitator_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'cs.id')
                            ->where('sf.user_id', $user->id);
                    });
            })
            ->exists();
    }

    /** @return list<int> */
    public static function facilitatorClassIds(User $user, int $activityId): array
    {
        $ids = DB::table('class_sessions as cs')
            ->where('cs.activity_id', $activityId)
            ->whereNotNull('cs.activity_class_id')
            ->where(function ($q) use ($user) {
                $q->where('cs.facilitator_id', $user->id)
                    ->orWhereExists(function ($sub) use ($user) {
                        $sub->selectRaw('1')
                            ->from('session_facilitators as sf')
                            ->whereColumn('sf.class_session_id', 'cs.id')
                            ->where('sf.user_id', $user->id);
                    });
            })
            ->distinct()
            ->pluck('cs.activity_class_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values($ids);
    }

    /**
     * @param  array<int, string>  $allowedStatuses
     */
    public static function participantClassId(User $user, int $activityId, array $allowedStatuses = ['active_participant']): ?int
    {
        $hasApp = DB::table('applications')
            ->where('activity_id', $activityId)
            ->where('user_id', $user->id)
            ->whereIn('status', $allowedStatuses)
            ->exists();

        if (! $hasApp) {
            return null;
        }

        $classId = DB::table('activity_class_members')
            ->where('activity_id', $activityId)
            ->where('user_id', $user->id)
            ->value('activity_class_id');

        return $classId !== null ? (int) $classId : null;
    }

    public static function isActiveParticipant(User $user, int $activityId, ?int $activityClassId = null): bool
    {
        $hasApp = DB::table('applications')
            ->where('activity_id', $activityId)
            ->where('user_id', $user->id)
            ->where('status', 'active_participant')
            ->exists();

        if (! $hasApp) {
            return false;
        }

        if ($activityClassId === null) {
            return true;
        }

        return DB::table('activity_class_members')
            ->where('activity_class_id', $activityClassId)
            ->where('user_id', $user->id)
            ->exists();
    }
}
