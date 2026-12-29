<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    protected $model = Announcement::class;

    public function definition(): array
    {
        $title = fake()->unique()->sentence(6);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'category' => fake()->randomElement(['Pendaftaran', 'Jadwal', 'Kebijakan']),
            'summary' => fake()->sentence(12),
            'body' => fake()->paragraphs(2, true),
            'status' => 'draft',
            'published_at' => null,
            'pinned' => false,
            'author_id' => User::factory(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
    }

    public function pinned(): static
    {
        return $this->state(fn () => ['pinned' => true]);
    }
}
