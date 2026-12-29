<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nominative_lists')) {
            Schema::create('nominative_lists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('budget_line_id')->nullable()->constrained('budget_lines')->nullOnDelete();
                $table->string('status', 30)->default('draft');
                $table->decimal('total_gross', 15, 2)->default(0);
                $table->decimal('total_tax', 15, 2)->default(0);
                $table->decimal('total_net', 15, 2)->default(0);
                $table->text('note')->nullable();
                $table->json('warnings')->nullable();
                $table->json('calculation_snapshot')->nullable();
                $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignUuid('ppk_approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('ppk_approved_at')->nullable();
                $table->foreignUuid('ppspm_approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('ppspm_approved_at')->nullable();
                $table->foreignUuid('paid_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('locked_at')->nullable();
                $table->timestamps();

                $table->unique('activity_id');
                $table->index(['status'], 'nominative_lists_status_idx');
            });
        }

        if (! Schema::hasTable('nominative_items')) {
            Schema::create('nominative_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('list_id')->constrained('nominative_lists')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('application_id')->nullable()->constrained('applications')->nullOnDelete();
                $table->string('recipient_type', 30)->default('peserta');
                $table->string('name', 255)->nullable();
                $table->json('components')->nullable();
                $table->decimal('gross_amount', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('net_amount', 15, 2)->default(0);
                $table->string('status', 20)->default('unpaid');
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index(['list_id', 'recipient_type'], 'nominative_items_recipient_idx');
            });
        }

        if (! Schema::hasTable('archive_bundles')) {
            Schema::create('archive_bundles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
                $table->string('sinde_reference', 255)->nullable();
                $table->string('document_number', 100)->nullable();
                $table->string('file_path');
                $table->string('checksum', 64);
                $table->json('manifest')->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();

                $table->index(['activity_id', 'id'], 'archive_bundles_activity_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_bundles');
        Schema::dropIfExists('nominative_items');
        Schema::dropIfExists('nominative_lists');
    }
};
