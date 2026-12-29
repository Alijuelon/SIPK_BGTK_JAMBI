<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Assessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'type' => 'pre_test',
            'title' => fake()->unique()->sentence(4),
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_minutes' => 30,
            'status' => 'published',
        ];
    }

    public function survey(): static
    {
        return $this->state(fn () => ['type' => 'survey']);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft']);
    }
}
