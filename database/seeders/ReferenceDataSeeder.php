<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Data the application cannot work without. Run it on every deployment, after the migrations. */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([TrainingRoleSeeder::class, AccessRoleSeeder::class]);
    }
}
