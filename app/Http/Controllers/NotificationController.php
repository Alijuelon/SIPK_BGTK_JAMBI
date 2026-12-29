<?php

namespace App\Http\Controllers;

use App\Support\InAppNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeRole = $user->resolveActiveRole($request->session()->get('active_role'));

        return Inertia::render('Notifications/Index', [
            'notifications' => InAppNotifications::query($user, $activeRole)
                ->latest('id')
                ->limit(100)
                ->get(['id', 'activity_id', 'type', 'title', 'body', 'read_at', 'created_at']),
            'unreadCount' => InAppNotifications::query($user, $activeRole)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function read(Request $request, int $notification): RedirectResponse
    {
        $user = $request->user();
        $activeRole = $user->resolveActiveRole($request->session()->get('active_role'));

        InAppNotifications::query($user, $activeRole)
            ->where('id', $notification)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $user = $request->user();
        $activeRole = $user->resolveActiveRole($request->session()->get('active_role'));

        InAppNotifications::query($user, $activeRole)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }
}
