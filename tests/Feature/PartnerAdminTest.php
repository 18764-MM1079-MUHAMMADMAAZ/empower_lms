<?php

namespace Tests\Feature;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\FollowPartnerAdmin;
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

class PartnerAdminTest extends TestCase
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
            'talkEHR Administrator with the flag' => [['partner_role' => 'Administrator', 'partner_is_admin' => true], 'talkehr', true, 'admin'],
            'talkEHR Administrator without the flag' => [['partner_role' => 'Administrator', 'partner_is_admin' => false], 'talkehr', false, 'admin'],
            'admin on record' => [['partner_role' => null, 'is_admin_on_record' => true], 'marketplace', true, 'provider'],
            'CareCloud Office Manager' => [['partner_role' => 'OFFICE MANAGER'], 'cch', true, 'office_manager'],
            'CareCloud Company Manager' => [['partner_role' => 'Company Manager', 'partner_is_admin' => null], 'cch', true, 'admin'],
            'CareCloud Office Manager with other jobs' => [['partner_role' => 'Provider, Office Manager', 'partner_is_admin' => null], 'cch', true, 'provider'],
            'talkEHR Office Manager' => [['partner_role' => 'Office Manager'], 'talkehr', false, 'office_manager'],
            'provider' => [['partner_role' => 'Provider'], 'cch', false, 'provider'],
            'unknown job' => [['partner_role' => 'Admin Assistant'], 'talkehr', false, 'provider'],
            'no job' => [['partner_role' => null], 'talkehr', false, 'provider'],
        ];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('people')]
    public function test_who_the_marketplace_reports_as_admin_becomes_practice_admin(array $claims, string $partner, bool $isAdmin, string $trainingRole): void
    {
        $member = $this->join($claims, $partner);

        $this->assertSame($isAdmin ? [AccessRole::CompanyAdmin] : [], $this->roles($member));
        $this->assertSame($isAdmin, $member->company->initial_admin_assigned_at !== null);
        $this->assertSame($trainingRole, $member->trainingRole->key);
        $this->get(route('company.people'))->assertStatus($isAdmin ? 200 : 403);
        $this->assertSame($isAdmin ? 1 : 0, AuditLog::query()->where('action', 'access_role.granted')->whereNull('actor_id')->count());
    }

    public function test_a_practice_can_have_several_admins_without_approval(): void
    {
        $first = $this->join(['partner_is_admin' => true]);
        $second = $this->joinInvited($first->company, ['sub' => '54', 'partner_is_admin' => true]);
        $learner = $this->joinInvited($first->company, ['sub' => '55', 'partner_is_admin' => false]);

        $this->assertSame([[AccessRole::CompanyAdmin], [AccessRole::CompanyAdmin], []], [$this->roles($first), $this->roles($second), $this->roles($learner)]);
        $this->assertDatabaseEmpty('role_requests');
    }

    /** @param  array<string, mixed>  $claims */
    private function signInAgain(CompanyMember $member, array $claims): void
    {
        app(FollowPartnerAdmin::class)->handle($member, MarketplaceIdentity::fromClaims($claims + FakeMarketplace::claims()));
    }

    public function test_the_role_follows_what_the_marketplace_says_later(): void
    {
        $member = $this->join(['partner_is_admin' => false]);

        $this->signInAgain($member, ['partner_is_admin' => true]);
        $this->assertSame([AccessRole::CompanyAdmin], $this->roles($member));

        // Nothing said is not a no.
        $this->signInAgain($member, ['partner_is_admin' => null, 'partner_role' => null]);
        $this->assertSame([AccessRole::CompanyAdmin], $this->roles($member));

        $this->signInAgain($member, ['partner_is_admin' => false]);
        $this->assertSame([], $this->roles($member));
        $this->assertSame(1, AuditLog::query()->where('action', 'access_role.revoked')->whereNull('actor_id')->count());
    }

    public function test_what_an_admin_decided_in_the_lms_stays_until_the_marketplace_changes_its_mind(): void
    {
        $removed = $this->join(['partner_is_admin' => true]);
        app(ChangeAccessRole::class)->revoke($removed, AccessRole::CompanyAdmin, $this->platformAdmin());
        $this->signInAgain($removed, ['partner_is_admin' => true]);
        $this->assertSame([], $this->roles($removed));

        $appointed = $this->joinInvited($removed->company, ['sub' => '54', 'partner_is_admin' => false]);
        app(ChangeAccessRole::class)->grant($appointed, AccessRole::CompanyAdmin, $this->platformAdmin());
        $this->signInAgain($appointed, ['sub' => '54', 'partner_is_admin' => false]);
        $this->assertSame([AccessRole::CompanyAdmin], $this->roles($appointed));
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
