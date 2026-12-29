<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facilitator_recap_submissions')) {
            Schema::create('facilitator_recap_submissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('activity_class_id')->nullable()->constrained('activity_classes')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('submitted_at');
                $table->timestamps();
                $table->unique(['activity_id', 'activity_class_id', 'user_id'], 'facilitator_recap_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facilitator_recap_submissions');
    }
};
