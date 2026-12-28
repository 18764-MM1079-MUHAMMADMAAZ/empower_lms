<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyMember>
 */
class CompanyMemberFactory extends Factory
{
    protected $model = CompanyMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'training_role_id' => TrainingRole::factory(),
            'role_source' => TrainingRoleSource::User,
            'joined_at' => now(),
        ];
    }
}
