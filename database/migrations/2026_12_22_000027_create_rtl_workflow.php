<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            if (! Schema::hasColumn('activities', 'rtl_due_date')) {
                $table->date('rtl_due_date')->nullable()->after('ends_at');
            }
        });

        Schema::table('evaluations_and_tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('evaluations_and_tasks', 'task_type')) {
                $table->string('task_type', 32)->nullable()->after('evaluation_type');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'application_id')) {
                $table->foreignId('application_id')->nullable()->after('activity_id')->constrained('applications')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'title')) {
                $table->string('title')->nullable()->after('task_type');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'plan_text')) {
                $table->text('plan_text')->nullable()->after('title');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'implementation_text')) {
                $table->text('implementation_text')->nullable()->after('plan_text');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'result_text')) {
                $table->text('result_text')->nullable()->after('implementation_text');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'revision_count')) {
                $table->unsignedTinyInteger('revision_count')->default(0)->after('result_text');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'revision_requested_at')) {
                $table->timestamp('revision_requested_at')->nullable()->after('revision_count');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'revision_due_at')) {
                $table->timestamp('revision_due_at')->nullable()->after('revision_requested_at');
            }
        });

        if (! Schema::hasIndex('evaluations_and_tasks', ['activity_id', 'task_type', 'status'])) {
            Schema::table('evaluations_and_tasks', function (Blueprint $table) {
                $table->index(['activity_id', 'task_type', 'status'], 'eval_rtl_activity_status_idx');
            });
        }

        if (! Schema::hasIndex('evaluations_and_tasks', ['user_id', 'activity_id', 'task_type'])) {
            Schema::table('evaluations_and_tasks', function (Blueprint $table) {
                $table->unique(['user_id', 'activity_id', 'task_type'], 'eval_rtl_user_activity_unique');
            });
        }

        if (! Schema::hasTable('rtl_attachments')) {
            Schema::create('rtl_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('evaluation_id')->constrained('evaluations_and_tasks')->cascadeOnDelete();
                $table->string('original_name');
                $table->string('path');
                $table->string('mime', 150);
                $table->unsignedBigInteger('size');
                $table->string('sha256', 64);
                $table->timestamps();
                $table->index('evaluation_id');
            });
        }

        if (! Schema::hasTable('rtl_reminders')) {
            Schema::create('rtl_reminders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('evaluation_id')->constrained('evaluations_and_tasks')->cascadeOnDelete();
                $table->string('reminder_type', 32);
                $table->timestamp('sent_at');
                $table->timestamps();
                $table->unique(['evaluation_id', 'reminder_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rtl_reminders');
        Schema::dropIfExists('rtl_attachments');

        Schema::table('evaluations_and_tasks', function (Blueprint $table) {
            if (Schema::hasIndex('evaluations_and_tasks', ['user_id', 'activity_id', 'task_type'])) {
                $table->dropUnique('eval_rtl_user_activity_unique');
            }
            if (Schema::hasIndex('evaluations_and_tasks', ['activity_id', 'task_type', 'status'])) {
                $table->dropIndex('eval_rtl_activity_status_idx');
            }
            $columns = array_filter(
                [
                    'task_type', 'application_id', 'title', 'plan_text', 'implementation_text',
                    'result_text', 'revision_count', 'revision_requested_at', 'revision_due_at',
                ],
                fn (string $column) => Schema::hasColumn('evaluations_and_tasks', $column),
            );
            if ($columns !== []) {
                $table->dropConstrainedForeignId('application_id');
                $table->dropColumn(array_values(array_diff($columns, ['application_id'])));
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            if (Schema::hasColumn('activities', 'rtl_due_date')) {
                $table->dropColumn('rtl_due_date');
            }
        });
    }
};
