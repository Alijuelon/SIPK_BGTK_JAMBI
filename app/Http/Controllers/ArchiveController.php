<?php

namespace App\Http\Controllers;

use App\Models\ArchiveBundle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ArchiveController
{
    public function index(): Response
    {
        $bundles = DB::table('archive_bundles')
            ->join('activities', 'activities.id', '=', 'archive_bundles.activity_id')
            ->leftJoin('users', 'users.id', '=', 'archive_bundles.created_by')
            ->leftJoin('users as verifiers', 'verifiers.id', '=', 'archive_bundles.verified_by')
            ->orderByDesc('archive_bundles.id')
            ->get([
                'archive_bundles.id',
                'archive_bundles.activity_id',
                'archive_bundles.document_number',
                'archive_bundles.archive_number',
                'archive_bundles.classification_code',
                'archive_bundles.verification_status',
                'archive_bundles.verification_note',
                'archive_bundles.verified_at',
                'archive_bundles.archived_at',
                'archive_bundles.checksum',
                'activities.code as activity_code',
                'activities.title as activity_title',
                'activities.status as activity_status',
                'users.name as created_by_name',
                'verifiers.name as verified_by_name',
            ]);

        return Inertia::render('Arsip/Index', [
            'bundles' => $bundles,
            'canVerify' => auth()->user()?->hasRole('arsiparis') ?? false,
        ]);
    }

    public function verify(Request $request, ArchiveBundle $bundle): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('arsiparis'), 403);

        $validated = $request->validate([
            'verification_status' => 'required|in:verified,revision',
            'verification_note' => 'nullable|required_if:verification_status,revision|string|max:1000',
        ]);

        $bundle->update([
            'verification_status' => $validated['verification_status'],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'verification_note' => $validated['verification_note'] ?? null,
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'event' => 'archive_bundle.verified',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'bundle_id' => $bundle->id,
                'activity_id' => $bundle->activity_id,
                'verification_status' => $validated['verification_status'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $validated['verification_status'] === 'verified'
                ? 'Bundel arsip diverifikasi.'
                : 'Bundel arsip dikembalikan untuk perbaikan.',
        ]);

        return back();
    }
}
