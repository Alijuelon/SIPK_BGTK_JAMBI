<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->unique();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('otp_verified_at')->nullable();
            $table->timestamp('gtk_check_verified_at')->nullable();
            $table->string('leadership_position')->nullable();
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role'); $table->timestamps(); $table->unique(['user_id', 'role']);
        });
        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('user_id')->constrained()->cascadeOnDelete(); $table->string('channel'); $table->string('code_hash'); $table->timestamp('expires_at'); $table->unsignedTinyInteger('attempts')->default(0); $table->timestamp('verified_at')->nullable(); $table->timestamps(); $table->index(['user_id', 'expires_at']);
        });
        Schema::create('gtk_checks', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('user_id')->constrained()->cascadeOnDelete(); $table->string('identity_type'); $table->string('identity_hash')->index(); $table->text('identity_encrypted'); $table->string('status'); $table->json('result_payload')->nullable(); $table->timestamp('checked_at')->nullable(); $table->string('manual_review_status')->nullable(); $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id(); $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete(); $table->string('event'); $table->ipAddress('ip_address')->nullable(); $table->text('user_agent')->nullable(); $table->json('metadata')->nullable(); $table->timestamps(); $table->index(['event', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('audit_logs'); Schema::dropIfExists('gtk_checks'); Schema::dropIfExists('otp_verifications'); Schema::dropIfExists('user_roles'); Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['phone','phone_verified_at','consent_at','is_active','otp_verified_at','gtk_check_verified_at','leadership_position'])); }
};
