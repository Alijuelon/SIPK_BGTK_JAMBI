<?php

use Illuminate\Support\Facades\DB;

/**
 * Menyisipkan dokumen perencanaan wajib (KAK/TOR/RAB) untuk kegiatan uji
 * agar dapat diajukan sesuai aturan A2.
 */
function seedActivityPlanningDocuments(int $activityId): void
{
    foreach (['kak', 'tor', 'rab'] as $category) {
        $exists = DB::table('activity_documents')
            ->where('activity_id', $activityId)
            ->where('category', $category)
            ->exists();

        if ($exists) {
            continue;
        }

        DB::table('activity_documents')->insert([
            'activity_id' => $activityId,
            'category' => $category,
            'title' => strtoupper($category).' Uji',
            'notes' => 'Dokumen uji',
            'path' => 'activity-documents/'.$activityId.'/'.$category.'.pdf',
            'original_name' => strtoupper($category).'.pdf',
            'mime' => 'application/pdf',
            'size' => 0,
            'sha256' => hash('sha256', $activityId.'-'.$category),
            'uploaded_by' => null,
            ...($category === 'kak' ? [
                'review_status' => 'approved',
                'reviewed_by' => DB::table('activity_committees')->where('activity_id', $activityId)->where('position', 'pj')->value('user_id'),
                'reviewed_at' => now(),
            ] : []),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
