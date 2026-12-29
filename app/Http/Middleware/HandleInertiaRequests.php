<?php

namespace App\Http\Middleware;

use App\Services\FinanceDummyDataService;
use App\Support\CommitteeAccess;
use App\Support\InAppNotifications;
use App\Support\PanitiaPosition;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $roles = $user?->roleNames() ?? [];
        $hasFacilitatorAssignment = $user !== null && CommitteeAccess::hasFacilitatorAssignment($user);
        $activeRole = $user?->resolveActiveRole($request->session()->get('active_role'), $roles);
        if (
            $activeRole === 'fasilitator'
            && count($roles) > 1
            && ! $hasFacilitatorAssignment
        ) {
            $activeRole = collect($roles)->first(fn ($role) => $role !== 'fasilitator');
        }

        $panitiaPositions = $user !== null && in_array('panitia', $roles, true)
            ? PanitiaPosition::positions($user)
            : [];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email', 'leadership_position', 'is_active', 'must_change_password', 'otp_verified_at', 'gtk_check_verified_at', 'last_active_role']),
                'roles' => $roles,
                'active_role' => $activeRole,
                'panitia_position' => $panitiaPositions[0] ?? null,
                'panitia_positions' => $panitiaPositions,
                'has_facilitator_assignment' => $hasFacilitatorAssignment,
            ],
            'onboarding' => $user ? [
                'needs_otp' => is_null($user->otp_verified_at),
                'needs_gtk_check' => is_null($user->gtk_check_verified_at),
            ] : ['needs_otp' => false, 'needs_gtk_check' => false],
            'notifications' => $user ? [
                'unread_count' => InAppNotifications::query($user, $activeRole)
                    ->whereNull('read_at')
                    ->count(),
                'items' => InAppNotifications::query($user, $activeRole)
                    ->latest('id')
                    ->limit(5)
                    ->get(['id', 'activity_id', 'type', 'title', 'body', 'read_at', 'created_at']),
            ] : ['unread_count' => 0, 'items' => []],
            'sidebarOpen' => $request->cookie('sidebar_state', 'true') === 'true',
            'panitiaContext' => fn () => $request->attributes->get('panitiaContext'),
            'dummyEnabled' => FinanceDummyDataService::available(),
            'flash' => [
                'status' => $request->session()->get('status'),
                'generated_password' => $request->session()->get('generated_password'),
            ],
        ];
    }
}
