<?php

namespace Tests\Feature;

use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Tours\Services\TourGuide;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class TourTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    public function test_every_page_of_the_portals_has_a_tour_and_every_step_an_element(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        [$guide, $user] = [app(TourGuide::class), $this->platformAdmin()];
        $pages = collect(Route::getRoutes()->getRoutes())->filter(fn (RouteDefinition $route): bool => in_array('GET', $route->methods(), true) && in_array('auth', $route->gatherMiddleware(), true) && isset($route->action['livewire_component']) && $route->getName() !== null);
        $this->assertGreaterThan(30, $pages->count());
        $views = collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n");
        // This name is put together while the page is made.
        $views = str_replace("'group-'.\$kind", '" data-tour="group-department" data-tour="group-cohort"', $views);

        foreach ($pages as $page) {
            $this->assertTrue($guide->has($page->getName()), $page->getName());

            foreach ($guide->steps($user, $page->getName()) as $step) {
                $this->assertTrue($step['target'] === null || preg_match("/data-tour(=\"|' => '){$step['target']}[\"']/", $views) === 1, "{$page->getName()}: {$step['target']}");
            }
        }
    }

    public function test_each_portal_opens_its_tour_once_for_each_person(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $company = Company::factory()->create();
        [$admin, $other, $empower] = [$this->member($company, AccessRole::CompanyAdmin)->user, $this->member($company, AccessRole::CompanyAdmin)->user, $this->platformAdmin()];

        $this->actingAs($admin)->get(route('dashboard'))->assertSee('data-tour-auto', false)->assertSee('Welcome to your training');
        $this->get(route('company.people'))->assertDontSee('data-tour-auto', false)->assertSee('data-tour-steps', false);

        Livewire::test('portal-tour', ['route' => 'dashboard'])->call('finish')->assertDontSee('data-tour-auto', false);
        $this->get(route('dashboard'))->assertDontSee('data-tour-auto', false)->assertSee('Take a tour');
        $this->get(route('company.overview'))->assertSee('data-tour-auto', false)->assertSee('Welcome to your practice');
        $this->assertSame(['learner'], $admin->refresh()->tours_seen);

        $this->actingAs($other)->get(route('dashboard'))->assertSee('data-tour-auto', false);
        $this->actingAs($empower)->get(route('platform.overview'))->assertSee('data-tour-auto', false)->assertSee('Welcome to the platform');
    }

    public function test_the_page_of_a_tour_cannot_be_changed_in_the_browser(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs($this->member(Company::factory()->create())->user);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test('portal-tour', ['route' => 'dashboard'])->set('route', 'platform.overview');
    }
}
