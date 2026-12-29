<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'tipe_user')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('tipe_user', 20)->nullable()->after('leadership_position');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'tipe_user')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('tipe_user');
            });
        }
    }
};
