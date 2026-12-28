<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Jobs\ApplyCompanyRules;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\LearningAccess;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Actions\RetryWebhookEvent;
use App\Modules\Integrations\Marketplace\Enums\WebhookStatus;
use App\Modules\Integrations\Marketplace\Jobs\ProcessWebhookEvent;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Integrations\Marketplace\Notifications\EventNeedsAttention;
use App\Modules\Integrations\Marketplace\Services\WebhookSignature;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Services\PlatformAccess;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const SECRET = 'not-a-real-webhook-secret';

    private Company $company;

    private CompanyEntitlement $order;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['marketplace.webhooks' => ['secret' => self::SECRET, 'previous_secret' => null]]);
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['external_practice_id' => '1011163', 'name' => 'Example Clinic']);
        $this->order = CompanyEntitlement::factory()->for($this->company)->create(['external_entitlement_id' => 'order:8812', 'external_version' => 14]);
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee', 'email' => 'ann.lee@example.com']));
        ExternalIdentity::factory()->for($this->ann->user)->create(['external_user_id' => '53']);
    }

    /**
     * @param  array<string, mixed>  $data  replaces fields of the example's data
     * @param  array<string, mixed>  $event  replaces fields of the example itself
     * @return array<string, mixed>
     */
    private static function example(string $name, array $data = [], array $event = []): array
    {
        $example = json_decode(file_get_contents(__DIR__."/../Fixtures/marketplace/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);

        return array_replace(['data' => array_replace($example['data'], $data)] + $example, $event);
    }

    /** @param  array<string, mixed>|string  $event */
    private function deliver(array|string $event, ?string $secret = null, ?int $time = null, ?string $id = null, ?string $signature = null): TestResponse
    {
        $body = is_string($event) ? $event : json_encode($event);
        $time = (string) ($time ?? now()->getTimestamp());

        return $this->call('POST', '/api/marketplace/webhooks', server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'X-Empower-Event-Id' => $id ?? (is_array($event) ? $event['event_id'] ?? '' : ''),
            'X-Empower-Timestamp' => $time,
            'X-Empower-Signature' => $signature ?? WebhookSignature::sign($time, $body, $secret ?? self::SECRET),
        ]), content: $body);
    }

    private function access(): LearningAccess
    {
        return app(AccessDecision::class)->for($this->ann->user, $this->company);
    }

    public function test_a_cancelled_order_ends_access_and_keeps_every_record(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->create();

        $this->deliver(self::example('entitlement-changed'))->assertStatus(202)->assertExactJson(['status' => 'accepted']);

        $this->assertSame([EntitlementStatus::Suspended, 15], [$this->order->refresh()->status, $this->order->external_version]);
        $this->assertSame(LearningAccess::NoEntitlement, $this->access());
        $this->assertTrue($this->ann->fresh()->isActive());
        $this->assertSame('active', $enrollment->fresh()->status->value);
        $event = WebhookEvent::query()->sole();
        $this->assertSame([WebhookStatus::Processed, 1, 'order_cancelled'], [$event->status, $event->attempts, $event->reason]);
        $this->assertDatabaseHas('integration_logs', ['direction' => 'incoming', 'operation' => 'webhook', 'http_status' => 202]);

        // A second worker with the same job finds it done.
        dispatch_sync(new ProcessWebhookEvent($event->id));
        (new ProcessWebhookEvent($event->id))->failed(null);
        $this->assertSame(WebhookStatus::Processed, $event->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_cancelling_one_of_two_orders_changes_nothing_for_the_people(): void
    {
        CompanyEntitlement::factory()->for($this->company)->create();

        $this->deliver(self::example('entitlement-changed'))->assertStatus(202);
        $this->assertSame(EntitlementStatus::Suspended, $this->order->refresh()->status);
        $this->assertSame(LearningAccess::Allowed, $this->access());
    }

    public function test_a_plan_change_arrives_as_one_step(): void
    {
        $old = self::example('entitlement-changed')['data']['entitlements'][0];
        $new = ['entitlement_id' => 'order:9000', 'order_id' => '9000', 'status' => 'active', 'version' => 1] + $old;

        $this->deliver(self::example('entitlement-changed', ['entitlements' => [$old, $new]]))->assertStatus(202);
        $this->assertSame(LearningAccess::Allowed, $this->access());
        $this->assertDatabaseCount('company_entitlements', 2);

        // One wrong entry stops the whole event: nobody is left between two packages.
        $newer = ['version' => 2, 'status' => 'suspended'] + $new;
        $this->deliver(self::example('entitlement-changed', ['entitlements' => [$newer, ['status' => 'x'] + $old]], ['event_id' => 'evt_2']))->assertStatus(202);
        $this->assertSame(WebhookStatus::Failed, WebhookEvent::query()->latest('id')->first()->status);
        $this->assertSame(LearningAccess::Allowed, $this->access());
    }

    public function test_repeated_and_late_events_change_nothing(): void
    {
        $this->deliver(self::example('entitlement-changed'))->assertStatus(202);
        $this->deliver(self::example('entitlement-changed'))->assertStatus(200)->assertExactJson(['status' => 'already_received']);
        $this->assertDatabaseCount('webhook_events', 1);

        $entitlement = ['status' => 'active', 'version' => 13] + self::example('entitlement-changed')['data']['entitlements'][0];
        $this->deliver(self::example('entitlement-changed', ['entitlements' => [$entitlement]], ['event_id' => 'evt_late']))->assertStatus(202);
        $this->assertSame([EntitlementStatus::Suspended, 15], [$this->order->refresh()->status, $this->order->external_version]);

        $this->deliver(self::example('user-changed'));
        $this->deliver(self::example('user-changed', ['status' => 'active', 'version' => 6], ['event_id' => 'evt_old']));
        $this->assertFalse($this->ann->fresh()->isActive());
    }

    public function test_a_forged_event_is_refused_and_not_kept(): void
    {
        $this->freezeSecond();
        $event = self::example('entitlement-changed');
        $body = json_encode($event);
        $now = now()->getTimestamp();

        $this->deliver($event, secret: 'another-secret')->assertStatus(401);
        $this->deliver($event, signature: '')->assertStatus(401);
        $this->deliver($event, time: $now - 301)->assertStatus(401);
        $this->deliver($event, time: $now + 301)->assertStatus(401);
        // A real signature with another time, or for another content.
        $this->deliver($event, time: $now, signature: WebhookSignature::sign((string) ($now - 400), $body, self::SECRET))->assertStatus(401);
        $this->deliver($body.' ', id: $event['event_id'], signature: WebhookSignature::sign((string) $now, $body, self::SECRET), time: $now)->assertStatus(401);
        $this->post('/api/marketplace/webhooks')->assertStatus(401);

        // A captured event cannot be sent again under a new ID.
        $this->deliver($event, id: 'evt_other')->assertStatus(422);

        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertSame(EntitlementStatus::Active, $this->order->refresh()->status);
        $this->assertSame(7, DB::table('integration_logs')->where('error_code', 'not_authorized')->count());
    }

    public function test_the_secret_can_be_replaced_without_losing_events(): void
    {
        config(['marketplace.webhooks' => ['secret' => 'new-secret', 'previous_secret' => self::SECRET]]);
        $this->deliver(self::example('entitlement-changed'))->assertStatus(202);
        $this->deliver(self::example('user-changed'), secret: 'new-secret')->assertStatus(202);

        config(['marketplace.webhooks' => ['secret' => null, 'previous_secret' => '']]);
        $this->deliver(self::example('user-changed', event: ['event_id' => 'evt_3']), secret: '')->assertStatus(503);
        $this->assertDatabaseCount('webhook_events', 2);
    }

    /** @param  array<string, mixed>|string  $event */
    #[DataProvider('malformed')]
    public function test_a_malformed_event_is_refused(array|string $event, int $status): void
    {
        $this->deliver($event)->assertStatus($status);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    /** @return array<string, array{array<string, mixed>|string, int}> */
    public static function malformed(): array
    {
        return [
            'no JSON' => ['x', 422],
            'no ID' => [self::example('user-changed', event: ['event_id' => null]), 422],
            'long ID' => [self::example('user-changed', event: ['event_id' => str_repeat('a', 101)]), 422],
            'no type' => [self::example('user-changed', event: ['type' => ['x']]), 422],
            'no data' => [self::example('user-changed', event: ['data' => 'x']), 422],
            'too large' => [self::example('user-changed', ['name' => str_repeat('a', 262_144)]), 413],
        ];
    }

    public function test_a_deactivated_person_is_suspended_and_comes_back(): void
    {
        $second = $this->member(Company::factory()->create(), user: $this->ann->user);
        app(SuspendMembership::class)->handle($second, SuspensionReason::RemovedByCompany);
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->create();

        $this->deliver(self::example('user-changed'))->assertStatus(202);
        $this->assertSame([false, false], [$this->ann->fresh()->isActive(), $second->fresh()->isActive()]);
        $this->assertSame(LearningAccess::MembershipSuspended, $this->access());
        $this->assertModelExists($enrollment);

        $this->deliver(self::example('user-changed', ['status' => 'active', 'version' => 8], ['event_id' => 'evt_back']))->assertStatus(202);
        $this->assertTrue($this->ann->fresh()->isActive());
        // The practice's own decision stays.
        $this->assertFalse($second->fresh()->isActive());
    }

    public function test_blocked_lms_access_is_a_reason_of_its_own(): void
    {
        $send = fn (int $version, string $status, bool $access) => $this->deliver(self::example('user-changed', ['status' => $status, 'lms_access' => $access, 'version' => $version], ['event_id' => "evt_{$version}"]))->assertStatus(202);
        $reasons = fn (): array => $this->ann->suspensions()->whereNull('ended_at')->orderBy('reason')->pluck('reason')->map->value->all();

        $send(1, 'active', false);
        $this->assertSame(['marketplace_lms_blocked'], $reasons());
        $this->assertFalse(ExternalIdentity::query()->sole()->lms_access);
        $send(2, 'inactive', true);
        $this->assertSame(['marketplace_inactive', 'marketplace_lms_blocked'], $reasons());
        $send(3, 'active', false);
        $this->assertSame(['marketplace_lms_blocked'], $reasons());
        $send(4, 'active', true);
        $this->assertTrue($this->ann->fresh()->isActive());
    }

    public function test_a_deleted_user_keeps_the_record_and_loses_staff_rights(): void
    {
        $admin = $this->platformAdmin();
        $id = $admin->externalIdentities()->sole()->external_user_id;

        $this->deliver(['event_id' => 'evt_del', 'type' => 'user.deleted', 'data' => ['user_id' => $id, 'version' => 2]])->assertStatus(202);
        $this->assertFalse(app(PlatformAccess::class)->isAdmin($admin));

        $this->deliver(['event_id' => 'evt_del2', 'type' => 'user.deleted', 'data' => ['user_id' => '53', 'version' => 2]])->assertStatus(202);
        $this->assertFalse($this->ann->fresh()->isActive());
        $this->assertDatabaseHas('users', ['id' => $this->ann->user_id, 'email' => 'ann.lee@example.com']);
    }

    public function test_a_new_name_and_state_are_taken_over(): void
    {
        Queue::fake([ApplyCompanyRules::class]);
        $practice = ['partner' => 'talkehr', 'id' => '1011163', 'name' => 'New Name', 'state' => 'NY', 'version' => 3];
        $send = fn (array $change, string $id) => $this->deliver(['event_id' => $id, 'type' => 'practice.changed', 'data' => ['practice' => $change + $practice]])->assertStatus(202);

        $send([], 'evt_a');
        $this->assertSame(['New Name', 'NY'], [$this->company->refresh()->name, $this->company->state_code]);
        Queue::assertPushed(ApplyCompanyRules::class, 1);
        $send(['name' => 'Older', 'version' => 2], 'evt_b');
        $this->assertSame('New Name', $this->company->refresh()->name);
        $send(['name' => 'Newest', 'version' => 4], 'evt_c');
        Queue::assertPushed(ApplyCompanyRules::class, 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company.changed', 'company_id' => $this->company->id]);

        $send(['version' => null], 'evt_d');
        $this->assertSame([WebhookStatus::Failed, 'invalid_response (version)'], [WebhookEvent::query()->latest('id')->first()->status, WebhookEvent::query()->latest('id')->first()->last_error]);

        $this->deliver(self::example('user-changed', ['status' => 'active', 'name' => 'Ann Ray', 'email' => 'ray@example.com']));
        $this->assertSame(['Ann Ray', 'ray@example.com'], [$this->ann->user->fresh()->name, $this->ann->user->fresh()->email]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.profile_changed', 'actor_id' => null]);
    }

    public function test_a_new_package_brings_its_courses(): void
    {
        Queue::fake([ApplyCompanyRules::class]);
        $entitlement = ['status' => 'active', 'version' => 15] + self::example('entitlement-changed')['data']['entitlements'][0];

        $this->deliver(self::example('entitlement-changed', ['entitlements' => [$entitlement]]));
        Queue::assertPushed(ApplyCompanyRules::class, fn (ApplyCompanyRules $job): bool => $job->companyId === $this->company->id);
    }

    public function test_events_about_strangers_are_put_aside(): void
    {
        $practice = ['id' => '999'] + self::example('entitlement-changed')['data']['practice'];
        $this->deliver(self::example('entitlement-changed', ['practice' => $practice]));
        $this->deliver(self::example('user-changed', ['user_id' => '99999']));
        $this->deliver(self::example('user-changed', event: ['event_id' => 'evt_new', 'type' => 'invoice.paid']));

        $this->assertSame(3, WebhookEvent::query()->where('status', WebhookStatus::Ignored)->count());
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_order_of_another_practice_is_never_moved(): void
    {
        $other = Company::factory()->create();
        $foreign = CompanyEntitlement::factory()->for($other)->create(['external_entitlement_id' => 'order:77']);
        $entitlement = ['entitlement_id' => 'order:77', 'version' => 99] + self::example('entitlement-changed')['data']['entitlements'][0];

        $this->deliver(self::example('entitlement-changed', ['entitlements' => [$entitlement]]));
        $this->assertSame(WebhookStatus::Failed, WebhookEvent::query()->sole()->status);
        $this->assertSame([$other->id, 1], [$foreign->refresh()->company_id, $foreign->external_version]);
    }

    public function test_a_failure_is_shown_to_the_platform_admin_who_can_try_again(): void
    {
        $admin = $this->platformAdmin();
        Queue::fake();
        $this->deliver(self::example('user-changed'))->assertStatus(202);
        Queue::assertPushedOn('integration', ProcessWebhookEvent::class);
        $event = WebhookEvent::query()->sole();
        $this->assertStringNotContainsString('ann.lee', DB::table('webhook_events')->value('payload'));

        $job = new ProcessWebhookEvent($event->id);
        $this->assertSame([5, [60, 300, 900, 1800]], [$job->tries, $job->backoff]);
        $job->failed(new RuntimeException('SQLSTATE secret ann.lee@example.com'));
        $this->assertSame([WebhookStatus::Failed, 'RuntimeException'], [$event->refresh()->status, $event->last_error]);
        Notification::assertSentTo($admin, EventNeedsAttention::class, fn (EventNeedsAttention $mail): bool => str_contains($mail->toMail($admin)->render()->toHtml(), route('platform.events')));

        $this->actingAs($admin)->get(route('platform.events'))->assertOk()->assertSee('user.changed')->assertSee('RuntimeException')->assertDontSee('ann.lee');
        Livewire::test('pages::platform.events')->set('status', 'processed')->assertSee('No events')->set('status', 'failed')->call('retry', $event->id)->assertHasNoErrors();
        $this->assertSame(WebhookStatus::Received, $event->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'webhook_event.retried', 'actor_id' => $admin->id]);

        Livewire::test('pages::platform.events')->call('retry', $event->id);
        Queue::assertPushed(ProcessWebhookEvent::class, 2);
        app()->call([$job, 'handle']);
        $this->assertSame(WebhookStatus::Processed, $event->refresh()->status);
        $this->assertFalse($this->ann->fresh()->isActive());
    }

    public function test_only_platform_admins_see_and_retry_events(): void
    {
        $this->deliver(self::example('user-changed', ['status' => 'x']));
        $event = WebhookEvent::query()->sole();
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;

        $this->actingAs($admin)->get(route('platform.events'))->assertNotFound();
        $this->expectException(AuthorizationException::class);
        app(RetryWebhookEvent::class)->handle($event, $admin);
    }

    public function test_finished_events_are_deleted_after_90_days_and_failed_ones_kept(): void
    {
        foreach (WebhookStatus::cases() as $status) {
            (new WebhookEvent)->forceFill(['external_event_id' => $status->value, 'type' => 'x', 'payload' => [], 'status' => $status, 'received_at' => now()->subDays(91)])->save();
        }

        $this->artisan('model:prune', ['--model' => [WebhookEvent::class]]);
        $this->assertSame(['failed', 'received'], WebhookEvent::query()->orderBy('external_event_id')->pluck('external_event_id')->all());
    }

    public function test_staff_without_lms_access_are_no_platform_admins(): void
    {
        $admin = $this->platformAdmin();
        $id = $admin->externalIdentities()->sole()->external_user_id;
        $send = fn (int $version, bool $access) => $this->deliver(self::example('user-changed', ['user_id' => $id, 'status' => 'active', 'lms_access' => $access, 'version' => $version], ['event_id' => "evt_{$version}"]))->assertStatus(202);

        $send(1, false);
        $this->assertFalse(app(PlatformAccess::class)->isAdmin($admin));
        $send(2, true);
        $this->assertTrue(app(PlatformAccess::class)->isAdmin($admin));
    }

    public function test_a_flood_of_forged_events_does_not_fill_the_log(): void
    {
        foreach (range(1, 15) as $ignored) {
            $this->deliver(self::example('entitlement-changed'), signature: 'wrong')->assertStatus(401);
        }

        $this->assertDatabaseCount('integration_logs', 10);
        $this->deliver(self::example('entitlement-changed'))->assertStatus(202);
        $this->assertDatabaseHas('integration_logs', ['operation' => 'webhook', 'http_status' => 202]);
    }
}
