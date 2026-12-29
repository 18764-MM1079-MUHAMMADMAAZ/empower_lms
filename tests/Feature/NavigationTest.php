<?php

namespace Tests\Feature;

use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_the_menu_has_only_the_parts_someone_can_use(): void
    {
        $company = Company::factory()->create();
        [$learner, $platform] = [['menu-my-learning'], ['menu-platform', 'menu-global-training', 'menu-requests', 'menu-marketplace', 'menu-system']];

        $this->actingAs($this->member($company)->user);
        $this->assertSame($learner, $this->parts('dashboard'));

        $this->actingAs($this->member($company, AccessRole::OfficeManager)->user);
        $this->assertSame([...$learner, 'menu-practice'], $this->parts('dashboard'));

        $this->actingAs($this->member($company, AccessRole::CompanyAdmin)->user);
        $this->assertSame([...$learner, 'menu-practice', 'menu-staff', 'menu-practice-training'], $this->parts('dashboard'));

        // Their own work comes first.
        $this->actingAs($this->platformAdmin());
        $this->assertSame([...$platform, ...$learner], $this->parts('platform.overview'));
    }

    public function test_a_page_without_a_link_marks_the_link_it_belongs_to(): void
    {
        $admin = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        foreach ([route('company.person', $admin) => 'company.people', route('company.bulk-upload') => 'company.enrollments', route('company.groups') => 'company.groups'] as $page => $link) {
            $html = $this->actingAs($admin->user)->get($page)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<a href="([^"]+)"[^>]*aria-current="page"/', $html, $found));
            $this->assertSame([route($link)], $found[1]);
        }
    }

    /** @return list<string> */
    private function parts(string $route): array
    {
        preg_match_all('/<div id="(menu-[a-z-]+)"/', $this->get(route($route))->assertOk()->getContent(), $found);

        return $found[1];
    }
}
