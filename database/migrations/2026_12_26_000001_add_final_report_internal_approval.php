<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persetujuan internal laporan akhir oleh Panitia posisi PJ sebelum
 * diajukan untuk pengesahan Pimpinan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'final_report_internal_approved_at')) {
                $table->timestamp('final_report_internal_approved_at')->nullable()->after('final_report_submitted_at');
            }
            if (! Schema::hasColumn('activities', 'final_report_internal_approved_by')) {
                $table->foreignUuid('final_report_internal_approved_by')->nullable()->after('final_report_internal_approved_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'final_report_internal_note')) {
                $table->text('final_report_internal_note')->nullable()->after('final_report_internal_approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('final_report_internal_approved_by');
            $table->dropColumn(['final_report_internal_approved_at', 'final_report_internal_note']);
        });
    }
};
