<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Reference data only, safe to run repeatedly. Creates no users. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AccessSeeder::class, OrganisationSeeder::class]);
    }
}
