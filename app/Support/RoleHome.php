<?php

namespace App\Support;

use App\Models\User;
use App\Support\CommitteeAccess;

class RoleHome
{
    /** @var array<string, string> */
    public const PATHS = [
        'super_admin' => '/super-admin',
        'admin_bgtk' => '/admin-bgtk',
        'pimpinan' => '/pimpinan',
        'panitia' => '/panitia',
        'fasilitator' => '/fasilitator',
        'arsiparis' => '/arsip',
        'peserta' => '/dashboard',
    ];

    public static function forRole(string $role): string
    {
        return self::PATHS[$role] ?? '/dashboard';
    }

    /** @var array<int, string> */
    private const PRIORITY = ['super_admin', 'admin_bgtk', 'pimpinan', 'panitia', 'fasilitator', 'arsiparis'];

    /**
     * @param  array<int, string>  $roles
     */
    public static function primaryRole(array $roles): ?string
    {
        foreach (self::PRIORITY as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return $roles[0] ?? null;
    }

    /**
     * @param  array<int, string>  $roles
     */
    public static function forRoles(array $roles, ?string $preferred = null, ?User $user = null): string
    {
        $role = $preferred !== null && in_array($preferred, $roles, true)
            ? $preferred
            : self::primaryRole($roles);

        if ($role === null) {
            return '/dashboard';
        }

        return self::forRole($role);
    }

    /**
     * Peran aktif terakhir yang tersimpan di database, bila masih dimiliki.
     *
     * @param  array<int, string>  $roles
     */
    public static function preferredRole(array $roles, ?string $lastActive, ?User $user = null): ?string
    {
        if ($user !== null && count($roles) > 1 && ! CommitteeAccess::hasFacilitatorAssignment($user)) {
            $roles = array_values(array_filter($roles, fn ($role) => $role !== 'fasilitator'));
        }

        if (is_string($lastActive) && $lastActive !== '' && in_array($lastActive, $roles, true)) {
            return $lastActive;
        }

        return self::primaryRole($roles);
    }

    public static function forUser(User $user, ?string $preferred = null): string
    {
        $roles = $user->roles()->pluck('role')->all();
        $role = $preferred !== null
            && in_array($preferred, $roles, true)
            && ! ($preferred === 'fasilitator' && count($roles) > 1 && ! CommitteeAccess::hasFacilitatorAssignment($user))
            ? $preferred
            : self::preferredRole($roles, $user->last_active_role, $user);

        return self::forRoles($roles, $role, $user);
    }
}
