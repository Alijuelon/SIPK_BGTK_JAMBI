<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\User;
use App\Services\FinanceDummyDataService;
use App\Services\PanitiaDummyDataService;
use App\Services\PersonalDummyDataService;
use App\Support\CommitteeAccess;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Tombol data dummy per menu untuk peran selain panitia (lingkungan lokal saja). */
class DummyDataController
{
    public function store(Request $request, string $role, string $menu, PersonalDummyDataService $dummy): RedirectResponse
    {
        abort_unless(FinanceDummyDataService::available(), 404);
        $label = PersonalDummyDataService::MENUS[$role][$menu] ?? null;
        abort_if($label === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole($role), 403);

        return $this->run($request, $label, ['role' => $role, 'menu' => $menu],
            fn () => $dummy->fill($request, $user, $role, $menu));
    }

    public function storeClass(Request $request, Activity $activity, ActivityClass $class, PanitiaDummyDataService $dummy): RedirectResponse
    {
        abort_unless(FinanceDummyDataService::available(), 404);
        abort_unless((int) $class->activity_id === (int) $activity->id, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless(CommitteeAccess::isClassFacilitator($user, $class->id), 403);

        $menus = PanitiaDummyDataService::CLASS_MENUS;
        $menu = (string) $request->validate(['menu' => ['required', Rule::in(array_keys($menus))]])['menu'];

        return $this->run($request, $menus[$menu], ['role' => 'fasilitator', 'menu' => $menu, 'activity_id' => $activity->id],
            function () use ($activity, $class, $user, $menu, $dummy) {
                $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
                if (! PanitiaDummyDataService::fillable($locked, 'fasilitator')) {
                    throw ValidationException::withMessages(['dummy' => 'Kegiatan sudah selesai atau kelulusannya sudah final, sehingga data dummy tidak dapat ditambahkan.']);
                }
                $dummy->fillClassMenu($locked, $class, $user, $menu);
            });
    }

    /** @param array<string, mixed> $context */
    private function run(Request $request, string $label, array $context, Closure $fill): RedirectResponse
    {
        DB::transaction(function () use ($request, $context, $fill) {
            $fill();
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'dummy.filled',
                'ip_address' => $request->ip(),
                'metadata' => json_encode($context),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Data dummy {$label} sudah diisi."]);

        return back();
    }
}
