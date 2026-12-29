<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Akun sistem untuk production. Hanya membuat Super Admin pertama dari
 * environment variable; tidak pernah membuat akun @sipk.test.
 */
class SystemAccountSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $email = trim((string) config('sipk.seed.superadmin_email', ''));
        $password = (string) config('sipk.seed.superadmin_password', '');

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'SEED_SUPERADMIN_EMAIL dan SEED_SUPERADMIN_PASSWORD wajib diisi untuk menjalankan SystemAccountSeeder di production. Lihat docs/SEEDING.md.'
            );
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SEED_SUPERADMIN_EMAIL bukan alamat email yang valid.');
        }

        if (strlen($password) < 12) {
            throw new RuntimeException('SEED_SUPERADMIN_PASSWORD minimal 12 karakter untuk production.');
        }

        $existing = User::where('email', $email)->first();

        if ($existing) {
            $existing->roles()->firstOrCreate(['role' => 'super_admin']);

            return;
        }

        $user = new User;
        $user->forceFill([
            'name' => (string) (config('sipk.seed.superadmin_name') ?: 'Super Admin'),
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->save();

        $user->roles()->create(['role' => 'super_admin']);

        DB::table('audit_logs')->insert([
            'user_id' => null,
            'event' => 'seeder.system_account_created',
            'metadata' => json_encode(['email' => $email]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
