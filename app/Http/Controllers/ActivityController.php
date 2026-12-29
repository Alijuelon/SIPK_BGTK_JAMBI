<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function index(Request $request, ActivityService $service): Response
    {
        /** @var User $user */
        $user = $request->user();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'type' => trim((string) $request->query('type', '')),
            'mode' => trim((string) $request->query('mode', '')),
            'level' => trim((string) $request->query('level', '')),
            'region' => trim((string) $request->query('region', '')),
            'gtk_type' => trim((string) $request->query('gtk_type', '')),
            'registration_mode' => trim((string) $request->query('registration_mode', '')),
        ];

        $paginator = $service->paginate($user, $filters);

        return Inertia::render('AdminBgtk/Activities', [
            'activities' => $paginator->items(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'filters' => $filters,
            'statuses' => [...ActivityService::STATUSES, 'returned'],
            'filterOptions' => $service->filterOptions(),
        ]);
    }

    public function create(ActivityService $service): Response
    {
        return Inertia::render('AdminBgtk/ActivityForm', [
            'activity' => null,
            'options' => $service->formOptions(),
        ]);
    }

    public function show(Request $request, Activity $activity, ActivityService $service): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('AdminBgtk/ActivityDetail', $service->detailPayload($activity, $user));
    }

    public function edit(Request $request, Activity $activity, ActivityService $service): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('AdminBgtk/ActivityForm', [
            'activity' => $service->editPayload($activity, $user),
            'options' => $service->formOptions(),
        ]);
    }

    public function store(Request $request, ActivityService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $service->create($request->except(['_method', '_token']), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan draf tersimpan.']);

        return redirect('/admin-bgtk/activities');
    }

    public function update(Request $request, Activity $activity, ActivityService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $service->update($activity, $request->except(['_method', '_token']), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan diperbarui.']);

        return redirect('/admin-bgtk/activities');
    }

    public function destroy(Request $request, Activity $activity, ActivityService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $service->delete($activity, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan draf dihapus.']);

        return redirect('/admin-bgtk/activities');
    }

    public function submit(Request $request, Activity $activity, ActivityService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $service->submit($activity, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kegiatan diajukan ke Kasubbag untuk persetujuan.']);

        return back();
    }

    public function assignFacilitator(Request $request, int $activity): RedirectResponse
    {
        $validated = $request->validate([
            'class_session_id' => ['required', 'exists:class_sessions,id'],
            'user_id' => ['required', 'exists:users,id'],
        ]);

        abort_unless(DB::table('activities')->where('id', $activity)->exists(), 404);
        abort_unless(DB::table('class_sessions')->where('id', $validated['class_session_id'])->where('activity_id', $activity)->exists(), 404);
        abort_unless(
            DB::table('user_roles')->where('user_id', $validated['user_id'])->where('role', 'fasilitator')->exists(),
            422,
            'Pengguna harus memiliki peran Fasilitator.'
        );

        DB::table('session_facilitators')->updateOrInsert(
            ['class_session_id' => $validated['class_session_id'], 'user_id' => $validated['user_id']],
            ['created_at' => now(), 'updated_at' => now()],
        );

        return back();
    }
}
