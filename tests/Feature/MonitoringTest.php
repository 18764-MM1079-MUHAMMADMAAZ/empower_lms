<?php

namespace Tests\Feature;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    private function log(string $direction, ?int $status, ?string $error = null): void
    {
        IntegrationLog::query()->create(['correlation_id' => (string) Str::uuid(), 'direction' => $direction, 'operation' => 'practice.show', 'attempt' => 1, 'http_status' => $status, 'duration_ms' => 100, 'error_code' => $error]);
    }

    public function test_the_status_names_what_is_missing_and_never_a_secret(): void
    {
        new FakeMarketplace;
        config(['marketplace.webhooks.secret' => null]);

        $this->actingAs($this->platformAdmin())->get(route('platform.system'))->assertOk()
            ->assertSee('Missing: marketplace.webhooks.secret')->assertDontSee('marketplace.api.client_secret')
            ->assertDontSee(FakeMarketplace::CLIENT_SECRET)->assertDontSee(FakeMarketplace::API_CLIENT_SECRET);
    }

    public function test_the_calls_are_counted(): void
    {
        $this->log('outgoing', 200);
        $this->log('outgoing', null, 'no_connection');
        $this->log('incoming', 202);
        $this->log('incoming', 401);
        $this->travel(3)->days();
        $this->log('outgoing', 500, 'server_error');

        $status = app(SystemStatus::class);
        $this->assertSame(['calls' => 1, 'failed' => 1, 'refused' => 0, 'average_ms' => 100], $status->calls(now()->subDay()->toImmutable()));
        $this->assertSame(['calls' => 3, 'failed' => 2, 'refused' => 1, 'average_ms' => 100], $status->calls(now()->subWeek()->toImmutable()));
        $this->actingAs($this->platformAdmin())->get(route('platform.system'))->assertSee('no connection')->assertSee('server error')->assertSee('refused');
    }

    public function test_the_scheduler_is_seen_when_it_runs(): void
    {
        $this->actingAs($this->platformAdmin())->get(route('platform.system'))->assertSee('Never seen')->assertSee('Not running');

        collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'scheduler-seen')->run($this->app);
        $this->get(route('platform.system'))->assertDontSee('Not running');

        $this->travel(11)->minutes();
        $this->get(route('platform.system'))->assertSee('Not running');
    }

    public function test_the_audit_log_can_be_searched(): void
    {
        $admin = $this->platformAdmin();
        [$riverside, $lakeside] = [Company::factory()->create(['name' => 'Riverside']), Company::factory()->create(['name' => 'Lakeside'])];
        app(AuditLogger::class)->record(AuditAction::CompanyChanged, $riverside, $riverside->id, $admin, ['name' => 'Old <b>name</b>'], ['name' => 'Riverside', 'tags' => ['a/b']]);
        $this->travel(2)->days();
        app(AuditLogger::class)->record(AuditAction::CompanyCreated, $lakeside, $lakeside->id);

        $page = Livewire::actingAs($admin)->test('pages::platform.audit')->assertSee('Company: changed')->assertSee('Old <b>name</b>')->assertSee('["a/b"]')->assertSee('System');
        $rows = fn (): array => $page->viewData('entries')->map(fn ($entry): string => $entry->action->value.' '.$entry->company?->name)->all();

        $page->set('practice', 'river');
        $this->assertSame(['company.changed Riverside'], $rows());
        $page->set('practice', '')->set('kind', 'company.created');
        $this->assertSame(['company.created Lakeside'], $rows());
        $page->set('kind', '')->set('person', $admin->email);
        $this->assertSame(['company.changed Riverside'], $rows());
        $page->set('person', '')->set('from', now()->toDateString());
        $this->assertSame(['company.created Lakeside'], $rows());
        $page->set('from', '')->set('until', now()->subDay()->toDateString())->set('practice', 'lake');
        $this->assertSame([], $rows());
        $page->set('from', "x' or 1")->assertHasErrors('from');
    }

    public function test_only_platform_admins_see_these_pages(): void
    {
        $companyAdmin = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;

        foreach (['system', 'audit'] as $page) {
            $this->actingAs($companyAdmin)->get(route('platform.'.$page))->assertNotFound();
            Livewire::actingAs($companyAdmin)->test('pages::platform.'.$page)->assertNotFound();
        }
    }
}
