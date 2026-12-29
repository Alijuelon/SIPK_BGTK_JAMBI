<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        try {
            Schema::table('tte_documents', function (Blueprint $table) {
                $table->dropUnique('tte_docs_activity_app_type_unique');
            });
        } catch (Throwable) {
            // Unique index may already be absent on some installations.
        }

        Schema::table('tte_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('tte_documents', 'reissue_of_id')) {
                $table->foreignId('reissue_of_id')->nullable()->after('application_id')->constrained('tte_documents')->nullOnDelete();
            }
            if (! Schema::hasColumn('tte_documents', 'render_status')) {
                $table->string('render_status', 32)->default('pending')->after('tte_status');
            }
            if (! Schema::hasColumn('tte_documents', 'rendered_at')) {
                $table->timestamp('rendered_at')->nullable()->after('render_status');
            }
            if (! Schema::hasColumn('tte_documents', 'render_error')) {
                $table->text('render_error')->nullable()->after('rendered_at');
            }
            $table->index(['activity_id', 'application_id', 'doc_type'], 'tte_docs_activity_app_type_idx');
            $table->index(['doc_type', 'render_status'], 'tte_docs_render_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tte_documents', function (Blueprint $table) {
            $table->dropIndex('tte_docs_activity_app_type_idx');
            $table->dropIndex('tte_docs_render_idx');
            $table->dropConstrainedForeignId('reissue_of_id');
            $table->dropColumn(['render_status', 'rendered_at', 'render_error']);
        });

        try {
            Schema::table('tte_documents', function (Blueprint $table) {
                $table->unique(['activity_id', 'application_id', 'doc_type'], 'tte_docs_activity_app_type_unique');
            });
        } catch (Throwable) {
            // Ignore when duplicate data prevents restoring the old unique index.
        }
    }
};
