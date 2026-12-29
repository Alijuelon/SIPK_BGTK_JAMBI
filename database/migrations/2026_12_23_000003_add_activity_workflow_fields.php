<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'fiscal_year')) {
                $table->unsignedSmallInteger('fiscal_year')->nullable()->after('code');
            }
            if (! Schema::hasColumn('activities', 'mak_code')) {
                $table->string('mak_code', 100)->nullable()->after('fiscal_year');
            }
            if (! Schema::hasColumn('activities', 'sinde_reference')) {
                $table->string('sinde_reference', 255)->nullable()->after('mak_code');
            }
            if (! Schema::hasColumn('activities', 'registration_mode')) {
                $table->string('registration_mode', 20)->default('public')->after('sinde_reference');
            }
            if (! Schema::hasColumn('activities', 'budget_validated_at')) {
                $table->timestamp('budget_validated_at')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('activities', 'budget_validated_by')) {
                $table->foreignUuid('budget_validated_by')->nullable()->after('budget_validated_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'participants_locked_at')) {
                $table->timestamp('participants_locked_at')->nullable()->after('budget_validated_by');
            }
            if (! Schema::hasColumn('activities', 'participants_locked_by')) {
                $table->foreignUuid('participants_locked_by')->nullable()->after('participants_locked_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'final_report_path')) {
                $table->string('final_report_path', 255)->nullable()->after('participants_locked_by');
            }
            if (! Schema::hasColumn('activities', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('final_report_path');
            }
            if (! Schema::hasColumn('activities', 'archived_by')) {
                $table->foreignUuid('archived_by')->nullable()->after('archived_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('class_sessions', 'meeting_url')) {
                $table->string('meeting_url', 500)->nullable()->after('total_jp');
            }
        });

        Schema::table('tte_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('tte_documents', 'sinde_number')) {
                $table->string('sinde_number', 255)->nullable()->after('document_number');
            }
        });

        if (! Schema::hasTable('activity_invitations')) {
            Schema::create('activity_invitations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->string('email')->nullable();
                $table->string('identifier', 100)->nullable();
                $table->string('name', 255)->nullable();
                $table->string('institution', 255)->nullable();
                $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('invited');
                $table->timestamp('used_at')->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['activity_id', 'email'], 'activity_invitations_email_idx');
                $table->index(['activity_id', 'identifier'], 'activity_invitations_identifier_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_invitations');

        Schema::table('tte_documents', function (Blueprint $table) {
            $table->dropColumn('sinde_number');
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn('meeting_url');
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_validated_by');
            $table->dropConstrainedForeignId('participants_locked_by');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn([
                'fiscal_year',
                'mak_code',
                'sinde_reference',
                'registration_mode',
                'budget_validated_at',
                'participants_locked_at',
                'final_report_path',
                'archived_at',
            ]);
        });
    }
};
