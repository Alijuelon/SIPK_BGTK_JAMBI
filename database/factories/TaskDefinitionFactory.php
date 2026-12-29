<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\TaskDefinition;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskDefinition>
 */
class TaskDefinitionFactory extends Factory
{
    protected $model = TaskDefinition::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'activity_class_id' => null,
            'created_by' => User::factory(),
            'title' => fake()->unique()->sentence(4),
            'instructions' => fake()->paragraph(),
            'due_at' => now()->addDays(3),
            'grading_due_at' => now()->addDays(7),
            'allowed_mimes' => ['pdf', 'doc', 'docx'],
            'max_size_kb' => 10240,
            'status' => 'published',
        ];
    }
}
