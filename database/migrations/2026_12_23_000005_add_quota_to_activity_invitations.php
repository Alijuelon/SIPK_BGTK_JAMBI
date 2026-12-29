<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_invitations', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_invitations', 'quota')) {
                $table->unsignedSmallInteger('quota')->default(1)->after('institution');
            }
            if (! Schema::hasColumn('activity_invitations', 'used_count')) {
                $table->unsignedSmallInteger('used_count')->default(0)->after('quota');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activity_invitations', function (Blueprint $table) {
            $table->dropColumn(['quota', 'used_count']);
        });
    }
};
