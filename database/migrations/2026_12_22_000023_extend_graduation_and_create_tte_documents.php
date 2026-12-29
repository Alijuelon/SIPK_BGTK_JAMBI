<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'graduation_finalized_at')) {
                $table->timestamp('graduation_finalized_at')->nullable();
            }
            if (! Schema::hasColumn('activities', 'graduation_finalized_by')) {
                $table->foreignUuid('graduation_finalized_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'forwarded_to_finance_at')) {
                $table->timestamp('forwarded_to_finance_at')->nullable();
            }
            if (! Schema::hasColumn('activities', 'forwarded_to_finance_by')) {
                $table->foreignUuid('forwarded_to_finance_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'completed_by')) {
                $table->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('graduation_results', function (Blueprint $table) {
            if (! Schema::hasColumn('graduation_results', 'pre_test_score')) {
                $table->decimal('pre_test_score', 5, 2)->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'pre_test_weight')) {
                $table->decimal('pre_test_weight', 5, 2)->default(20);
            }
            if (! Schema::hasColumn('graduation_results', 'system_recommendation')) {
                $table->string('system_recommendation', 32)->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'recommendation_reasons')) {
                $table->json('recommendation_reasons')->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'is_override')) {
                $table->boolean('is_override')->default(false);
            }
            if (! Schema::hasColumn('graduation_results', 'override_reason')) {
                $table->text('override_reason')->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'min_attendance_snapshot')) {
                $table->decimal('min_attendance_snapshot', 5, 2)->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'passing_score_snapshot')) {
                $table->decimal('passing_score_snapshot', 5, 2)->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'calculation_snapshot')) {
                $table->json('calculation_snapshot')->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'finalized_at')) {
                $table->timestamp('finalized_at')->nullable();
            }
            if (! Schema::hasColumn('graduation_results', 'finalized_by')) {
                $table->foreignUuid('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('tte_documents')) {
            Schema::create('tte_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
                $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('doc_type', 50)->index();
                $table->string('document_number', 100)->unique();
                $table->string('verification_code', 64)->unique();
                $table->string('file_path')->nullable();
                $table->string('tte_status', 32)->default('pending_tte')->index();
                $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('signed_at')->nullable();
                $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('revoked_at')->nullable();
                $table->text('revocation_reason')->nullable();
                $table->timestamps();

                $table->unique(['activity_id', 'application_id', 'doc_type'], 'tte_docs_activity_app_type_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tte_documents');

        Schema::table('graduation_results', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropColumn([
                'pre_test_score',
                'pre_test_weight',
                'system_recommendation',
                'recommendation_reasons',
                'is_override',
                'override_reason',
                'min_attendance_snapshot',
                'passing_score_snapshot',
                'calculation_snapshot',
                'finalized_at',
            ]);
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('graduation_finalized_by');
            $table->dropConstrainedForeignId('forwarded_to_finance_by');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn([
                'graduation_finalized_at',
                'forwarded_to_finance_at',
            ]);
        });
    }
};
