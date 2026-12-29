<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('document_templates', 'type')) {
                $table->string('type')->nullable()->after('code');
            }
            if (! Schema::hasColumn('document_templates', 'html_body')) {
                $table->longText('html_body')->nullable()->after('data');
            }
            if (! Schema::hasColumn('document_templates', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('html_body');
            }
            if (! Schema::hasColumn('document_templates', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('version');
            }
            if (! Schema::hasColumn('document_templates', 'created_by')) {
                $table->foreignUuid('created_by')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('tte_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('tte_documents', 'template_id')) {
                $table->foreignId('template_id')->nullable()->after('activity_id')->constrained('document_templates')->nullOnDelete();
            }
            if (! Schema::hasColumn('tte_documents', 'recipient_type')) {
                $table->string('recipient_type')->default('peserta')->after('user_id');
            }
            if (! Schema::hasColumn('tte_documents', 'source_type')) {
                $table->string('source_type')->default('application')->after('recipient_type');
            }
            if (! Schema::hasColumn('tte_documents', 'source_id')) {
                $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            }
            if (! Schema::hasColumn('tte_documents', 'payload')) {
                $table->json('payload')->nullable()->after('source_id');
            }
            if (! Schema::hasColumn('tte_documents', 'draft_values')) {
                $table->json('draft_values')->nullable()->after('payload');
            }
            if (! Schema::hasColumn('tte_documents', 'locked_at')) {
                $table->timestamp('locked_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('tte_documents', 'signer_mode')) {
                $table->string('signer_mode')->nullable()->after('tte_status');
            }
            if (! Schema::hasColumn('tte_documents', 'signed_file_hash')) {
                $table->string('signed_file_hash', 64)->nullable()->after('file_path');
            }
            if (! Schema::hasColumn('tte_documents', 'verification_url')) {
                $table->text('verification_url')->nullable()->after('verification_code');
            }
            if (! Schema::hasColumn('tte_documents', 'sign_error')) {
                $table->text('sign_error')->nullable()->after('signed_at');
            }
            $table->index(['tte_status', 'doc_type', 'activity_id'], 'tte_documents_queue_idx');
            $table->index(['source_type', 'source_id'], 'tte_documents_source_idx');
        });

        if (! Schema::hasTable('document_number_sequences')) {
            Schema::create('document_number_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('doc_type');
                $table->unsignedSmallInteger('year');
                $table->unsignedBigInteger('last_sequence')->default(0);
                $table->timestamps();
                $table->unique(['doc_type', 'year']);
            });
        }

        if (! Schema::hasTable('document_signing_batches')) {
            Schema::create('document_signing_batches', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('mode'); // bsre | manual | fake
                $table->string('status')->default('pending'); // pending | processing | completed | partial | failed
                $table->unsignedInteger('document_count')->default(0);
                $table->unsignedInteger('success_count')->default(0);
                $table->unsignedInteger('failure_count')->default(0);
                $table->json('failure_summary')->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('document_signing_batch_items')) {
            Schema::create('document_signing_batch_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('batch_id')->constrained('document_signing_batches')->cascadeOnDelete();
                $table->foreignId('tte_document_id')->constrained('tte_documents')->cascadeOnDelete();
                $table->string('status')->default('pending'); // pending | signed | failed
                $table->text('error_message')->nullable();
                $table->timestamps();
                $table->unique(['batch_id', 'tte_document_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_signing_batch_items');
        Schema::dropIfExists('document_signing_batches');
        Schema::dropIfExists('document_number_sequences');

        Schema::table('tte_documents', function (Blueprint $table) {
            $table->dropIndex('tte_documents_queue_idx');
            $table->dropIndex('tte_documents_source_idx');
            $table->dropConstrainedForeignId('template_id');
            $table->dropColumn([
                'recipient_type', 'source_type', 'source_id', 'payload', 'draft_values',
                'locked_at', 'signer_mode', 'signed_file_hash', 'verification_url', 'sign_error',
            ]);
        });

        Schema::table('document_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['type', 'html_body', 'version', 'is_active']);
        });
    }
};
