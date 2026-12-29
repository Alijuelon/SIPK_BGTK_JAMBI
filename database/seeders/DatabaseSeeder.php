<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            SystemAccountSeeder::class,
        ]);

        $this->call(match ((string) config('sipk.seed.profile', 'dev')) {
            'manual' => ManualFlowSeeder::class,
            'lengkap' => DataLengkapSeeder::class,
            default => DevDataSeeder::class,
        });
    }
}
