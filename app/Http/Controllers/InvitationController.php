<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    private function authorizeInvites(Request $request, Activity $activity): void
    {
        $user = $request->user();
        $allowed = $user->hasRole('admin_bgtk') || CommitteeAccess::canManageInvitations($user, $activity->id);
        abort_unless($allowed, 403);
    }

    public function index(Request $request, Activity $activity): Response
    {
        $this->authorizeInvites($request, $activity);

        return Inertia::render('Panitia/Invitations', [
            'activity' => $activity->only(['id', 'title', 'registration_mode', 'quota', 'status']),
            'invitations' => DB::table('activity_invitations')
                ->where('activity_id', $activity->id)
                ->orderByDesc('id')
                ->get(),
            'invitedCount' => (int) DB::table('activity_invitations')
                ->where('activity_id', $activity->id)
                ->whereIn('status', ['invited', 'used'])
                ->sum('quota'),
        ]);
    }

    public function store(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorizeInvites($request, $activity);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'identifier' => ['nullable', 'string', 'max:100'],
            'institution' => ['nullable', 'string', 'max:255'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $isQuotaRow = empty($validated['email']) && empty($validated['identifier']);
        $quota = $isQuotaRow ? (int) ($validated['quota'] ?? 1) : 1;
        if ($isQuotaRow) {
            $validated['identifier'] = 'KUOTA-DINAS';
        }

        $existing = DB::table('activity_invitations')
            ->where('activity_id', $activity->id)
            ->when(! empty($validated['email']), fn ($q) => $q->whereRaw('LOWER(email) = ?', [strtolower((string) $validated['email'])]))
            ->when(! empty($validated['identifier']) && $validated['identifier'] !== 'KUOTA-DINAS', fn ($q) => $q->where('identifier', $validated['identifier']))
            ->count();

        $invitedCount = (int) DB::table('activity_invitations')
            ->where('activity_id', $activity->id)
            ->whereIn('status', ['invited', 'used'])
            ->sum('quota');

        abort_if($invitedCount + $quota > (int) $activity->quota, 422, 'Jumlah undangan melebihi kuota kegiatan.');

        DB::transaction(function () use ($request, $activity, $validated, $existing, $quota) {
            abort_if(! empty($validated['email']) && $existing > 0, 422, 'Email tersebut sudah terdaftar sebagai undangan.');

            $userId = ! empty($validated['email'])
                ? DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower((string) $validated['email'])])->value('id')
                : null;

            DB::table('activity_invitations')->insert([
                'activity_id' => $activity->id,
                'name' => $validated['name'],
                'email' => isset($validated['email']) ? strtolower((string) $validated['email']) : null,
                'identifier' => $validated['identifier'] ?? null,
                'institution' => $validated['institution'] ?? null,
                'quota' => $quota,
                'used_count' => 0,
                'user_id' => $userId,
                'status' => 'invited',
                'created_by' => $request->user()?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_invitation.created',
                'ip_address' => $request->ip(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'email' => $validated['email'] ?? null,
                    'identifier' => $validated['identifier'] ?? null,
                    'quota' => $quota,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Undangan peserta ditambahkan.']);

        return back();
    }

    public function destroy(Request $request, Activity $activity, int $invitation): RedirectResponse
    {
        $this->authorizeInvites($request, $activity);

        $row = DB::table('activity_invitations')->where('id', $invitation)->where('activity_id', $activity->id)->firstOrFail();
        abort_if($row->status === 'used', 422, 'Undangan sudah digunakan dan tidak dapat dihapus.');

        DB::table('activity_invitations')->where('id', $invitation)->delete();

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_invitation.deleted',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'invitation_id' => $invitation]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Undangan dihapus.']);

        return back();
    }
}
