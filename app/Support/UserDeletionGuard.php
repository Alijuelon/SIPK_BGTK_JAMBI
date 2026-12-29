<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UserDeletionGuard
{
    /** @var array<int, array{table: string, column: string}> */
    private const BLOCKING_REFERENCES = [
        ['table' => 'activities', 'column' => 'created_by'],
        ['table' => 'activity_committees', 'column' => 'user_id'],
        ['table' => 'applications', 'column' => 'user_id'],
        ['table' => 'announcements', 'column' => 'author_id'],
        ['table' => 'assessments', 'column' => 'created_by'],
        ['table' => 'learning_materials', 'column' => 'uploaded_by'],
        ['table' => 'selection_proposals', 'column' => 'created_by'],
        ['table' => 'selection_approval_histories', 'column' => 'actor_id'],
        ['table' => 'graduation_results', 'column' => 'decided_by'],
        ['table' => 'evaluations_and_tasks', 'column' => 'user_id'],
        ['table' => 'assessment_audits', 'column' => 'actor_id'],
        ['table' => 'attendance_records', 'column' => 'user_id'],
        ['table' => 'attendance_audits', 'column' => 'actor_id'],
        ['table' => 'financial_claims', 'column' => 'user_id'],
        ['table' => 'financial_claim_histories', 'column' => 'actor_id'],
        ['table' => 'nominative_lists', 'column' => 'created_by'],
        ['table' => 'archive_bundles', 'column' => 'created_by'],
        ['table' => 'tte_documents', 'column' => 'user_id'],
        ['table' => 'tte_documents', 'column' => 'submitted_by'],
        ['table' => 'tte_documents', 'column' => 'signed_by'],
        ['table' => 'document_templates', 'column' => 'created_by'],
        ['table' => 'gtk_profiles', 'column' => 'user_id'],
    ];

    public static function assertDeletable(User $target, User $actor): void
    {
        abort_if($target->hasRole('super_admin'), 403, 'Akun Super Admin tidak dapat dihapus.');
        abort_if($target->id === $actor->id, 422, 'Anda tidak dapat menghapus akun sendiri.');

        foreach (self::BLOCKING_REFERENCES as $ref) {
            if (DB::table($ref['table'])->where($ref['column'], $target->id)->exists()) {
                abort(422, 'Akun tidak dapat dihapus permanen karena masih memiliki riwayat data atau aktivitas terkait. Nonaktifkan akun sebagai gantinya.');
            }
        }
    }
}
