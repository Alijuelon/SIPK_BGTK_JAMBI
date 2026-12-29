<?php

namespace App\Http\Controllers;

use App\Support\CommitteeAccess;
use App\Support\RoleHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActiveRoleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string'],
        ]);

        $user = $request->user();
        $roles = $user->roles()->pluck('role')->all();
        abort_unless(in_array($validated['role'], $roles, true), 403, 'Peran tidak dimiliki.');
        abort_if($user->tipe_user === 'eksternal' && $validated['role'] !== 'fasilitator', 403, 'Akun eksternal hanya dapat menggunakan mode Fasilitator.');
        abort_if(
            $validated['role'] === 'fasilitator'
            && count($roles) > 1
            && ! CommitteeAccess::hasFacilitatorAssignment($user),
            403,
            'Mode Fasilitator belum tersedia karena belum ada penugasan mengajar.',
        );

        $request->session()->put('active_role', $validated['role']);
        $user->forceFill(['last_active_role' => $validated['role']])->save();

        return redirect()->to(RoleHome::forUser($user, $validated['role']));
    }
}
