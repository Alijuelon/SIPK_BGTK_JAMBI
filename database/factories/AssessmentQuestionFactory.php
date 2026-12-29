<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentQuestion>
 */
class AssessmentQuestionFactory extends Factory
{
    protected $model = AssessmentQuestion::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'type' => 'multiple_choice',
            'allow_multiple' => false,
            'prompt' => fake()->sentence().'?',
            'options' => ['A', 'B'],
            'answer_key' => json_encode(['A']),
            'weight' => 10,
            'position' => 1,
        ];
    }

    public function essay(): static
    {
        return $this->state(fn () => [
            'type' => 'essay',
            'options' => null,
            'answer_key' => null,
        ]);
    }

    public function scale(): static
    {
        return $this->state(fn () => [
            'type' => 'scale',
            'options' => ['1', '2', '3', '4', '5'],
            'answer_key' => null,
        ]);
    }
}
