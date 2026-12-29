<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usulan daftar fasilitator/narasumber pada pengajuan rencana kegiatan
 * oleh Ketua Tim Kerja (panitia posisi ketua).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'proposed_facilitators')) {
                $table->text('proposed_facilitators')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('proposed_facilitators');
        });
    }
};
