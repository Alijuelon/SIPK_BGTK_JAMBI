<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran kolektif oleh Operator Dinas/Sekolah:
 * menandai aplikasi yang didaftarkan operator beserta akun yang dibuat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'registered_by')) {
                $table->foreignUuid('registered_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
                $table->index('registered_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_by');
        });
    }
};
