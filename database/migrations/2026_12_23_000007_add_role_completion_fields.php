<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'claim_opens_at')) {
                $table->timestamp('claim_opens_at')->nullable()->after('archived_by');
            }
            if (! Schema::hasColumn('activities', 'claim_closes_at')) {
                $table->timestamp('claim_closes_at')->nullable()->after('claim_opens_at');
            }
        });

        Schema::table('financial_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('financial_claims', 'locked_at')) {
                $table->timestamp('locked_at')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('financial_claims', 'revision_note')) {
                $table->text('revision_note')->nullable()->after('locked_at');
            }
        });

        if (! Schema::hasTable('financial_claim_receipts')) {
            Schema::create('financial_claim_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('claim_id')->constrained('financial_claims')->cascadeOnDelete();
                $table->unsignedInteger('route_index')->default(0);
                $table->string('route_from')->nullable();
                $table->string('route_to')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('path');
                $table->string('original_name');
                $table->string('mime')->nullable();
                $table->unsignedInteger('size')->default(0);
                $table->timestamps();
                $table->index(['claim_id', 'route_index'], 'claim_receipts_route_idx');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'invited_at')) {
                $table->timestamp('invited_at')->nullable()->after('must_change_password');
            }
            if (! Schema::hasColumn('users', 'invited_by')) {
                $table->foreignUuid('invited_by')->nullable()->after('invited_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invited_by');
            $table->dropColumn(['invited_at']);
        });
        Schema::dropIfExists('financial_claim_receipts');
        Schema::table('financial_claims', function (Blueprint $table) {
            $table->dropColumn(['locked_at', 'revision_note']);
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['claim_opens_at', 'claim_closes_at']);
        });
    }
};
