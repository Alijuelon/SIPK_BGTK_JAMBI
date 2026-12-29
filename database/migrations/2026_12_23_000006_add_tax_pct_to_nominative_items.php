<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nominative_items', function (Blueprint $table) {
            if (! Schema::hasColumn('nominative_items', 'tax_pct')) {
                $table->decimal('tax_pct', 5, 2)->default(0)->after('components');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nominative_items', function (Blueprint $table) {
            $table->dropColumn('tax_pct');
        });
    }
};
