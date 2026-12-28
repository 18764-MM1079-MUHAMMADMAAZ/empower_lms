<?php

namespace Database\Seeders;

use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Seeder;

/** Needed in every environment. Safe to run again: it never changes a role that exists. */
class TrainingRoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (TrainingRoleKey::cases() as $role) {
            TrainingRole::query()->firstOrCreate(['key' => $role->value], ['name' => $role->label()]);
        }
    }
}
