<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\SystemSettingService;
use App\Support\PanitiaPosition;
use App\Support\UserDeletionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SuperAdminAccountController extends Controller
{
    /** @return array<int, string> */
    /**
     * @param  array<string, mixed>  $data
     */
    private function assertTipeUser(?string $tipe, array $roles): void
    {
        if ($tipe === 'eksternal' && $roles !== ['fasilitator']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'roles' => 'Akun fasilitator eksternal hanya boleh memiliki peran Fasilitator.',
            ]);
        }
    }

    private function assignableRoles(): array
    {
        return array_values(array_diff(
            (array) config('sipk.roles', []),
            ['super_admin'],
            (array) config('sipk.pending_roles', []),
        ));
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $actor, string $event, array $metadata = [], ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode($metadata),
            'before_values' => $before ? json_encode($before) : null,
            'after_values' => $after ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function temporaryPassword(): string
    {
        return Str::password(16, letters: true, numbers: true, symbols: false);
    }

    public function accounts(Request $request): Response
    {
        $filters = [
            'role' => trim((string) $request->query('role', '')),
            'status' => trim((string) $request->query('status', '')),
            'q' => trim((string) $request->query('q', '')),
        ];

        $assignableRoles = $this->assignableRoles();

        $users = User::whereDoesntHave('roles', fn ($query) => $query->where('role', 'super_admin'))
            ->when(
                $filters['role'] !== '' && in_array($filters['role'], $assignableRoles, true),
                fn ($query) => $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('role', $filters['role']))
            )
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->with('roles')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active', 'must_change_password', 'tipe_user', 'two_factor_confirmed_at', 'invited_at']);

        $positions = DB::table('activity_committees')
            ->whereIn('user_id', $users->pluck('id')->all())
            ->get(['user_id', 'position'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('position')
                ->map(fn ($position) => strtolower((string) $position))
                ->filter(fn ($position) => in_array($position, PanitiaPosition::POSITIONS, true))
                ->unique()
                ->values()
                ->all());

        return Inertia::render('SuperAdmin/Accounts', [
            'users' => $users
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'is_active' => (bool) $u->is_active,
                    'tipe_user' => $u->tipe_user,
                    'must_change_password' => (bool) $u->must_change_password,
                    'two_factor_enabled' => $u->two_factor_confirmed_at !== null,
                    'invited_at' => $u->invited_at,
                    'roles' => $u->roles->pluck('role')->values()->all(),
                    'positions' => $positions->get($u->id, []),
                ]),
            'availableRoles' => $assignableRoles,
            'filters' => $filters,
            'passwordMin' => max(8, (int) SystemSettingService::get('password_min', 12)),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->assignableRoles())],
            'tipe_user' => ['nullable', Rule::in(['internal', 'eksternal'])],
        ]);

        $roles = array_values(array_unique($validated['roles']));
        $requestedTipe = $validated['tipe_user'] ?? null;
        $this->assertTipeUser($requestedTipe, $roles);
        $tipe = $roles === ['fasilitator'] ? ($requestedTipe ?? 'internal') : null;

        $password = $this->temporaryPassword();
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => true,
            'invited_at' => now(),
            'invited_by' => $request->user()->id,
            'tipe_user' => $tipe,
        ]);

        foreach ($roles as $role) {
            $user->roles()->create(['role' => $role]);
        }

        $this->audit($request->user(), 'admin_account.created', [
            'user_id' => $user->id,
            'roles' => $roles,
            'tipe_user' => $tipe,
        ], null, ['id' => $user->id, 'email' => $user->email, 'roles' => $roles, 'tipe_user' => $tipe]);

        return back()
            ->with('status', 'Akun operasional dibuat. Serahkan kata sandi sementara kepada pengguna.')
            ->with('generated_password', ['email' => $user->email, 'password' => $password]);
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('super_admin'), 403);
        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->assignableRoles())],
            'tipe_user' => ['nullable', Rule::in(['internal', 'eksternal'])],
        ]);

        $beforeRoles = $user->roles()->pluck('role')->all();
        $before = ['roles' => $beforeRoles, 'tipe_user' => $user->tipe_user];
        $roles = array_values(array_unique($validated['roles']));
        $requestedTipe = $validated['tipe_user'] ?? null;
        if ($user->tipe_user === 'eksternal' && $roles !== ['fasilitator']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'roles' => 'Akun fasilitator eksternal terkunci pada peran Fasilitator.',
            ]);
        }
        $this->assertTipeUser($requestedTipe, $roles);
        $tipe = $roles === ['fasilitator']
            ? ($requestedTipe ?? $user->tipe_user ?? 'internal')
            : null;

        $user->roles()->whereNotIn('role', $roles)->delete();
        foreach ($roles as $role) {
            $user->roles()->firstOrCreate(['role' => $role]);
        }
        $user->forceFill(['tipe_user' => $tipe])->save();

        $this->audit($request->user(), 'admin_account.roles_updated', ['user_id' => $user->id], $before, ['roles' => $roles, 'tipe_user' => $tipe]);

        return back()->with('status', 'Peran akun diperbarui.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('super_admin'), 403);
        $min = max(8, (int) SystemSettingService::get('password_min', 12));
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:'.$min, 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => true,
            'invited_at' => now(),
            'invited_by' => $request->user()->id,
        ]);

        $this->audit($request->user(), 'admin_account.password_reset', ['user_id' => $user->id, 'email' => $user->email]);

        return back()->with('status', 'Kata sandi baru disimpan. Pengguna wajib menggantinya saat login.');
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('super_admin'), 403);
        abort_if($user->id === $request->user()->id, 422, 'Anda tidak dapat menonaktifkan akun sendiri.');
        $before = ['is_active' => (bool) $user->is_active];
        $user->update(['is_active' => ! $user->is_active]);
        $this->audit($request->user(), 'admin_account.toggled', ['user_id' => $user->id], $before, ['is_active' => (bool) $user->is_active]);

        return back()->with('status', $user->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function destroyAccount(Request $request, User $user): RedirectResponse
    {
        UserDeletionGuard::assertDeletable($user, $request->user());

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles()->pluck('role')->all(),
        ];

        $user->delete();

        $this->audit($request->user(), 'admin_account.deleted', ['email' => $before['email']], $before, null);

        return back()->with('status', 'Akun pengguna dihapus permanen.');
    }
}
