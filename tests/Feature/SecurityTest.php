<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Roles\Enums\AccessRole;
use App\Providers\AppServiceProvider;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** Walks over all pages, so that a new one cannot be forgotten. */
class SecurityTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const OPEN = ['home', 'login', 'auth.marketplace.callback', 'signed-out', 'invitation', 'certificate.verify', 'onboarding'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    /** @return list<RouteDefinition> our own pages, without the packages' */
    private function pages(): array
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn (RouteDefinition $route): bool => in_array('GET', $route->methods(), true)
            && $route->getName() !== null && in_array('web', $route->gatherMiddleware(), true) && ! str_contains($route->uri(), 'livewire'))->values()->all();
    }

    /** @return list<string> the pages without parameters that this person can open */
    private function opensFor(User $user): array
    {
        return collect($this->pages())->reject(fn (RouteDefinition $route): bool => str_contains($route->uri(), '{') || in_array($route->getName(), self::OPEN, true))
            ->filter(fn (RouteDefinition $route): bool => $this->actingAs($user)->get('/'.$route->uri())->isOk())
            ->map(fn (RouteDefinition $route): string => $route->getName())->sort()->values()->all();
    }

    public function test_every_page_needs_a_sign_in_unless_it_is_meant_to_be_open(): void
    {
        foreach ($this->pages() as $route) {
            if (! in_array($route->getName(), self::OPEN, true)) {
                $this->get('/'.preg_replace('/\{\w+\??\}/', '1', $route->uri()))->assertRedirect(route('login'));
            }
        }
    }

    public function test_each_role_opens_only_its_own_pages(): void
    {
        $company = Company::factory()->create();
        $learner = ['access', 'certificates', 'companies.choose', 'dashboard', 'history', 'profile'];
        $manager = [...$learner, 'company.bulk-upload', 'company.enrollments', 'company.groups', 'company.invitations', 'company.overview', 'company.people', 'company.reports'];
        $expected = [
            AccessRole::Learner->value => $learner,
            AccessRole::Instructor->value => $learner,
            AccessRole::OfficeManager->value => [...$learner, 'company.overview', 'company.reports'],
            AccessRole::CompanyManager->value => $manager,
            AccessRole::CompanyAdmin->value => [...$manager, 'company.approvals', 'company.courses', 'company.rules'],
        ];

        foreach ($expected as $role => $pages) {
            sort($pages);
            $this->assertSame($pages, $this->opensFor($this->member($company, AccessRole::from($role))->user), $role);
        }
    }

    public function test_a_blocked_account_opens_nothing(): void
    {
        $user = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;
        $user->forceFill(['status' => UserStatus::Blocked])->save();

        $this->assertSame([], $this->opensFor($user));
    }

    public function test_pages_limit_what_the_browser_may_do(): void
    {
        $this->get(route('home'))->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy')->assertHeaderMissing('Strict-Transport-Security');
        $this->get(route('invitation', 'abc'))->assertHeader('Referrer-Policy', 'no-referrer');

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_only_a_known_load_balancer_can_say_where_a_request_comes_from(): void
    {
        Route::get('/who', fn () => [request()->ip(), request()->isSecure()]);
        $ask = fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('/who', ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https']);

        $ask()->assertExactJson(['10.0.0.5', false]);
        config(['app.trusted_proxies' => ['10.0.0.5']]);
        (new AppServiceProvider($this->app))->boot();
        $ask()->assertExactJson(['203.0.113.9', true]);
    }

    public function test_each_open_page_has_its_own_limit_by_address(): void
    {
        foreach (range(1, 60) as $ignored) {
            $this->get(route('certificate.verify'))->assertOk();
        }

        $this->get(route('certificate.verify'))->assertTooManyRequests();
        $this->assertNotSame(429, $this->get(route('invitation', 'abc'))->status());
        $this->assertNotSame(429, $this->get(route('login'))->status());
    }

    public function test_uploads_are_limited_by_person(): void
    {
        $limits = RateLimiter::limiter('uploads')(request()->setUserResolver(fn (): User => User::factory()->make(['id' => 7])));

        $this->assertSame([30, 300], array_column($limits, 'maxAttempts'));
        $this->assertContains('throttle:uploads', config('livewire.temporary_file_upload.middleware'));
    }
}
