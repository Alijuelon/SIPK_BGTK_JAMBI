<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nominative_lists', function (Blueprint $table) {
            if (! Schema::hasColumn('nominative_lists', 'transfer_date')) {
                $table->date('transfer_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nominative_lists', function (Blueprint $table) {
            if (Schema::hasColumn('nominative_lists', 'transfer_date')) {
                $table->dropColumn('transfer_date');
            }
        });
    }
};
