<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_active_role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('last_active_role')->nullable()->after('leadership_position');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'last_active_role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('last_active_role');
            });
        }
    }
};
