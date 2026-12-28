<?php

namespace Tests\Feature;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Models\TrainingRole;
use App\Modules\Roles\Services\CompanyAccess;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class FirstAdminTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private FakeMarketplace $marketplace;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->marketplace = new FakeMarketplace;
    }

    /** @param  array<string, mixed>  $claims */
    private function join(array $claims = [], string $partner = 'talkehr'): CompanyMember
    {
        $claims += FakeMarketplace::claims();
        $claims['practice']['partner'] = $partner;
        $practice = FakeMarketplace::practiceExample();
        $practice['practice']['partner'] = $partner;
        $this->marketplace->practices["{$partner}/1011163"] = $practice;
        session([MarketplaceSignInController::PENDING_IDENTITY => $claims, MarketplaceSignInController::PENDING_SINCE => now()->getTimestamp()]);

        Livewire::test('pages::onboarding')->set('role', 'provider')->call('confirm')->assertRedirect(route('dashboard'));

        return CompanyMember::query()->with(['user', 'company', 'trainingRole'])->latest('id')->first();
    }

    /** @param  array<string, mixed>  $claims */
    private function joinInvited(Company $company, array $claims): CompanyMember
    {
        Invitation::factory()->for($company)->for(TrainingRole::query()->where('key', 'provider')->sole())->create(['external_user_id' => $claims['sub']]);

        return $this->join($claims);
    }

    /** @return list<AccessRole> */
    private function roles(CompanyMember $member): array
    {
        return app(CompanyAccess::class)->rolesOf($member);
    }

    /** @return array<string, array{array<string, mixed>, string, bool, string}> */
    public static function people(): array
    {
        return [
            'talkEHR admin flag' => [['partner_role' => 'Provider', 'partner_is_admin' => true], 'talkehr', true, 'provider'],
            'Administrator' => [['partner_role' => 'Administrator'], 'talkehr', true, 'admin'],
            'admin on record' => [['partner_role' => null, 'is_admin_on_record' => true], 'marketplace', true, 'provider'],
            'CareCloud Office Manager' => [['partner_role' => 'OFFICE MANAGER'], 'cch', true, 'office_manager'],
            'CareCloud Office Manager with other jobs' => [['partner_role' => 'Provider, Office Manager', 'partner_is_admin' => null], 'cch', true, 'provider'],
            'talkEHR Office Manager' => [['partner_role' => 'Office Manager'], 'talkehr', false, 'office_manager'],
            'provider' => [['partner_role' => 'Provider'], 'cch', false, 'provider'],
            'unknown job' => [['partner_role' => 'Admin Assistant'], 'talkehr', false, 'provider'],
            'no job' => [['partner_role' => null], 'talkehr', false, 'provider'],
        ];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('people')]
    public function test_the_first_partner_admin_becomes_company_admin(array $claims, string $partner, bool $isAdmin, string $trainingRole): void
    {
        $member = $this->join($claims, $partner);

        $this->assertSame($isAdmin ? [AccessRole::CompanyAdmin] : [], $this->roles($member));
        $this->assertSame($isAdmin, $member->company->initial_admin_assigned_at !== null);
        $this->assertSame($trainingRole, $member->trainingRole->key);
        $this->get(route('company.people'))->assertStatus($isAdmin ? 200 : 403);
        $this->assertSame($isAdmin ? 1 : 0, AuditLog::query()->where('action', 'access_role.granted')->whereNull('actor_id')->count());
    }

    public function test_a_later_partner_admin_is_a_learner(): void
    {
        $first = $this->join(['partner_is_admin' => true]);

        $second = $this->joinInvited($first->company, ['sub' => '54', 'partner_is_admin' => true]);

        $this->assertSame([], $this->roles($second));
        $this->assertSame([AccessRole::CompanyAdmin], $this->roles($first));
    }

    public function test_the_first_admin_can_arrive_after_other_people(): void
    {
        $provider = $this->join(['partner_role' => 'Provider']);

        $admin = $this->joinInvited($provider->company, ['sub' => '54', 'partner_is_admin' => true]);

        $this->assertSame([[], [AccessRole::CompanyAdmin]], [$this->roles($provider), $this->roles($admin)]);
    }

    public function test_nobody_inherits_the_role_of_a_removed_admin(): void
    {
        $first = $this->join(['partner_is_admin' => true]);
        app(ChangeAccessRole::class)->revoke($first, AccessRole::CompanyAdmin, by: null);

        $this->assertSame([], $this->roles($this->joinInvited($first->company, ['sub' => '54', 'partner_is_admin' => true])));
    }

    public function test_an_admin_appointed_by_a_person_counts_as_the_first(): void
    {
        $company = Company::factory()->create(['external_practice_id' => '1011163']);
        $this->member($company, AccessRole::CompanyManager);
        $this->assertNull($company->fresh()->initial_admin_assigned_at);
        $member = $this->member($company);
        app(ChangeAccessRole::class)->grant($member, AccessRole::CompanyAdmin, $this->platformAdmin());

        $this->assertNotNull($company->fresh()->initial_admin_assigned_at);
        $this->assertSame([], $this->roles($this->joinInvited($company, ['sub' => '54', 'partner_is_admin' => true])));
    }

    public function test_an_unknown_job_is_shown_for_review(): void
    {
        $company = $this->join(['partner_is_admin' => true])->company;
        $admin = auth()->user();
        $unknown = $this->joinInvited($company, ['sub' => '54', 'partner_role' => 'Case Manager']);
        $known = $this->joinInvited($company, ['sub' => '55', 'partner_role' => 'Other Staff']);
        $this->actingAs($admin)->withSession(['company_id' => $company->id]);

        $this->get(route('company.person', $unknown))->assertSee('Job at talkEHR')->assertSee('Case Manager')->assertSee('does not know this job');
        $this->get(route('company.person', $known))->assertSee('Other Staff')->assertDontSee('does not know this job');
        $this->assertSame('Case Manager', AuditLog::query()->where('action', 'member.joined')->where('subject_id', $unknown->id)->sole()->after['partner_role']);
    }
}
