<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regions', function (Blueprint $table) {
            if (! Schema::hasColumn('regions', 'type')) {
                $table->string('type')->nullable()->after('name');
            }
            if (! Schema::hasColumn('regions', 'parent_id')) {
                $table->foreignId('parent_id')->nullable()->after('type')->constrained('regions')->nullOnDelete();
            }
        });

        Schema::table('schools', function (Blueprint $table) {
            if (! Schema::hasColumn('schools', 'npsn')) {
                $table->string('npsn', 20)->nullable()->unique()->after('name');
            }
            if (! Schema::hasColumn('schools', 'region_id')) {
                $table->foreignId('region_id')->nullable()->after('npsn')->constrained('regions')->nullOnDelete();
            }
            if (! Schema::hasColumn('schools', 'education_level_id')) {
                $table->foreignId('education_level_id')->nullable()->after('region_id')->constrained('education_levels')->nullOnDelete();
            }
            if (! Schema::hasColumn('schools', 'address')) {
                $table->string('address')->nullable()->after('education_level_id');
            }
            if (! Schema::hasColumn('schools', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('status');
            }
        });

        Schema::table('gtk_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('gtk_profiles', 'user_id')) {
                $table->foreignUuid('user_id')->nullable()->unique()->after('id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('gtk_profiles', 'nuptk')) {
                $table->string('nuptk', 32)->nullable()->index()->after('name');
            }
            if (! Schema::hasColumn('gtk_profiles', 'nip')) {
                $table->string('nip', 32)->nullable()->index()->after('nuptk');
            }
            if (! Schema::hasColumn('gtk_profiles', 'employment_status')) {
                $table->string('employment_status')->nullable()->after('nip');
            }
            if (! Schema::hasColumn('gtk_profiles', 'rank_grade')) {
                $table->string('rank_grade')->nullable()->after('employment_status');
            }
            if (! Schema::hasColumn('gtk_profiles', 'school_id')) {
                $table->foreignId('school_id')->nullable()->after('rank_grade')->constrained('schools')->nullOnDelete();
            }
        });

        Schema::table('document_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('document_templates', 'file_path')) {
                $table->string('file_path')->nullable()->after('html_body');
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_templates', function (Blueprint $table) {
            $table->dropColumn('file_path');
        });

        Schema::table('gtk_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_id');
            $table->dropColumn(['employment_status', 'rank_grade', 'nip', 'nuptk']);
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'address']);
            $table->dropConstrainedForeignId('education_level_id');
            $table->dropConstrainedForeignId('region_id');
            $table->dropColumn('npsn');
        });

        Schema::table('regions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('type');
        });
    }
};
