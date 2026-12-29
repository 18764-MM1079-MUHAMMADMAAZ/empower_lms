<?php

namespace Database\Factories;

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleRequest>
 */
class RoleRequestFactory extends Factory
{
    protected $model = RoleRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_member_id' => CompanyMember::factory(),
            'company_id' => fn (array $request) => CompanyMember::query()->findOrFail($request['company_member_id'])->company_id,
            'role' => AccessRole::CompanyAdmin->value,
            'status' => RoleRequestStatus::Pending,
            'reason' => fake()->sentence(),
            'requested_at' => now(),
        ];
    }
}
