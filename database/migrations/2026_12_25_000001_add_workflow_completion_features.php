<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Melengkapi fitur alur kegiatan:
 * - Checklist & review dokumen perencanaan (KAK/TOR/RAB)
 * - Rincian RAB terstruktur
 * - Notula & berita acara pelaksanaan
 * - Daftar hadir panitia/narasumber per sesi
 * - Paraf berjenjang & distribusi surat resmi
 * - Buku agenda surat keluar
 * - Bukti pembayaran (SP2D/transfer) & nomor SPP/SPM
 * - Pengesahan laporan akhir & SPJ oleh Pimpinan
 * - Klasifikasi, nomor arsip, dan verifikasi arsiparis
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'final_report_status')) {
                $table->string('final_report_status', 30)->default('draft')->after('final_report_path');
            }
            if (! Schema::hasColumn('activities', 'final_report_submitted_at')) {
                $table->timestamp('final_report_submitted_at')->nullable()->after('final_report_status');
            }
            if (! Schema::hasColumn('activities', 'final_report_approved_at')) {
                $table->timestamp('final_report_approved_at')->nullable()->after('final_report_submitted_at');
            }
            if (! Schema::hasColumn('activities', 'final_report_approved_by')) {
                $table->foreignUuid('final_report_approved_by')->nullable()->after('final_report_approved_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activities', 'final_report_note')) {
                $table->text('final_report_note')->nullable()->after('final_report_approved_by');
            }
            if (! Schema::hasColumn('activities', 'spj_approved_at')) {
                $table->timestamp('spj_approved_at')->nullable()->after('final_report_note');
            }
            if (! Schema::hasColumn('activities', 'spj_approved_by')) {
                $table->foreignUuid('spj_approved_by')->nullable()->after('spj_approved_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('activity_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_documents', 'review_status')) {
                $table->string('review_status', 20)->default('draft')->after('notes');
            }
            if (! Schema::hasColumn('activity_documents', 'reviewed_by')) {
                $table->foreignUuid('reviewed_by')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('activity_documents', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('activity_documents', 'review_note')) {
                $table->text('review_note')->nullable()->after('reviewed_at');
            }
        });

        Schema::table('activity_logistics', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_logistics', 'is_ready')) {
                $table->boolean('is_ready')->default(false)->after('notes');
            }
        });

        Schema::table('tte_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('tte_documents', 'review_status')) {
                $table->string('review_status', 20)->default('draft')->after('tte_status');
            }
            if (! Schema::hasColumn('tte_documents', 'reviewed_by')) {
                $table->foreignUuid('reviewed_by')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('tte_documents', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('tte_documents', 'review_note')) {
                $table->text('review_note')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('tte_documents', 'paraf_by')) {
                $table->foreignUuid('paraf_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('tte_documents', 'paraf_at')) {
                $table->timestamp('paraf_at')->nullable()->after('paraf_by');
            }
            if (! Schema::hasColumn('tte_documents', 'paraf_note')) {
                $table->text('paraf_note')->nullable()->after('paraf_at');
            }
            if (! Schema::hasColumn('tte_documents', 'classification_code')) {
                $table->string('classification_code', 30)->nullable()->after('paraf_note');
            }
            if (! Schema::hasColumn('tte_documents', 'distributed_at')) {
                $table->timestamp('distributed_at')->nullable()->after('classification_code');
            }
            if (! Schema::hasColumn('tte_documents', 'distribution_note')) {
                $table->string('distribution_note', 500)->nullable()->after('distributed_at');
            }
        });

        Schema::table('application_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('application_documents', 'verification_status')) {
                $table->string('verification_status', 20)->default('pending')->after('status');
            }
        });

        Schema::table('financial_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('financial_claims', 'payment_proof_path')) {
                $table->string('payment_proof_path')->nullable();
            }
            if (! Schema::hasColumn('financial_claims', 'payment_proof_name')) {
                $table->string('payment_proof_name')->nullable();
            }
            if (! Schema::hasColumn('financial_claims', 'payment_reference')) {
                $table->string('payment_reference', 255)->nullable();
            }
        });

        Schema::table('nominative_lists', function (Blueprint $table) {
            if (! Schema::hasColumn('nominative_lists', 'payment_proof_path')) {
                $table->string('payment_proof_path')->nullable();
            }
            if (! Schema::hasColumn('nominative_lists', 'payment_proof_name')) {
                $table->string('payment_proof_name')->nullable();
            }
            if (! Schema::hasColumn('nominative_lists', 'payment_reference')) {
                $table->string('payment_reference', 255)->nullable();
            }
            if (! Schema::hasColumn('nominative_lists', 'spp_number')) {
                $table->string('spp_number', 100)->nullable();
            }
            if (! Schema::hasColumn('nominative_lists', 'spm_number')) {
                $table->string('spm_number', 100)->nullable();
            }
        });

        Schema::table('archive_bundles', function (Blueprint $table) {
            if (! Schema::hasColumn('archive_bundles', 'classification_code')) {
                $table->string('classification_code', 30)->nullable()->after('document_number');
            }
            if (! Schema::hasColumn('archive_bundles', 'archive_number')) {
                $table->string('archive_number', 100)->nullable()->after('classification_code');
            }
            if (! Schema::hasColumn('archive_bundles', 'verification_status')) {
                $table->string('verification_status', 20)->default('pending')->after('archive_number');
            }
            if (! Schema::hasColumn('archive_bundles', 'verified_by')) {
                $table->foreignUuid('verified_by')->nullable()->after('verification_status')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('archive_bundles', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verified_by');
            }
            if (! Schema::hasColumn('archive_bundles', 'verification_note')) {
                $table->text('verification_note')->nullable()->after('verified_at');
            }
        });

        if (! Schema::hasTable('activity_rab_items')) {
            Schema::create('activity_rab_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->string('description');
                $table->decimal('volume', 12, 2)->default(1);
                $table->string('unit', 50)->default('paket');
                $table->decimal('unit_price', 15, 2)->default(0);
                $table->decimal('total', 15, 2)->default(0);
                $table->string('notes', 500)->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['activity_id'], 'activity_rab_items_activity_idx');
            });
        }

        if (! Schema::hasTable('activity_minutes')) {
            Schema::create('activity_minutes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('class_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
                $table->string('type', 20)->default('notula'); // notula | berita_acara
                $table->string('title');
                $table->longText('content')->nullable();
                $table->string('file_path')->nullable();
                $table->string('original_name')->nullable();
                $table->string('mime')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('sha256', 64)->nullable();
                $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('signed_at')->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['activity_id', 'type'], 'activity_minutes_type_idx');
            });
        }

        if (! Schema::hasTable('session_attendees')) {
            Schema::create('session_attendees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('attendee_type', 20)->default('panitia'); // panitia | narasumber
                $table->string('status', 20)->default('present'); // present | absent
                $table->string('note', 500)->nullable();
                $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('recorded_at')->nullable();
                $table->timestamps();

                $table->unique(['class_session_id', 'user_id', 'attendee_type'], 'session_attendees_unique');
            });
        }

        if (! Schema::hasTable('outgoing_mail_registers')) {
            Schema::create('outgoing_mail_registers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('tte_document_id')->nullable()->constrained('tte_documents')->nullOnDelete();
                $table->string('doc_type', 60);
                $table->unsignedSmallInteger('year');
                $table->unsignedInteger('sequence');
                $table->string('number', 100);
                $table->string('classification_code', 30)->nullable();
                $table->string('subject')->nullable();
                $table->string('recipient')->nullable();
                $table->foreignUuid('registered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('registered_at')->nullable();
                $table->timestamps();

                $table->unique(['year', 'doc_type', 'sequence'], 'outgoing_mail_sequence_unique');
                $table->index(['number'], 'outgoing_mail_number_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outgoing_mail_registers');
        Schema::dropIfExists('session_attendees');
        Schema::dropIfExists('activity_minutes');
        Schema::dropIfExists('activity_rab_items');

        Schema::table('archive_bundles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['classification_code', 'archive_number', 'verification_status', 'verified_at', 'verification_note']);
        });

        Schema::table('nominative_lists', function (Blueprint $table) {
            $table->dropColumn(['payment_proof_path', 'payment_proof_name', 'payment_reference', 'spp_number', 'spm_number']);
        });

        Schema::table('financial_claims', function (Blueprint $table) {
            $table->dropColumn(['payment_proof_path', 'payment_proof_name', 'payment_reference']);
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropColumn('verification_status');
        });

        Schema::table('tte_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('paraf_by');
            $table->dropColumn([
                'review_status', 'reviewed_at', 'review_note', 'paraf_at', 'paraf_note',
                'classification_code', 'distributed_at', 'distribution_note',
            ]);
        });

        Schema::table('activity_logistics', function (Blueprint $table) {
            $table->dropColumn('is_ready');
        });

        Schema::table('activity_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_status', 'reviewed_at', 'review_note']);
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('final_report_approved_by');
            $table->dropConstrainedForeignId('spj_approved_by');
            $table->dropColumn([
                'final_report_status', 'final_report_submitted_at', 'final_report_approved_at',
                'final_report_note', 'spj_approved_at',
            ]);
        });
    }
};
