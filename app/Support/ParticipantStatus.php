<?php

namespace App\Support;

/**
 * Daftar status pendaftaran/peserta yang dipakai lintas modul.
 *
 * Alur: draft → submitted → (under_review →) valid / needs_revision / rejected
 * → selected / waitlisted → confirmed → active_participant → passed / failed,
 * ditambah withdrawn. `needs_revision` adalah nama kanonik yang dipakai di
 * kode/data; PRD menyebutnya `revision` (lihat GAP_ANALYSIS). Status `replaced`
 * ("Diganti") adalah status tampilan untuk peserta `withdrawn` yang posisinya
 * sudah diisi peserta cadangan (histori `replacement_application_id`), tanpa
 * mengubah nilai kolom lama.
 */
final class ParticipantStatus
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const UNDER_REVIEW = 'under_review';

    public const NEEDS_REVISION = 'needs_revision';

    public const VALID = 'valid';

    public const REJECTED = 'rejected';

    public const SELECTED = 'selected';

    public const WAITLISTED = 'waitlisted';

    public const CONFIRMED = 'confirmed';

    public const ACTIVE_PARTICIPANT = 'active_participant';

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const WITHDRAWN = 'withdrawn';

    public const REPLACED = 'replaced';

    /** @var array<string, string> */
    public const LABELS = [
        self::DRAFT => 'Draf',
        self::SUBMITTED => 'Diajukan',
        self::UNDER_REVIEW => 'Sedang Diverifikasi',
        self::NEEDS_REVISION => 'Perlu Revisi',
        self::VALID => 'Valid',
        self::REJECTED => 'Ditolak',
        self::SELECTED => 'Calon Peserta (Ditetapkan)',
        self::WAITLISTED => 'Cadangan',
        self::CONFIRMED => 'Konfirmasi Hadir',
        self::ACTIVE_PARTICIPANT => 'Peserta Aktif',
        self::PASSED => 'Lulus',
        self::FAILED => 'Tidak Lulus',
        self::WITHDRAWN => 'Mundur',
        self::REPLACED => 'Diganti',
    ];

    /** @var array<int, string> */
    public const CAPACITY_STATUSES = [
        self::SELECTED,
        self::CONFIRMED,
        self::ACTIVE_PARTICIPANT,
    ];

    /** @var array<int, string> */
    public const REVIEW_STATUSES = [
        self::VALID,
        self::NEEDS_REVISION,
        self::REJECTED,
    ];

    /** @var array<int, string> status awal yang boleh diajukan peserta */
    public const EDITABLE_STATUSES = [
        self::DRAFT,
        self::NEEDS_REVISION,
    ];

    /** @var array<string, array<int, string>> */
    public const TRANSITIONS = [
        self::DRAFT => [self::SUBMITTED],
        self::SUBMITTED => [self::UNDER_REVIEW, self::VALID, self::NEEDS_REVISION, self::REJECTED],
        self::UNDER_REVIEW => [self::VALID, self::NEEDS_REVISION, self::REJECTED],
        self::NEEDS_REVISION => [self::SUBMITTED, self::UNDER_REVIEW, self::VALID, self::REJECTED],
        self::VALID => [self::SELECTED, self::WAITLISTED, self::CONFIRMED, self::REJECTED, self::NEEDS_REVISION, self::UNDER_REVIEW],
        self::SELECTED => [self::CONFIRMED, self::WAITLISTED, self::WITHDRAWN],
        self::WAITLISTED => [self::SELECTED, self::CONFIRMED, self::WITHDRAWN],
        self::CONFIRMED => [self::ACTIVE_PARTICIPANT, self::WITHDRAWN],
        self::ACTIVE_PARTICIPANT => [self::PASSED, self::FAILED, self::WITHDRAWN],
        self::PASSED => [],
        self::FAILED => [],
        self::REJECTED => [],
        self::WITHDRAWN => [],
        self::REPLACED => [],
    ];

    public static function label(?string $status): string
    {
        if ($status === null || $status === '') {
            return '-';
        }

        return self::LABELS[$status] ?? $status;
    }

    public static function canTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::SUBMITTED,
            self::UNDER_REVIEW,
            self::NEEDS_REVISION,
            self::VALID,
            self::REJECTED,
            self::SELECTED,
            self::WAITLISTED,
            self::CONFIRMED,
            self::ACTIVE_PARTICIPANT,
            self::WITHDRAWN,
            self::REPLACED,
            self::PASSED,
            self::FAILED,
        ];
    }

    public static function isCapacityStatus(string $status): bool
    {
        return in_array($status, self::CAPACITY_STATUSES, true);
    }
}
