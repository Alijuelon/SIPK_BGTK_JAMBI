<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('financial_profiles', 'nip')) {
                $table->string('nip', 32)->nullable()->after('recipient_type');
            }
            if (! Schema::hasColumn('financial_profiles', 'birth_place')) {
                $table->string('birth_place', 100)->nullable()->after('nip');
            }
            if (! Schema::hasColumn('financial_profiles', 'birth_date')) {
                $table->date('birth_date')->nullable()->after('birth_place');
            }
            if (! Schema::hasColumn('financial_profiles', 'gender')) {
                $table->string('gender', 20)->nullable()->after('birth_date');
            }
            if (! Schema::hasColumn('financial_profiles', 'position')) {
                $table->string('position', 150)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('financial_profiles', 'rank_grade')) {
                $table->string('rank_grade', 50)->nullable()->after('position');
            }
            if (! Schema::hasColumn('financial_profiles', 'work_unit')) {
                $table->string('work_unit', 150)->nullable()->after('rank_grade');
            }
            if (! Schema::hasColumn('financial_profiles', 'office_address')) {
                $table->text('office_address')->nullable()->after('work_unit');
            }
            if (! Schema::hasColumn('financial_profiles', 'email')) {
                $table->string('email', 150)->nullable()->after('office_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('financial_profiles', function (Blueprint $table) {
            $table->dropColumn(['email', 'office_address', 'work_unit', 'rank_grade', 'position', 'gender', 'birth_date', 'birth_place', 'nip']);
        });
    }
};
