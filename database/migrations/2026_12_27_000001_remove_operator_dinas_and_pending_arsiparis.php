<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus peran operator_dinas beserta fitur pendaftaran kolektif, dan
 * nonaktifkan sementara peran arsiparis (fitur ditunda) dari akun yang ada.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const REMOVED_ROLES = ['operator_dinas'];

    /** @var array<int, string> */
    private const PENDING_ROLES = ['arsiparis'];

    /** @var array<int, string> */
    private const REMOVED_ACCOUNTS = ['operator.dinas@sipk.test', 'arsiparis@sipk.test'];

    public function up(): void
    {
        $roles = array_merge(self::REMOVED_ROLES, self::PENDING_ROLES);

        DB::table('user_roles')->whereIn('role', $roles)->delete();
        if (Schema::hasTable('roles')) {
            DB::table('roles')->whereIn('role', self::REMOVED_ROLES)->delete();
        }
        if (Schema::hasColumn('users', 'last_active_role')) {
            DB::table('users')->whereIn('last_active_role', $roles)->update(['last_active_role' => null]);
        }

        if (Schema::hasTable('system_settings')) {
            $row = DB::table('system_settings')->where('key', 'roles')->first();
            if ($row !== null) {
                $settings = json_decode((string) $row->value, true);
                if (is_array($settings)) {
                    DB::table('system_settings')->where('key', 'roles')->update([
                        'value' => json_encode(array_values(array_diff($settings, self::REMOVED_ROLES))),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        DB::table('users')->whereIn('email', self::REMOVED_ACCOUNTS)->delete();
    }

    public function down(): void
    {
        // Data peran/akun yang dihapus tidak dipulihkan otomatis.
    }
};
