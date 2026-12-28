<?php

namespace Database\Factories;

use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Enums\MarketplacePartner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(3),
            'partner' => MarketplacePartner::TalkEhr,
            'external_practice_id' => (string) fake()->unique()->randomNumber(7, true),
            'state_code' => 'TX',
        ];
    }
}
