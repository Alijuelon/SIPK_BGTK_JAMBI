<?php

namespace App\Http\Responses;

use App\Support\RoleHome;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();
        $roles = $user?->roles()->pluck('role')->all() ?? [];
        $active = RoleHome::preferredRole($roles, $user?->last_active_role, $user);

        if ($active !== null) {
            $request->session()->put('active_role', $active);
            $user?->forceFill(['last_active_role' => $active])->save();
        }

        if ($user?->must_change_password) {
            return redirect()->route('password.change');
        }

        return redirect()->to(RoleHome::forRoles($roles, $active, $user));
    }
}
