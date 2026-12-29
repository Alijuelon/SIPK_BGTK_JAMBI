<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tariff_rates')) {
            Schema::create('tariff_rates', function (Blueprint $table) {
                $table->id();
                $table->string('component_type'); // uang_harian | transport | honor_fasilitator | akomodasi
                $table->string('region_scope')->default('Nasional');
                $table->string('unit')->default('OH'); // OH | OK | JP | Malam
                $table->decimal('amount', 15, 2);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('notes')->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['component_type', 'region_scope', 'is_active'], 'tariff_lookup_idx');
                $table->index(['effective_from', 'effective_to'], 'tariff_dates_idx');
            });
        }

        Schema::table('tax_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_rules', 'recipient_status')) {
                $table->string('recipient_status')->nullable()->after('code');
                // asn_gol_1_2 | asn_gol_3 | asn_gol_4 | non_asn_npwp | non_asn_non_npwp
            }
            if (! Schema::hasColumn('tax_rules', 'tax_type')) {
                $table->string('tax_type')->nullable()->after('recipient_status');
            }
            if (! Schema::hasColumn('tax_rules', 'rate_pct')) {
                $table->decimal('rate_pct', 5, 2)->nullable()->after('tax_type');
            }
            if (! Schema::hasColumn('tax_rules', 'effective_from')) {
                $table->date('effective_from')->nullable()->after('rate_pct');
            }
            if (! Schema::hasColumn('tax_rules', 'effective_to')) {
                $table->date('effective_to')->nullable()->after('effective_from');
            }
            if (! Schema::hasColumn('tax_rules', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('effective_to');
            }
            $table->index(['recipient_status', 'is_active'], 'tax_rules_lookup_idx');
        });

        Schema::table('budget_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('budget_lines', 'account_name')) {
                $table->string('account_name')->nullable()->after('description');
            }
            if (! Schema::hasColumn('budget_lines', 'component_type')) {
                $table->string('component_type')->nullable()->after('account_name');
            }
            if (! Schema::hasColumn('budget_lines', 'created_by')) {
                $table->foreignUuid('created_by')->nullable()->after('locked')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('budget_lines', 'updated_by')) {
                $table->foreignUuid('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('budget_commitments')) {
            Schema::create('budget_commitments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('budget_line_id')->constrained('budget_lines')->cascadeOnDelete();
                $table->foreignId('selection_proposal_id')->nullable()->constrained('selection_proposals')->cascadeOnDelete();
                $table->string('component_type')->default('umum');
                $table->decimal('amount', 15, 2);
                $table->string('status')->default('committed'); // committed | released
                $table->json('calculation_breakdown')->nullable();
                $table->text('note')->nullable();
                $table->foreignUuid('committed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('committed_at')->nullable();
                $table->foreignUuid('released_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('released_at')->nullable();
                $table->text('release_reason')->nullable();
                $table->timestamps();

                $table->index(['activity_id', 'status'], 'commitments_act_status_idx');
                $table->index(['selection_proposal_id', 'status'], 'commitments_prop_status_idx');
            });
        }

        Schema::table('selection_proposals', function (Blueprint $table) {
            if (! Schema::hasColumn('selection_proposals', 'commitment_status')) {
                $table->string('commitment_status')->default('pending')->after('status');
                // pending | committed | insufficient | released
            }
            if (! Schema::hasColumn('selection_proposals', 'estimated_total')) {
                $table->decimal('estimated_total', 15, 2)->default(0)->after('commitment_status');
            }
            if (! Schema::hasColumn('selection_proposals', 'committed_total')) {
                $table->decimal('committed_total', 15, 2)->default(0)->after('estimated_total');
            }
            if (! Schema::hasColumn('selection_proposals', 'estimate_snapshot')) {
                $table->json('estimate_snapshot')->nullable()->after('committed_total');
            }
            if (! Schema::hasColumn('selection_proposals', 'finance_checked_by')) {
                $table->foreignUuid('finance_checked_by')->nullable()->after('estimate_snapshot')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('selection_proposals', 'finance_checked_at')) {
                $table->timestamp('finance_checked_at')->nullable()->after('finance_checked_by');
            }
            if (! Schema::hasColumn('selection_proposals', 'finance_note')) {
                $table->text('finance_note')->nullable()->after('finance_checked_at');
            }
        });

        if (! Schema::hasTable('financial_profiles')) {
            Schema::create('financial_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('recipient_type')->default('peserta'); // peserta | fasilitator | panitia
                $table->string('recipient_tax_status')->nullable(); // asn_gol_1_2 | asn_gol_3 | asn_gol_4 | non_asn_npwp | non_asn_non_npwp
                $table->string('bank_name')->nullable();
                $table->text('account_number_encrypted')->nullable();
                $table->string('account_number_masked')->nullable();
                $table->string('account_holder')->nullable();
                $table->text('npwp_encrypted')->nullable();
                $table->string('npwp_masked')->nullable();
                $table->string('verification_status')->default('unverified'); // unverified | valid | needs_revision
                $table->text('verification_note')->nullable();
                $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['verification_status', 'recipient_type'], 'fin_profiles_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_profiles');

        Schema::table('selection_proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finance_checked_by');
            $table->dropColumn([
                'commitment_status',
                'estimated_total',
                'committed_total',
                'estimate_snapshot',
                'finance_checked_at',
                'finance_note',
            ]);
        });

        Schema::dropIfExists('budget_commitments');

        Schema::table('budget_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['account_name', 'component_type']);
        });

        Schema::table('tax_rules', function (Blueprint $table) {
            $table->dropIndex('tax_rules_lookup_idx');
            $table->dropColumn([
                'recipient_status',
                'tax_type',
                'rate_pct',
                'effective_from',
                'effective_to',
                'is_active',
            ]);
        });

        Schema::dropIfExists('tariff_rates');
    }
};
