<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_documents')) {
            Schema::create('activity_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->string('category', 20); // kak | tor | rab | dokumentasi
                $table->string('title');
                $table->string('notes', 500)->nullable();
                $table->string('path');
                $table->string('original_name');
                $table->string('mime')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('sha256', 64)->nullable();
                $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['activity_id', 'category'], 'activity_documents_category_idx');
            });
        }

        if (! Schema::hasTable('activity_logistics')) {
            Schema::create('activity_logistics', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
                $table->string('category', 20); // ruangan | konsumsi
                $table->string('item_name');
                $table->unsignedInteger('quantity')->default(1);
                $table->string('unit', 50)->nullable();
                $table->string('notes', 500)->nullable();
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['activity_id', 'category'], 'activity_logistics_category_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logistics');
        Schema::dropIfExists('activity_documents');
    }
};
