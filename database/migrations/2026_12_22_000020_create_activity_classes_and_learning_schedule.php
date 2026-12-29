<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['activity_id', 'name']);
            $table->index(['activity_id', 'id']);
        });

        Schema::create('activity_class_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_class_id')->constrained('activity_classes')->cascadeOnDelete();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['activity_id', 'user_id']);
            $table->unique(['activity_class_id', 'application_id']);
            $table->index(['activity_class_id', 'user_id']);
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->foreignId('activity_class_id')->nullable()->after('activity_id')
                ->constrained('activity_classes')->nullOnDelete();
            $table->foreignUuid('facilitator_id')->nullable()->after('activity_class_id')
                ->constrained('users')->nullOnDelete();
            $table->index(['facilitator_id', 'starts_at', 'ends_at']);
            $table->index(['activity_class_id', 'starts_at']);
        });

        Schema::table('learning_materials', function (Blueprint $table) {
            $table->foreignId('activity_class_id')->nullable()->after('class_session_id')
                ->constrained('activity_classes')->nullOnDelete();
            $table->enum('material_type', ['materi', 'bahan_tayang'])->default('materi')->after('title');
            $table->index(['activity_class_id', 'material_type']);
        });
    }

    public function down(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->dropForeign(['activity_class_id']);
            $table->dropIndex(['activity_class_id', 'material_type']);
            $table->dropColumn(['activity_class_id', 'material_type']);
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropForeign(['activity_class_id']);
            $table->dropForeign(['facilitator_id']);
            $table->dropIndex(['facilitator_id', 'starts_at', 'ends_at']);
            $table->dropIndex(['activity_class_id', 'starts_at']);
            $table->dropColumn(['activity_class_id', 'facilitator_id']);
        });

        Schema::dropIfExists('activity_class_members');
        Schema::dropIfExists('activity_classes');
    }
};
