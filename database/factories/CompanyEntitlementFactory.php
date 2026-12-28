<?php

namespace Database\Factories;

use App\Modules\Companies\Models\Company;
use App\Modules\Entitlements\Enums\AccessScope;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyEntitlement>
 */
class CompanyEntitlementFactory extends Factory
{
    protected $model = CompanyEntitlement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'external_entitlement_id' => 'order:'.fake()->unique()->randomNumber(6, true),
            'product' => 'professional',
            'access_scope' => AccessScope::PracticeWide,
            'status' => EntitlementStatus::Active,
            'starts_at' => now()->subMonth(),
            'external_version' => 1,
            'last_synced_at' => now(),
        ];
    }
}
