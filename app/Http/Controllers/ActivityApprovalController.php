<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityApprovalHistory;
use App\Models\Application;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Services\ActivityApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActivityApprovalController extends Controller
{
    public function index(Request $r): Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($r->user()), 403);

        $q = Activity::query()
            ->with('creator:id,name,email')
            ->when(
                $r->query('status', 'pending_approval') === 'history',
                fn ($q) => $q->whereIn('approval_status', ['approved', 'draft']),
                fn ($q) => $q->where('approval_status', 'pending_approval'),
            )
            ->when(is_string($r->query('q')) && $r->query('q') !== '', function ($q) use ($r) {
                $term = '%'.((string) $r->query('q')).'%';
                $q->where('title', 'like', $term);
            });

        return Inertia::render('AdminBgtk/ActivityApproval', [
            'activities' => $q->latest()->get(),
            'filter' => $r->query('status', 'pending_approval'),
        ]);
    }

    public function show(Activity $activity): Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);

        return Inertia::render('AdminBgtk/ActivityReview', [
            'activity' => $activity->load('committees.user:id,name,email'),
            'history' => $activity->hasMany(ActivityApprovalHistory::class)->latest()->get(),
        ]);
    }

    public function approve(Request $r, Activity $activity, ActivityApprovalService $service): RedirectResponse
    {
        $this->authorize('approve', $activity);
        $r->validate(['passphrase' => ['required', 'string', 'min:6']]);

        /** @var User $actor */
        $actor = $r->user();
        $service->approve($activity, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan disetujui dan dibuka untuk pendaftaran.']);

        return back();
    }

    public function return(Request $r, Activity $activity, ActivityApprovalService $service): RedirectResponse
    {
        $this->authorize('approve', $activity);
        $validated = $r->validate(['note' => ['required', 'string', 'max:2000']]);

        /** @var User $actor */
        $actor = $r->user();
        $service->returnActivity($activity, $actor, $validated['note']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan dikembalikan ke Admin BGTK.']);

        return back();
    }

    public function approveSelection(Request $r, int $proposal): RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $r->validate(['passphrase' => 'required|string|min:6']);

        DB::transaction(function () use ($proposal) {
            $prop = DB::table('selection_proposals')->where('id', $proposal)->lockForUpdate()->firstOrFail();
            abort_unless($prop->status === 'pending_approval' && $prop->commitment_status === 'committed', 409, 'Komitmen keuangan belum tercatat.');
            abort_if($prop->created_by === auth()->id(), 403);

            $plh = false;
            DB::table('selection_proposals')->where('id', $proposal)->update(['status' => 'approved', 'updated_at' => now()]);

            $items = DB::table('selection_items')->where('proposal_id', $proposal)->get();
            foreach ($items as $item) {
                $app = Application::whereKey($item->application_id)->lockForUpdate()->first();
                if (! $app) {
                    continue;
                }
                $from = $app->status;
                $app->update(['status' => $item->list_type]);
                DB::table('participant_status_histories')->insert([
                    'application_id' => $app->id,
                    'from_status' => $from,
                    'to_status' => $item->list_type,
                    'actor_id' => auth()->id(),
                    'note' => 'Disetujui pada usulan penetapan #'.$proposal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('selection_approval_histories')->insert([
                'proposal_id' => $proposal,
                'actor_id' => auth()->id(),
                'action' => 'approved',
                'note' => null,
                'acted_as_plh' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'selection_proposal.approved',
                'ip_address' => request()->ip(),
                'metadata' => json_encode(['proposal_id' => $proposal, 'acted_as_plh' => false]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back();
    }

    public function returnSelection(Request $r, int $proposal): RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $r->validate(['note' => 'required|string|max:2000']);

        DB::transaction(function () use ($proposal, $v) {
            $prop = DB::table('selection_proposals')->where('id', $proposal)->lockForUpdate()->firstOrFail();
            abort_unless($prop->status === 'pending_approval', 409);

            $plh = false;
            DB::table('selection_proposals')->where('id', $proposal)->update(['status' => 'returned', 'note' => $v['note'], 'updated_at' => now()]);
            DB::table('selection_approval_histories')->insert([
                'proposal_id' => $proposal,
                'actor_id' => auth()->id(),
                'action' => 'returned',
                'note' => $v['note'],
                'acted_as_plh' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back();
    }
}
