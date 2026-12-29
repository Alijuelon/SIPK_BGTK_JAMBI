<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assessment_settings')) {
            Schema::create('assessment_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assessment_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedTinyInteger('max_attempts')->default(1);
                $table->unsignedInteger('duration_minutes');
                $table->timestamp('opens_at')->nullable();
                $table->timestamp('closes_at')->nullable();
                $table->boolean('show_explanations')->default(false);
                $table->boolean('auto_submit')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('question_options')) {
            Schema::create('question_options', function (Blueprint $table) {
                $table->id();
                $table->foreignId('question_id')->constrained('assessment_questions')->cascadeOnDelete();
                $table->string('label');
                $table->string('value');
                $table->unsignedInteger('position')->default(1);
                $table->boolean('is_correct')->default(false);
                $table->text('explanation')->nullable();
                $table->timestamps();
                $table->unique(['question_id', 'value']);
                $table->index(['question_id', 'position']);
            });
        }

        if (! Schema::hasTable('task_definitions')) {
            Schema::create('task_definitions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('activity_class_id')->nullable()->constrained('activity_classes')->nullOnDelete();
                $table->foreignUuid('created_by')->constrained('users');
                $table->string('title');
                $table->text('instructions');
                $table->timestamp('due_at');
                $table->timestamp('grading_due_at')->nullable();
                $table->json('allowed_mimes')->nullable();
                $table->unsignedInteger('max_size_kb')->default(10240);
                $table->string('status')->default('published');
                $table->timestamps();
                $table->index(['activity_id', 'activity_class_id']);
            });
        }

        if (! Schema::hasTable('activity_score_settings')) {
            Schema::create('activity_score_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('activity_id')->unique()->constrained()->cascadeOnDelete();
                $table->decimal('pre_test_weight', 5, 2)->default(20);
                $table->decimal('post_test_weight', 5, 2)->default(40);
                $table->decimal('task_weight', 5, 2)->default(40);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('survey_completions')) {
            Schema::create('survey_completions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('completed_at');
                $table->timestamps();
                $table->unique(['assessment_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('survey_responses')) {
            Schema::create('survey_responses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
                $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
                $table->foreignId('question_id')->constrained('assessment_questions')->cascadeOnDelete();
                $table->string('answer')->nullable();
                $table->unsignedTinyInteger('scale_value')->nullable();
                $table->text('comment')->nullable();
                $table->timestamps();
                $table->index(['assessment_id', 'question_id']);
            });
        }

        Schema::table('evaluations_and_tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('evaluations_and_tasks', 'activity_id')) {
                $table->foreignId('activity_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'activity_class_id')) {
                $table->foreignId('activity_class_id')->nullable()->after('activity_id')->constrained('activity_classes')->nullOnDelete();
            }
            $table->foreignId('class_session_id')->nullable()->change();
            if (! Schema::hasColumn('evaluations_and_tasks', 'task_definition_id')) {
                $table->foreignId('task_definition_id')->nullable()->after('task_id')->constrained('task_definitions')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'evaluation_type')) {
                $table->string('evaluation_type')->default('assessment')->after('task_definition_id');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'attempt_number')) {
                $table->unsignedTinyInteger('attempt_number')->default(1)->after('evaluation_type');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'server_started_at')) {
                $table->timestamp('server_started_at')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'server_submitted_at')) {
                $table->timestamp('server_submitted_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'auto_submitted')) {
                $table->boolean('auto_submitted')->default(false)->after('server_submitted_at');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'is_late')) {
                $table->boolean('is_late')->default(false)->after('auto_submitted');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'graded_by')) {
                $table->foreignUuid('graded_by')->nullable()->after('feedback')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'graded_at')) {
                $table->timestamp('graded_at')->nullable()->after('graded_by');
            }
            if (! Schema::hasColumn('evaluations_and_tasks', 'finalized_at')) {
                $table->timestamp('finalized_at')->nullable()->after('graded_at');
            }
        });

        // Add supporting index on user_id before dropping composite unique index (MySQL FK requirement)
        if (! Schema::hasIndex('evaluations_and_tasks', ['user_id', 'assessment_id', 'attempt_number'])) {
            Schema::table('evaluations_and_tasks', function (Blueprint $table) {
                $table->index(['user_id', 'assessment_id', 'attempt_number']);
                $table->index(['task_definition_id', 'user_id']);
            });
        }
        if (Schema::hasIndex('evaluations_and_tasks', 'evaluations_and_tasks_user_id_assessment_id_task_id_unique')) {
            Schema::table('evaluations_and_tasks', function (Blueprint $table) {
                $table->dropUnique('evaluations_and_tasks_user_id_assessment_id_task_id_unique');
            });
        }

        Schema::table('assessment_questions', function (Blueprint $table) {
            if (! Schema::hasColumn('assessment_questions', 'created_by')) {
                $table->foreignUuid('created_by')->nullable()->after('locked_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('assessment_questions', 'allow_multiple')) {
                $table->boolean('allow_multiple')->default(false)->after('type');
            }
            if (! Schema::hasIndex('assessment_questions', ['assessment_id', 'position'])) {
                $table->index(['assessment_id', 'position']);
            }
        });

        Schema::table('learning_materials', function (Blueprint $table) {
            $table->foreignId('class_session_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->foreignId('class_session_id')->nullable(false)->change();
        });
        Schema::table('assessment_questions', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropIndex(['assessment_id', 'position']);
            $table->dropColumn(['created_by', 'allow_multiple']);
        });
        Schema::table('evaluations_and_tasks', function (Blueprint $table) {
            $table->dropForeign(['activity_id']);
            $table->dropForeign(['activity_class_id']);
            $table->dropForeign(['task_definition_id']);
            $table->dropForeign(['graded_by']);
            $table->dropIndex(['user_id', 'assessment_id', 'attempt_number']);
            $table->dropIndex(['task_definition_id', 'user_id']);
            $table->dropColumn([
                'activity_id', 'activity_class_id', 'task_definition_id', 'evaluation_type',
                'attempt_number', 'server_started_at', 'server_submitted_at', 'auto_submitted',
                'is_late', 'graded_by', 'graded_at', 'finalized_at',
            ]);
        });
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('survey_completions');
        Schema::dropIfExists('activity_score_settings');
        Schema::dropIfExists('task_definitions');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('assessment_settings');
    }
};
