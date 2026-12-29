<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'ktp_image_path_encrypted')) {
                $table->text('ktp_image_path_encrypted')->nullable()->after('locked_at');
            }
            if (! Schema::hasColumn('applications', 'ocr_raw_data')) {
                $table->json('ocr_raw_data')->nullable()->after('ktp_image_path_encrypted');
            }
            if (! Schema::hasColumn('applications', 'dapodik_snapshot')) {
                $table->json('dapodik_snapshot')->nullable()->after('ocr_raw_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['ktp_image_path_encrypted', 'ocr_raw_data', 'dapodik_snapshot']);
        });
    }
};
