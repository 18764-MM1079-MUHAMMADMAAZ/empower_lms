<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\LiftSuspension;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Departments\Models\Department;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Models\TrainingRole;
use Closure;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    private function assertDatabaseRefuses(Closure $write): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->getCode());

            return;
        }

        $this->fail('The database accepted it.');
    }

    public function test_a_practice_id_is_unique_within_its_partner_only(): void
    {
        Company::factory()->create(['external_practice_id' => 'ab1']);
        Company::factory()->create(['external_practice_id' => 'ab1', 'partner' => MarketplacePartner::CareCloud]);
        Company::factory()->create(['external_practice_id' => 'AB1']);

        $this->assertDatabaseCount('companies', 3);
        $this->assertDatabaseRefuses(fn () => Company::factory()->create(['external_practice_id' => 'ab1']));
    }

    public function test_a_person_joins_a_company_once_but_can_join_several(): void
    {
        $member = CompanyMember::factory()->create();
        CompanyMember::factory()->for($member->user)->create();

        $this->assertSame(2, $member->user->memberships()->count());
        $this->assertDatabaseRefuses(fn () => CompanyMember::factory()->for($member->user)->for($member->company)->create());
    }

    public function test_a_marketplace_user_id_belongs_to_one_user(): void
    {
        ExternalIdentity::factory()->create(['external_user_id' => '53']);

        $this->assertDatabaseRefuses(fn () => ExternalIdentity::factory()->create(['external_user_id' => '53']));
    }

    public function test_people_and_companies_with_history_cannot_be_deleted(): void
    {
        $member = CompanyMember::factory()->create();

        $this->assertDatabaseRefuses(fn () => User::query()->whereKey($member->user_id)->delete());
        $this->assertDatabaseRefuses(fn () => $member->company->delete());
    }

    public function test_a_membership_returns_only_when_no_reason_is_left(): void
    {
        $member = CompanyMember::factory()->create();
        $manager = User::factory()->create();
        $suspend = app(SuspendMembership::class);
        $lift = app(LiftSuspension::class);

        $suspend->handle($member, SuspensionReason::MarketplaceInactive);
        $suspend->handle($member, SuspensionReason::RemovedByCompany, $manager);
        $this->assertFalse($lift->handle($member, SuspensionReason::MarketplaceInactive)->isActive());
        $this->assertTrue($lift->handle($member, SuspensionReason::RemovedByCompany, $manager)->isActive());

        $this->assertDatabaseHas('membership_suspensions', ['reason' => 'removed_by_company', 'started_by' => $manager->id, 'ended_by' => $manager->id]);
    }

    public function test_repeating_a_suspension_changes_nothing_and_it_can_recur_later(): void
    {
        $member = CompanyMember::factory()->create();
        $suspend = app(SuspendMembership::class);

        $suspend->handle($member, SuspensionReason::MarketplaceInactive);
        $suspend->handle($member, SuspensionReason::MarketplaceInactive);
        $this->assertDatabaseCount('membership_suspensions', 1);
        $this->assertDatabaseRefuses(fn () => $member->suspensions()->create(['reason' => SuspensionReason::MarketplaceInactive, 'started_at' => now()]));

        app(LiftSuspension::class)->handle($member, SuspensionReason::MarketplaceInactive);
        $this->assertFalse($suspend->handle($member, SuspensionReason::MarketplaceInactive)->isActive());
        $this->assertDatabaseCount('membership_suspensions', 2);
    }

    public function test_suspension_in_one_company_leaves_the_others_alone(): void
    {
        $member = CompanyMember::factory()->create();
        $other = CompanyMember::factory()->for($member->user)->create();

        app(SuspendMembership::class)->handle($member, SuspensionReason::RemovedByCompany);

        $this->assertTrue($other->fresh()->isActive());
    }

    public function test_departments_cannot_reach_into_another_company(): void
    {
        $department = Department::factory()->create();
        $member = CompanyMember::factory()->for($department->company)->create();
        $outsider = CompanyMember::factory()->create();

        Department::factory()->for($department->company)->create(['parent_id' => $department->id]);
        $department->members()->attach($member, ['company_id' => $department->company_id]);
        $this->assertSame(1, $department->members()->count());

        $this->assertDatabaseRefuses(fn () => Department::factory()->create(['parent_id' => $department->id]));

        foreach (['members', 'managers'] as $relation) {
            foreach ([$department->company_id, $outsider->company_id] as $companyId) {
                $this->assertDatabaseRefuses(fn () => $department->{$relation}()->attach($outsider, ['company_id' => $companyId]));
            }
        }
    }

    public function test_status_and_role_cannot_be_mass_assigned(): void
    {
        $this->assertSame([], array_intersect(
            [...(new User)->getFillable(), ...(new Company)->getFillable(), ...(new CompanyMember)->getFillable(), ...(new Department)->getFillable()],
            ['status', 'membership_status', 'training_role_id', 'role_source', 'company_id', 'user_id', 'parent_id', 'initial_admin_assigned_at'],
        ));
    }

    public function test_seeders_can_run_again_without_overwriting(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        TrainingRole::query()->where('key', 'np')->update(['name' => 'Nurse Practitioner']);

        $this->seed([ReferenceDataSeeder::class, DemoSeeder::class, DemoSeeder::class]);

        $this->assertDatabaseCount('training_roles', 4);
        $this->assertDatabaseHas('training_roles', ['key' => 'np', 'name' => 'Nurse Practitioner']);
        $this->assertDatabaseCount('companies', 2);
    }
}
