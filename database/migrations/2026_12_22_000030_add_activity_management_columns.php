<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'code')) {
                $table->string('code', 50)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('activities', 'targets')) {
                $table->json('targets')->nullable()->after('gtk_type');
            }
            if (! Schema::hasColumn('activities', 'requirements')) {
                $table->json('requirements')->nullable()->after('required_documents');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'targets', 'requirements']);
        });
    }
};
