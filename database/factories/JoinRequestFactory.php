<?php

namespace Database\Factories;

use App\Modules\Companies\Enums\JoinRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\JoinRequest;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JoinRequest>
 */
class JoinRequestFactory extends Factory
{
    protected $model = JoinRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'external_user_id' => (string) fake()->unique()->randomNumber(6, true),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'training_role_id' => TrainingRole::factory(),
            'status' => JoinRequestStatus::Open,
            'requested_at' => now(),
        ];
    }
}
