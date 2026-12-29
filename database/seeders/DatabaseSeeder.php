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

        if ((string) config('sipk.seed.profile', 'dev') === 'manual') {
            $this->call(ManualFlowSeeder::class);

            return;
        }

        $this->call(DevDataSeeder::class);
    }
}
