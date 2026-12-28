<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'training_role_id' => TrainingRole::factory(),
            'invited_by' => User::factory(),
            'token_hash' => Invitation::hash(Str::random(64)),
            'status' => InvitationStatus::Open,
            'last_sent_at' => now()->subHour(),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }
}
