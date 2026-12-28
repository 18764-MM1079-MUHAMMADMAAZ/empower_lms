<?php

namespace Tests\Feature;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\LearningAccess;
use App\Modules\Entitlements\Enums\SyncResult;
use App\Modules\Entitlements\Exceptions\EntitlementBelongsToAnotherCompany;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Enums\AccessRole;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class EntitlementTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private CompanyMember $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->member = CompanyMember::factory()->create();
    }

    private function sync(int $version, EntitlementStatus $status, ?CarbonImmutable $endsAt = null, string $id = 'order:1', ?CarbonImmutable $startsAt = null): SyncResult
    {
        return app(SyncEntitlement::class)->handle($this->member->company, new EntitlementState($id, $version, $status, $startsAt ?? CarbonImmutable::now()->subDay(), $endsAt));
    }

    private function access(): LearningAccess
    {
        return app(AccessDecision::class)->for($this->member->user, $this->member->company);
    }

    public function test_access_follows_the_purchase_through_its_life(): void
    {
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());

        foreach ([
            [1, EntitlementStatus::Active, LearningAccess::Allowed],
            [2, EntitlementStatus::Suspended, LearningAccess::NoEntitlement],
            [3, EntitlementStatus::Active, LearningAccess::Allowed],
            [4, EntitlementStatus::Expired, LearningAccess::NoEntitlement],
            [5, EntitlementStatus::Active, LearningAccess::Allowed],
            [6, EntitlementStatus::Revoked, LearningAccess::NoEntitlement],
        ] as [$version, $status, $expected]) {
            $this->assertSame(SyncResult::Applied, $this->sync($version, $status));
            $this->assertSame($expected, $this->access(), "Version {$version}");
        }

        $this->assertDatabaseCount('company_entitlements', 1);
        $this->assertTrue($this->member->fresh()->isActive(), 'The membership itself is left alone.');
    }

    public function test_access_starts_and_ends_on_time_without_another_report(): void
    {
        $this->sync(1, EntitlementStatus::Active, CarbonImmutable::now()->addDays(10), startsAt: CarbonImmutable::now()->addDay());
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());

        $this->travel(1)->days();
        $this->assertSame(LearningAccess::Allowed, $this->access());

        $this->travel(9)->days();
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
    }

    public function test_late_and_repeated_reports_change_nothing(): void
    {
        $this->sync(5, EntitlementStatus::Suspended);
        $this->travel(1)->minutes();

        $this->assertSame(SyncResult::AlreadyKnown, $this->sync(4, EntitlementStatus::Active));
        $this->assertSame(SyncResult::AlreadyKnown, $this->sync(5, EntitlementStatus::Active));

        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        $this->assertSame(1, AuditLog::query()->count());
        $this->assertTrue(CompanyEntitlement::query()->sole()->last_synced_at->equalTo(now()));
    }

    public function test_a_revoked_entitlement_stays_revoked(): void
    {
        $this->sync(1, EntitlementStatus::Revoked);

        $this->assertSame(SyncResult::RefusedRevoked, $this->sync(2, EntitlementStatus::Active));
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());

        $this->sync(1, EntitlementStatus::Active, id: 'order:2');
        $this->assertSame(LearningAccess::Allowed, $this->access());
    }

    public function test_cancelling_one_of_two_purchases_keeps_access(): void
    {
        $this->sync(1, EntitlementStatus::Active);
        $this->sync(1, EntitlementStatus::Active, id: 'order:2');

        $this->sync(2, EntitlementStatus::Revoked);
        $this->assertSame(LearningAccess::Allowed, $this->access());

        $this->sync(2, EntitlementStatus::Revoked, id: 'order:2');
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
    }

    public function test_an_entitlement_never_moves_to_another_company(): void
    {
        CompanyEntitlement::factory()->create(['external_entitlement_id' => 'order:1']);

        try {
            $this->sync(9, EntitlementStatus::Active);
            $this->fail('It moved.');
        } catch (EntitlementBelongsToAnotherCompany) {
            $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        }
    }

    public function test_dates_in_another_time_zone_are_stored_in_utc(): void
    {
        $this->sync(1, EntitlementStatus::Active, CarbonImmutable::parse('2040-06-01 00:00', 'America/New_York'));

        $this->assertDatabaseHas('company_entitlements', ['ends_at' => '2040-06-01 04:00:00']);
    }

    public function test_changes_are_audited_but_a_version_alone_is_not(): void
    {
        $start = CarbonImmutable::now()->subDay();
        $this->sync(1, EntitlementStatus::Active, startsAt: $start);
        $this->sync(2, EntitlementStatus::Active, startsAt: $start);
        $this->sync(3, EntitlementStatus::Suspended, startsAt: $start);

        $entries = AuditLog::query()->where('action', 'entitlement.changed')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertSame(['active', 'suspended'], [$entries[1]->before['status'], $entries[1]->after['status']]);
        $this->assertSame($this->member->company_id, $entries[1]->company_id);
    }

    public function test_every_other_condition_is_needed_too(): void
    {
        $this->sync(1, EntitlementStatus::Active);
        $this->assertSame(LearningAccess::Allowed, $this->access());

        $stranger = CompanyMember::factory()->create();
        $this->assertSame(LearningAccess::NotAMember, app(AccessDecision::class)->for($stranger->user, $this->member->company));

        app(SuspendMembership::class)->handle($this->member, SuspensionReason::RemovedByCompany);
        $this->assertSame(LearningAccess::MembershipSuspended, $this->access());

        Company::query()->whereKey($this->member->company_id)->update(['status' => CompanyStatus::Suspended]);
        $this->assertSame(LearningAccess::CompanySuspended, $this->access());

        $this->member->user->newQuery()->whereKey($this->member->user_id)->update(['status' => UserStatus::Blocked]);
        $this->assertSame(LearningAccess::UserBlocked, $this->access());
    }

    public function test_my_training_explains_a_missing_package_and_managers_keep_their_pages(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $admin = $this->member($this->member->company, AccessRole::CompanyAdmin);
        $this->actingAs($admin->user);

        $this->get(route('dashboard'))->assertOk()->assertSee('no active training package')->assertDontSee('No courses yet');
        $this->get(route('company.people'))->assertOk();

        $this->sync(1, EntitlementStatus::Active);
        $this->get(route('dashboard'))->assertOk()->assertSee('No courses yet')->assertDontSee('no active training package');
    }

    public function test_platform_admins_see_which_companies_have_a_package(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        CompanyEntitlement::factory()->for($this->member->company)->create(['status' => EntitlementStatus::Suspended]);
        $this->actingAs($this->platformAdmin());

        $this->get(route('platform.companies'))->assertOk()->assertSeeInOrder([$this->member->company->name, 'None']);

        CompanyEntitlement::factory()->for($this->member->company)->create();
        $this->get(route('platform.companies'))->assertDontSee('None');
    }
}
