<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Jobs\ApplyCompanyRules;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\LearningAccess;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Actions\ReconcileAccess;
use App\Modules\Integrations\Marketplace\Actions\StartReconciliation;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Jobs\RunReconciliation;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Integrations\Marketplace\Notifications\ReconciliationNeedsAttention;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private FakeMarketplace $marketplace;

    private Company $company;

    private CompanyEntitlement $order;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Sleep::fake();
        $this->marketplace = new FakeMarketplace;
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['external_practice_id' => '1011163']);
        $this->order = $this->order($this->company, 'order:1');
        $this->ann = $this->member($this->company);
        ExternalIdentity::factory()->for($this->ann->user)->create(['external_user_id' => '53']);
        $this->list($this->order);
        $this->travel(1)->hours();
    }

    private function order(Company $company, string $id): CompanyEntitlement
    {
        return CompanyEntitlement::factory()->for($company)->create(['external_entitlement_id' => $id, 'external_version' => 5]);
    }

    /** @param  array<string, mixed>  $changes  replaces fields */
    private function list(CompanyEntitlement $entitlement, array $changes = []): void
    {
        $this->marketplace->entitlements[] = $changes + [
            'practice' => ['partner' => $entitlement->company->partner->value, 'id' => $entitlement->company->external_practice_id, 'name' => $entitlement->company->name, 'state' => $entitlement->company->state_code],
            'entitlement_id' => $entitlement->external_entitlement_id,
            'order_id' => null,
            'product' => 'professional',
            'access_scope' => 'practice_wide',
            'status' => $entitlement->status->value,
            'starts_at' => $entitlement->starts_at->toIso8601ZuluString(),
            'ends_at' => null,
            'version' => $entitlement->external_version,
        ];
    }

    private function reconcile(bool $isDryRun = false, ?User $by = null, ?ReconciliationRun $approved = null): ReconciliationRun
    {
        return app(ReconcileAccess::class)->handle($isDryRun, $by, $approved);
    }

    /** @return list<string> */
    private function changes(ReconciliationRun $run): array
    {
        return $run->items()->orderBy('id')->get()->map(fn ($item): string => $item->change->value.' '.$item->subject)->all();
    }

    private function access(): LearningAccess
    {
        return app(AccessDecision::class)->for($this->ann->user->fresh(), $this->company->fresh());
    }

    public function test_nothing_changes_when_both_sides_agree(): void
    {
        $this->list($this->order($this->company, 'order:2'));
        $this->list($this->order($this->company, 'order:3'));

        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Completed, [], 'snapshot-1', 3], [$run->status, $this->changes($run), $run->snapshot_id, $run->counts['listed']]);
        $this->assertSame(LearningAccess::Allowed, $this->access());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'entitlement.changed']);
        Notification::assertNothingSent();
    }

    public function test_missed_changes_are_repaired(): void
    {
        Queue::fake([ApplyCompanyRules::class]);
        $this->marketplace->entitlements = [];
        $this->list($this->order, ['status' => 'suspended', 'version' => 6, 'practice' => ['partner' => $this->company->partner->value, 'id' => '1011163', 'name' => 'New name', 'state' => 'OH', 'version' => 3]]);
        $this->list($this->order, ['entitlement_id' => 'order:9']);
        $this->marketplace->entitlements[] = ['entitlement_id' => 'order:77', 'practice' => ['id' => 'unknown'] + $this->marketplace->entitlements[1]['practice']] + $this->marketplace->entitlements[1];

        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Completed, 1], [$run->status, $run->counts['not_in_lms']]);
        $this->assertSame(['practice_changed 1011163', 'updated order:1', 'added order:9'], $this->changes($run));
        $this->assertSame(EntitlementStatus::Suspended, $this->order->refresh()->status);
        $this->assertSame(['New name', 'OH', 3], [$this->company->refresh()->name, $this->company->state_code, $this->company->external_version]);
        $this->assertSame(LearningAccess::Allowed, $this->access());
        $this->assertDatabaseMissing('company_entitlements', ['external_entitlement_id' => 'order:77']);
        Queue::assertPushed(ApplyCompanyRules::class);
        $this->assertSame([], $this->changes($this->reconcile()));
    }

    public function test_a_package_that_is_no_longer_listed_ends_access_until_it_is_back(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->create();
        $other = $this->order(Company::factory()->create(), 'order:2');
        $kept = $this->marketplace->entitlements;
        $this->marketplace->entitlements = [];
        $this->list($other);

        $this->assertSame(['missing order:1'], $this->changes($this->reconcile()));
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        $this->assertSame(EntitlementStatus::Active, $this->order->refresh()->status);
        $this->assertNotNull($enrollment->fresh());
        $this->assertTrue($this->ann->fresh()->isActive());
        $this->assertSame([], $this->changes($this->reconcile()));

        $this->marketplace->entitlements = [...$this->marketplace->entitlements, ...$kept];
        $this->assertSame(['restored order:1'], $this->changes($this->reconcile()));
        $this->assertSame(LearningAccess::Allowed, $this->access());
        $this->assertDatabaseCount('audit_logs', 2 + $this->auditsOfOthers());
    }

    private function auditsOfOthers(): int
    {
        return DB::table('audit_logs')->where('action', '!=', 'entitlement.changed')->count();
    }

    public function test_a_package_reported_while_the_list_was_made_is_kept(): void
    {
        $this->list($this->order(Company::factory()->create(), 'order:2'));
        array_shift($this->marketplace->entitlements);
        $this->order->forceFill(['last_synced_at' => now()])->save();

        $this->assertSame([], $this->changes($this->reconcile()));
        $this->assertSame(LearningAccess::Allowed, $this->access());

        // An event that arrives between the comparison and the change.
        $this->assertFalse(app(SyncEntitlement::class)->markMissing($this->order, now()->subMinute()));
        $this->assertNull($this->order->fresh()->missing_since);
    }

    /** @return array<string, array{array<int, array<string, mixed>>, list<int|string>, string}> */
    public static function brokenAnswers(): array
    {
        return [
            'no connection' => [[], ['down', 'down'], 'no_connection'],
            'server error on the second page' => [[], [], 'server_error'],
            'not allowed' => [[], [403, 403], 'not_authorized'],
            'wrong address' => [[], [404], 'unexpected_status'],
            'total does not match' => [[['total' => 9], ['total' => 9]], [], 'incomplete_list'],
            'another moment' => [[1 => ['snapshot_id' => 'snapshot-2']], [], 'incomplete_list'],
            'total changes' => [[1 => ['total' => 9]], [], 'incomplete_list'],
            'last page missing' => [[['next_cursor' => null]], [], 'incomplete_list'],
            'same page for ever' => [[['next_cursor' => 'page-0'], ['next_cursor' => 'page-0']], [], 'incomplete_list'],
            'nonsense about the next page' => [[['next_cursor' => 12]], [], 'invalid_response'],
            'no word about the next page' => [[['next_cursor' => FakeMarketplace::LEFT_OUT]], [], 'invalid_response'],
            'no list' => [[['entitlements' => null]], [], 'invalid_response'],
            'nonsense in the list' => [[['entitlements' => ['x', 'y']]], [], 'invalid_response'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $pageChanges
     * @param  list<int|string>  $failures
     */
    #[DataProvider('brokenAnswers')]
    public function test_an_incomplete_answer_changes_nothing(array $pageChanges, array $failures, string $problem): void
    {
        $admin = $this->platformAdmin();
        $this->list($this->order($this->company, 'order:2'), ['status' => 'suspended', 'version' => 9]);
        $this->list($this->order($this->company, 'order:3'), ['status' => 'suspended', 'version' => 9]);
        $this->order($this->company, 'order:4');
        $this->marketplace->pageChanges = $pageChanges;
        $this->marketplace->apiFailures = $failures;

        if ($problem === 'server_error') {
            $this->marketplace->failFromCall = 2;
        }

        $run = $this->reconcile();
        $this->assertSame(ReconciliationStatus::Aborted, $run->status);
        $this->assertStringContainsString($problem, $run->problem);
        $this->assertSame([], $this->changes($run));
        $this->assertSame(4, CompanyEntitlement::query()->effective()->count());
        Notification::assertSentTo($admin, ReconciliationNeedsAttention::class);
    }

    public function test_an_empty_list_or_a_large_loss_stops_until_an_admin_accepts_it(): void
    {
        $admin = $this->platformAdmin();
        $this->marketplace->entitlements = [];

        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Stopped, ['missing order:1']], [$run->status, $this->changes($run)]);
        $this->assertSame(LearningAccess::Allowed, $this->access());
        Notification::assertSentTo($admin, ReconciliationNeedsAttention::class, fn (ReconciliationNeedsAttention $mail): bool => str_contains($mail->toMail($admin)->render()->toHtml(), route('platform.reconciliation')));

        // What was accepted is one practice. By now it would be two.
        $second = $this->order(Company::factory()->create(), 'order:2');
        $this->travel(1)->minutes();
        $this->assertSame(ReconciliationStatus::Stopped, $this->reconcile(by: $admin, approved: $run)->status);
        $this->assertSame(LearningAccess::Allowed, $this->access());

        $this->list($second);
        $this->assertSame(ReconciliationStatus::Completed, $this->reconcile(by: $admin, approved: $run)->status);
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        $this->assertDatabaseHas('audit_logs', ['action' => 'reconciliation.started', 'actor_id' => $admin->id]);
    }

    public function test_two_of_ten_practices_are_too_many(): void
    {
        $orders = collect(range(2, 10))->map(fn (int $number): CompanyEntitlement => $this->order(Company::factory()->create(), "order:{$number}"));
        $orders->each(fn (CompanyEntitlement $order) => $this->list($order, $order->external_entitlement_id === 'order:2' ? ['status' => 'suspended', 'version' => 6] : []));
        $complete = $this->marketplace->entitlements;
        array_shift($this->marketplace->entitlements);

        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Stopped, 10, 2], [$run->status, $run->counts['practices_with_access'], $run->counts['practices_losing_access']]);
        $this->assertSame(10, CompanyEntitlement::query()->effective()->count());

        $this->marketplace->entitlements = $complete;
        $this->assertSame(ReconciliationStatus::Completed, $this->reconcile()->status);
        $this->assertSame(9, CompanyEntitlement::query()->effective()->count());
    }

    public function test_contradictions_are_left_for_a_person(): void
    {
        $admin = $this->platformAdmin();
        $foreign = $this->order(Company::factory()->create(), 'order:2');
        $revoked = $this->order($this->company, 'order:3');
        $revoked->forceFill(['status' => EntitlementStatus::Revoked])->save();
        $this->marketplace->entitlements = [];
        $this->list($this->order, ['status' => 'suspended']);
        $this->list($this->order, ['entitlement_id' => 'order:2']);
        $this->list($revoked, ['status' => 'active', 'version' => 8]);

        $run = $this->reconcile();
        $this->assertSame(ReconciliationStatus::Unresolved, $run->status);
        $this->assertSame(['differs order:1', 'another_company order:2', 'revoked_returned order:3'], $this->changes($run));
        $this->assertSame(3, $run->items()->where('is_unresolved', true)->count());
        $this->assertSame([EntitlementStatus::Active, $foreign->company_id, EntitlementStatus::Revoked], [$this->order->refresh()->status, $foreign->refresh()->company_id, $revoked->refresh()->status]);
        Notification::assertSentTo($admin, ReconciliationNeedsAttention::class);
    }

    public function test_people_get_the_state_of_the_marketplace_and_keep_other_suspensions(): void
    {
        $bob = $this->member($this->company);
        ExternalIdentity::factory()->for($bob->user)->create(['external_user_id' => '54']);
        app(SuspendMembership::class)->handle($bob, SuspensionReason::RemovedByCompany);
        $reasons = $bob->suspensions()->whereNull('ended_at')->pluck('reason');
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->create();
        $this->marketplace->users['53'] = ['status' => 'inactive', 'version' => 4];

        $this->assertSame(['user_changed 53'], $this->changes($this->reconcile()));
        $this->assertFalse($this->ann->fresh()->isActive());
        $this->assertNotNull($enrollment->fresh());
        $this->assertEquals($reasons, $bob->suspensions()->whereNull('ended_at')->pluck('reason'));

        $this->marketplace->users['53'] = ['version' => 5];
        $this->assertSame(['user_changed 53'], $this->changes($this->reconcile()));
        $this->assertTrue($this->ann->fresh()->isActive());
        $this->assertSame([], $this->changes($this->reconcile()));
    }

    public function test_a_person_left_out_of_the_answer_is_not_suspended(): void
    {
        $this->marketplace->users['53'] = null;

        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Aborted, 'incomplete_list users'], [$run->status, str_replace([': ', ' (', ')'], [' ', ' ', ''], $run->problem)]);
        $this->assertTrue($this->ann->fresh()->isActive());
    }

    public function test_many_people_losing_access_at_once_stops_too(): void
    {
        foreach (['54', '55'] as $id) {
            ExternalIdentity::factory()->for($this->member($this->company)->user)->create(['external_user_id' => $id]);
        }

        $this->marketplace->users = ['53' => ['lms_access' => false], '54' => ['status' => 'deleted']];
        $run = $this->reconcile();
        $this->assertSame([ReconciliationStatus::Stopped, 2], [$run->status, $run->counts['people_losing_access']]);
        $this->assertSame(3, CompanyMember::query()->get()->filter->isActive()->count());

        $this->assertSame(ReconciliationStatus::Completed, $this->reconcile(by: $this->platformAdmin(), approved: $run)->status);
        $this->assertFalse($this->ann->fresh()->isActive());
    }

    public function test_a_dry_run_says_what_would_change_and_changes_nothing(): void
    {
        $this->list($this->order(Company::factory()->create(), 'order:2'));
        array_shift($this->marketplace->entitlements);
        $this->marketplace->users['53'] = ['status' => 'inactive'];

        $this->artisan('lms:reconcile-marketplace-access --dry-run')->expectsOutputToContain('nothing was changed')->assertSuccessful();
        $run = ReconciliationRun::query()->sole();
        $this->assertSame(['missing order:1', 'user_changed 53'], $this->changes($run));
        $this->assertSame(LearningAccess::Allowed, $this->access());
        Notification::assertNothingSent();
    }

    public function test_only_one_runs_at_a_time(): void
    {
        $lock = Cache::lock('marketplace-reconciliation', 60);
        $lock->get();
        $this->artisan('lms:reconcile-marketplace-access')->assertFailed();
        $this->assertSame(0, ReconciliationRun::query()->count());
        $lock->release();

        $this->artisan('lms:reconcile-marketplace-access')->assertSuccessful();
    }

    public function test_the_second_run_of_the_night_is_only_for_a_broken_one(): void
    {
        $this->marketplace->apiFailures = ['down', 'down'];
        $this->artisan('lms:reconcile-marketplace-access')->assertFailed();
        $this->artisan('lms:reconcile-marketplace-access --if-broken-off')->assertSuccessful();
        $this->artisan('lms:reconcile-marketplace-access --if-broken-off')->assertSuccessful();
        $this->assertSame([ReconciliationStatus::Aborted, ReconciliationStatus::Completed], ReconciliationRun::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_it_is_planned_at_half_past_three_and_only_with_a_connection(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_ends_with((string) $event->command, 'lms:reconcile-marketplace-access'));
        $this->assertSame(['30 3 * * *', 'America/New_York'], [$event->expression, $event->timezone]);
        $this->assertTrue($event->filtersPass($this->app));

        config(['marketplace.api.url' => null]);
        $this->assertFalse($event->filtersPass($this->app));
        $this->assertSame(ReconciliationStatus::Aborted, $this->reconcile()->status);
        Http::assertNothingSent();
    }

    public function test_platform_admins_see_the_runs_and_can_start_one(): void
    {
        $admin = $this->platformAdmin();
        $this->marketplace->entitlements = [];
        $run = $this->reconcile();
        $this->actingAs($admin)->get(route('platform.reconciliation'))->assertOk()->assertSee('Stopped for safety')->assertSee('Package no longer listed')->assertSee($this->company->name);

        $page = Livewire::test('pages::platform.reconciliation')->call('approve', $run->id)->assertHasNoErrors();
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        $page->call('approve', $run->id)->assertHasErrors('run')->call('start', true)->assertHasNoErrors();
        $this->assertSame([false, false, true], ReconciliationRun::query()->orderBy('id')->pluck('is_dry_run')->all());

        // Rights that ended while the page was open or the job was waiting.
        ExternalIdentity::query()->where('user_id', $admin->id)->update(['is_staff' => false]);
        RunReconciliation::dispatchSync($admin->id, false);
        $this->assertSame(3, ReconciliationRun::query()->count());
        Livewire::test('pages::platform.reconciliation')->assertNotFound();
        $this->assertThrows(fn () => app(StartReconciliation::class)->handle($admin, isDryRun: true), AuthorizationException::class);
        $this->actingAs($this->member($this->company, AccessRole::cases()[0])->user)->get(route('platform.reconciliation'))->assertNotFound();
    }
}
