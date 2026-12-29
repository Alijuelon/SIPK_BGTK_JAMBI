<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->timestamp('graduation_unlocked_at')->nullable();
            $table->foreignUuid('graduation_unlocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('graduation_unlock_reason')->nullable();
        });
        Schema::table('graduation_results', function (Blueprint $table) {
            $table->boolean('locked')->default(true);
            $table->string('previous_application_status')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('graduation_results', fn (Blueprint $table) => $table->dropColumn(['locked', 'previous_application_status']));
        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign(['graduation_unlocked_by']);
            $table->dropColumn(['graduation_unlocked_at', 'graduation_unlocked_by', 'graduation_unlock_reason']);
        });
    }
};
