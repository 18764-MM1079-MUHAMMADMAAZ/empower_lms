<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function blocked(): static
    {
        return $this->state(['status' => UserStatus::Blocked]);
    }
}
