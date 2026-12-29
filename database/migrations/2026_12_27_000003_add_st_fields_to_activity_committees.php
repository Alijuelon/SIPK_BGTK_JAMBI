<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_committees', function (Blueprint $table) {
            $table->string('nomor_st', 100)->nullable()->after('position');
            $table->date('tgl_st')->nullable()->after('nomor_st');
            $table->string('file_st_url', 500)->nullable()->after('tgl_st');
        });
    }

    public function down(): void
    {
        Schema::table('activity_committees', function (Blueprint $table) {
            $table->dropColumn(['nomor_st', 'tgl_st', 'file_st_url']);
        });
    }
};
