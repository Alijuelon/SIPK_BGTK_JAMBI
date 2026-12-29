<?php

namespace App\Http\Controllers;

use App\Support\RoleHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordChangeController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/ChangePassword', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'forced' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $before = ['must_change_password' => (bool) $user->must_change_password];

        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
        ])->save();

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'auth.password_changed',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'before_values' => json_encode($before),
            'after_values' => json_encode(['must_change_password' => false]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roles = $user->roles()->pluck('role')->all();
        $active = RoleHome::preferredRole($roles, $user->last_active_role, $user);

        if ($active !== null) {
            $request->session()->put('active_role', $active);
        }

        return redirect()->to(RoleHome::forRoles($roles, $active, $user))->with('status', 'Kata sandi berhasil diperbarui.');
    }
}
