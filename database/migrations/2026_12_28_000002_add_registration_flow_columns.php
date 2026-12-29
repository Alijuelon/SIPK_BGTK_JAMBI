<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gtk_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('gtk_profiles', 'position')) {
                $table->string('position')->nullable()->after('rank_grade');
            }
            if (! Schema::hasColumn('gtk_profiles', 'subject')) {
                $table->string('subject')->nullable()->after('position');
            }
        });

        Schema::table('application_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('application_profiles', 'class_choice')) {
                $table->string('class_choice')->nullable()->after('region');
            }
            if (! Schema::hasColumn('application_profiles', 'departure_point')) {
                $table->string('departure_point')->nullable()->after('class_choice');
            }
            if (! Schema::hasColumn('application_profiles', 'emergency_contact')) {
                $table->string('emergency_contact')->nullable()->after('departure_point');
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'group_link')) {
                $table->string('group_link', 500)->nullable()->after('work_team');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['group_link']);
        });

        Schema::table('application_profiles', function (Blueprint $table) {
            $table->dropColumn(['class_choice', 'departure_point', 'emergency_contact']);
        });

        Schema::table('gtk_profiles', function (Blueprint $table) {
            $table->dropColumn(['position', 'subject']);
        });
    }
};
