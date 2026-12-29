<?php

use App\Models\Activity;
use App\Models\User;
use App\Support\PanitiaWorkspace;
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

/**
 * Kegiatan draf dengan susunan panitia lengkap, 4 akun peserta, dan 1 fasilitator.
 *
 * @return array{Activity, array<string, User>}
 */
function dummyFinanceActivity(array $attributes = []): array
{
    $activity = Activity::factory()->create([
        'status' => 'draft', 'approval_status' => 'draft', 'mode' => 'Luring', 'quota' => 30, ...$attributes,
    ]);
    $team = [];
    foreach (['pj', 'ketua', 'anggota', 'keuangan'] as $position) {
        $team[$position] = User::factory()->create(['is_active' => true]);
        $team[$position]->roles()->create(['role' => 'panitia']);
        $activity->committees()->create(['user_id' => $team[$position]->id, 'position' => $position]);
    }
    foreach ([...array_fill(0, 4, 'peserta'), 'fasilitator'] as $role) {
        User::factory()->create(['is_active' => true])->roles()->create(['role' => $role]);
    }

    return [$activity, $team];
}

/** Isi semua menu satu posisi berurutan, termasuk verifikasi nominatif milik Keuangan. */
function fillPanitiaMenus(Activity $activity, User $user, string $position): void
{
    foreach (array_column(PanitiaWorkspace::menus($position), 'key') as $menu) {
        $list = DB::table('nominative_lists')->where('activity_id', $activity->id)->first();
        if ($menu === 'pencairan' && $list->status === 'draft') {
            test()->actingAs($user)->patch("/kegiatan/{$activity->id}/keuangan/nominatif/{$list->id}", ['status' => 'verified'])->assertRedirect()->assertSessionHasNoErrors();
        }
        test()->actingAs($user)->post("/panitia/kegiatan/{$activity->id}/data-dummy", ['menu' => $menu])->assertRedirect()->assertSessionHasNoErrors();
    }
}
