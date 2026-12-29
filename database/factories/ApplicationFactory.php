<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Application;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'user_id' => User::factory(),
            'status' => 'draft',
        ];
    }

    public function activeParticipant(): static
    {
        return $this->state(fn () => ['status' => 'active_participant']);
    }
}
