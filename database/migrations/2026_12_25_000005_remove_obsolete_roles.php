<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyederhanaan aktor: hapus peran Plh Pimpinan, Keuangan, Staf Keuangan,
 * PPK, PPSPM, Bendahara, dan Operator Persuratan. Keuangan ditangani panitia
 * posisi keuangan; persuratan ditangani Admin BGTK.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const REMOVED_ROLES = [
        'plh_pimpinan',
        'keuangan',
        'staf_keuangan',
        'ppk',
        'ppspm',
        'bendahara',
        'operator_persuratan',
    ];

    public function up(): void
    {
        DB::table('user_roles')->whereIn('role', self::REMOVED_ROLES)->delete();
        if (Schema::hasTable('roles')) {
            DB::table('roles')->whereIn('role', self::REMOVED_ROLES)->delete();
        }
        if (Schema::hasColumn('users', 'last_active_role')) {
            DB::table('users')->whereIn('last_active_role', self::REMOVED_ROLES)->update(['last_active_role' => null]);
        }

        // Tahap PPK/PPSPM/Bendahara dilebur: status lama menjadi verified.
        foreach (['financial_claims', 'nominative_lists'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)
                    ->whereIn('status', ['ppk_approved', 'ppspm_approved'])
                    ->update(['status' => 'verified', 'updated_at' => now()]);
            }
        }

        Schema::dropIfExists('acting_delegations');

        if (Schema::hasTable('nominative_lists')) {
            foreach (['ppk_approved_by', 'ppspm_approved_by'] as $fk) {
                if (Schema::hasColumn('nominative_lists', $fk)) {
                    try {
                        Schema::table('nominative_lists', function (Blueprint $table) use ($fk) {
                            $table->dropForeign([$fk]);
                        });
                    } catch (\Throwable) {
                        // Indeks/foreign key mungkin sudah tidak ada (mis. SQLite tanpa FK).
                    }
                }
            }

            $columns = array_values(array_filter(
                ['ppk_approved_by', 'ppk_approved_at', 'ppspm_approved_by', 'ppspm_approved_at', 'spp_number', 'spm_number'],
                fn (string $column) => Schema::hasColumn('nominative_lists', $column),
            ));
            if ($columns !== []) {
                Schema::table('nominative_lists', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('system_settings')) {
            $row = DB::table('system_settings')->where('key', 'roles')->first();
            if ($row !== null) {
                $roles = json_decode((string) $row->value, true);
                if (is_array($roles)) {
                    $roles = array_values(array_diff($roles, self::REMOVED_ROLES));
                    DB::table('system_settings')->where('key', 'roles')->update([
                        'value' => json_encode($roles),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('acting_delegations')) {
            Schema::create('acting_delegations', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('delegate_user_id')->constrained('users')->cascadeOnDelete();
                $table->date('starts_at');
                $table->date('ends_at');
                $table->timestamps();
                $table->index(['starts_at', 'ends_at']);
            });
        }

        if (Schema::hasTable('nominative_lists')) {
            Schema::table('nominative_lists', function (Blueprint $table) {
                if (! Schema::hasColumn('nominative_lists', 'ppk_approved_by')) {
                    $table->foreignUuid('ppk_approved_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('nominative_lists', 'ppk_approved_at')) {
                    $table->timestamp('ppk_approved_at')->nullable();
                }
                if (! Schema::hasColumn('nominative_lists', 'ppspm_approved_by')) {
                    $table->foreignUuid('ppspm_approved_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('nominative_lists', 'ppspm_approved_at')) {
                    $table->timestamp('ppspm_approved_at')->nullable();
                }
                if (! Schema::hasColumn('nominative_lists', 'spp_number')) {
                    $table->string('spp_number', 100)->nullable();
                }
                if (! Schema::hasColumn('nominative_lists', 'spm_number')) {
                    $table->string('spm_number', 100)->nullable();
                }
            });
        }
    }
};
