<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\ExternalIdentity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExternalIdentity>
 */
class ExternalIdentityFactory extends Factory
{
    protected $model = ExternalIdentity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => ExternalIdentity::MARKETPLACE,
            'external_user_id' => (string) fake()->unique()->randomNumber(8, true),
            'external_email' => fake()->safeEmail(),
        ];
    }
}
