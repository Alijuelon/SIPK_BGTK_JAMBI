<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'registration_code')) {
                $table->string('registration_code', 40)->nullable()->unique()->after('status');
            }
            if (! Schema::hasColumn('applications', 'status_notes')) {
                $table->text('status_notes')->nullable()->after('revision_note');
            }
        });

        Schema::table('application_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('application_documents', 'verified_by')) {
                $table->foreignUuid('verified_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('application_documents', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
            if (! Schema::hasColumn('application_documents', 'retention_until')) {
                $table->date('retention_until')->nullable()->after('verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['verified_at', 'retention_until']);
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropUnique(['registration_code']);
            $table->dropColumn(['registration_code', 'status_notes']);
        });
    }
};
