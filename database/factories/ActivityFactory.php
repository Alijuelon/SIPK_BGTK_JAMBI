<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    protected $model = Activity::class;

    public function definition(): array
    {
        $starts = now('Asia/Jakarta')->addDays(10);

        return [
            'title' => fake()->unique()->sentence(4),
            'type' => fake()->randomElement(['Pelatihan', 'Workshop', 'Seminar']),
            'mode' => fake()->randomElement(['Luring', 'Daring', 'Hybrid']),
            'description' => fake()->paragraph(),
            'location' => fake()->city(),
            'level' => fake()->randomElement(['SD', 'SMP', 'SMA']),
            'region' => fake()->randomElement(['Kota Bandung', 'Kabupaten Bandung', 'Kota Cimahi']),
            'gtk_type' => fake()->randomElement(['Guru Kelas', 'Guru Mapel', 'Kepala Sekolah']),
            'starts_at' => $starts->toDateString(),
            'ends_at' => $starts->copy()->addDays(4)->toDateString(),
            'registration_opens_at' => now('Asia/Jakarta')->subDays(5)->toDateString(),
            'registration_closes_at' => now('Asia/Jakarta')->addDays(5)->toDateString(),
            'quota' => 40,
            'minimum_attendance' => 80,
            'passing_score' => 70,
            'status' => 'draft',
            'approval_status' => 'draft',
            'required_documents' => ['Surat Tugas', 'KTP'],
            'created_by' => User::factory(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['approval_status' => 'approved']);
    }

    public function open(): static
    {
        return $this->state(fn () => [
            'approval_status' => 'approved',
            'status' => 'open',
            'approved_at' => now(),
            'submitted_at' => now()->subDay(),
        ]);
    }
}
