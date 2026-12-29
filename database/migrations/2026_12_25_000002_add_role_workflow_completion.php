<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Melengkapi alur per peran:
 * - Registrasi balik nomor SINDE & unggah PDF sah (Operator Persuratan)
 * - Verifikasi bukti SPJ per item klaim (Tim Keuangan)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tte_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('tte_documents', 'sinde_registered_at')) {
                $table->timestamp('sinde_registered_at')->nullable()->after('sinde_number');
            }
            if (! Schema::hasColumn('tte_documents', 'sinde_file_path')) {
                $table->string('sinde_file_path')->nullable()->after('sinde_registered_at');
            }
        });

        Schema::table('financial_claim_receipts', function (Blueprint $table) {
            if (! Schema::hasColumn('financial_claim_receipts', 'verification_status')) {
                $table->string('verification_status', 20)->default('pending')->after('size');
            }
            if (! Schema::hasColumn('financial_claim_receipts', 'verification_note')) {
                $table->text('verification_note')->nullable()->after('verification_status');
            }
            if (! Schema::hasColumn('financial_claim_receipts', 'verified_by')) {
                $table->foreignUuid('verified_by')->nullable()->after('verification_note')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('financial_claim_receipts', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tte_documents', function (Blueprint $table) {
            $table->dropColumn(['sinde_registered_at', 'sinde_file_path']);
        });

        Schema::table('financial_claim_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['verification_status', 'verification_note', 'verified_at']);
        });
    }
};
