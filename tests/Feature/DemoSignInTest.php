<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Services\PlatformAccess;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DemoSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, DemoSeeder::class]);
    }

    /** Loads the real routes file again, the way the application would in this environment. */
    private function startIn(string $environment): void
    {
        $this->app['env'] = $environment;
        Route::middleware('web')->group(base_path('routes/web.php'));
        Route::getRoutes()->refreshNameLookups();
    }

    private function demo(string $name): User
    {
        return User::query()->where('name', $name)->sole();
    }

    private function signInAs(User $user, string $ip = '127.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withSession(['_token' => 'token'])
            ->post('/dev/sign-in', ['_token' => 'token', 'user' => $user->id]);
    }

    /** @return array<string, array{string}> */
    public static function otherEnvironments(): array
    {
        return ['testing' => ['testing'], 'staging' => ['staging'], 'production' => ['production']];
    }

    #[DataProvider('otherEnvironments')]
    public function test_it_does_not_exist_outside_the_local_environment(string $environment): void
    {
        $this->startIn($environment);

        $this->assertFalse(Route::has('dev.sign-in'));
        $this->get('/dev/sign-in')->assertNotFound();
        $this->signInAs($this->demo('Sam Super Admin'))->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Demo sign-in');
        $this->assertGuest();
    }

    public function test_routes_cached_on_a_developers_machine_do_not_work_in_production(): void
    {
        $this->startIn('local');
        $this->app['env'] = 'production';

        $this->get('/dev/sign-in')->assertNotFound();
        $this->signInAs($this->demo('Sam Super Admin'))->assertNotFound();
        $this->assertGuest();
    }

    public function test_another_computer_cannot_use_it(): void
    {
        $this->startIn('local');

        $this->signInAs($this->demo('Sam Super Admin'), '192.168.1.20')->assertNotFound();
        $this->get('/dev/sign-in')->assertNotFound();
        $this->assertGuest();
    }

    public function test_the_page_lists_active_demo_people_only(): void
    {
        $this->startIn('local');
        User::factory()->create(['name' => 'Real Person', 'email' => 'real@example.com']);
        $this->demo('Nora Nurse')->forceFill(['status' => UserStatus::Blocked])->save();

        $this->get('/')->assertSee('Demo sign-in');
        $this->get('/dev/sign-in')->assertOk()
            ->assertSeeInOrder(['Sam Super Admin', 'Manages the whole LMS', 'Sub-admins', 'Tina Training', 'May open: All reports, Global courses', 'Practice Admins', 'Alice Admin', 'Practice Admin at Demo Riverside Clinic, talkEHR', 'Learner (Provider) at Demo Lakeside Pediatrics, CareCloud', 'Carla Manager', 'Learners', 'Peter Provider'])
            ->assertDontSee('Real Person')
            ->assertDontSee('Nora Nurse');
    }

    public function test_the_sub_admin_opens_only_the_chosen_pages(): void
    {
        $this->startIn('local');

        $this->signInAs($this->demo('Tina Training'))->assertRedirect(route('platform.reports'));
        $this->get(route('platform.courses'))->assertOk();
        $this->get(route('platform.companies'))->assertNotFound();
    }

    public function test_the_super_admin_opens_the_platform_pages(): void
    {
        $this->startIn('local');
        $admin = $this->demo('Sam Super Admin');

        $this->signInAs($admin)->assertRedirect(route('platform.overview'));

        $this->assertAuthenticatedAs($admin);
        $this->get(route('platform.companies'))->assertOk()->assertSee('Demo Riverside Clinic');
    }

    public function test_other_demo_people_start_in_their_own_practice_in_a_new_session(): void
    {
        $this->startIn('local');
        $this->actingAs($this->demo('Sam Super Admin'))->withSession(['company_id' => 999]);
        $provider = $this->demo('Peter Provider');

        $this->signInAs($provider)->assertRedirect(route('dashboard'))->assertSessionMissing('company_id');

        $this->assertAuthenticatedAs($provider);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('platform.companies'))->assertNotFound();
    }

    public function test_real_and_blocked_accounts_cannot_be_opened(): void
    {
        $this->startIn('local');
        $blocked = $this->demo('Nora Nurse');
        $blocked->forceFill(['status' => UserStatus::Blocked])->save();

        $this->signInAs(User::factory()->create(['email' => 'real@example.com']))->assertNotFound();
        $this->signInAs($blocked)->assertNotFound();
        $this->assertGuest();
    }

    public function test_demo_data_has_one_super_admin_and_is_refused_in_production(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('platform_admins', 1);
        $this->assertTrue(app(PlatformAccess::class)->isAdmin($this->demo('Sam Super Admin')));
        $this->assertSame(['Sam Super Admin', 'Tina Training'], ExternalIdentity::query()->with('user')->where('is_staff', true)->orderBy('id')->get()->pluck('user.name')->all());
        $this->assertFalse(app(PlatformAccess::class)->isAdmin($this->demo('Tina Training')));

        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        app(DemoSeeder::class)->run();
    }
}
