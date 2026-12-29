<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->unsignedTinyInteger('qr_open_after_minutes')->default(15)->after('qr_open_before_minutes');
        });
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->string('validation_status')->default('pending')->after('status');
            $table->string('method')->default('qr')->after('source');
            $table->ipAddress('ip_address')->nullable()->after('method');
            $table->text('user_agent')->nullable()->after('ip_address');
            $table->index(['class_session_id', 'validation_status']);
        });
        Schema::table('attendance_audits', function (Blueprint $table) {
            $table->string('event')->default('attendance.changed')->after('reason');
            $table->ipAddress('ip_address')->nullable()->after('event');
            $table->text('user_agent')->nullable()->after('ip_address');
        });
        DB::table('attendance_records')->where('status', 'present')->update(['validation_status' => 'validated']);
    }

    public function down(): void
    {
        Schema::table('attendance_audits', function (Blueprint $table) { $table->dropColumn(['event', 'ip_address', 'user_agent']); });
        Schema::table('attendance_records', function (Blueprint $table) { $table->dropIndex(['class_session_id', 'validation_status']); $table->dropColumn(['validation_status', 'method', 'ip_address', 'user_agent']); });
        Schema::table('class_sessions', function (Blueprint $table) { $table->dropColumn('qr_open_after_minutes'); });
    }
};
