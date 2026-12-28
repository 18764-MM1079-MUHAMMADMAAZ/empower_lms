<?php

namespace Database\Factories;

use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingRole>
 */
class TrainingRoleFactory extends Factory
{
    protected $model = TrainingRole::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->jobTitle(),
        ];
    }
}
