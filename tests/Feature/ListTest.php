<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

/** What all lists share: sorting by a heading, filters and what people see when a page cannot be shown. */
class ListTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_a_list_is_sorted_by_its_headings_and_by_nothing_else(): void
    {
        foreach (['Bay Clinic' => 'TX', 'Ash Clinic' => 'NJ', 'Cove Clinic' => 'AZ'] as $name => $state) {
            Company::factory()->create(['name' => $name, 'state_code' => $state]);
        }

        $page = Livewire::actingAs($this->platformAdmin())->test('pages::platform.companies')->assertSeeInOrder(['Ash Clinic', 'Bay Clinic', 'Cove Clinic'])->assertSeeHtml('aria-sort="ascending"');
        $page->call('sortBy', 'name')->assertSeeInOrder(['Cove Clinic', 'Bay Clinic', 'Ash Clinic'])->assertSeeHtml('aria-sort="descending"');
        $page->call('sortBy', 'state')->assertSeeInOrder(['Cove Clinic', 'Ash Clinic', 'Bay Clinic']);

        // From the address or a changed request.
        $page->set('sort', '-id; drop table companies')->assertOk()->assertSeeInOrder(['Ash Clinic', 'Bay Clinic', 'Cove Clinic']);
        $page->call('sortBy', 'partner')->assertOk()->assertSeeInOrder(['Ash Clinic', 'Bay Clinic', 'Cove Clinic']);
    }

    public function test_companies_can_be_narrowed_down(): void
    {
        Company::factory()->create(['name' => 'From Moodle Clinic', 'external_practice_id' => null]);
        Company::factory()->create(['name' => 'Closed Clinic', 'status' => CompanyStatus::Suspended]);
        $paying = Company::factory()->create(['name' => 'Paying Clinic']);
        $paying->entitlements()->save(CompanyEntitlement::factory()->make());

        $page = Livewire::actingAs($this->platformAdmin())->test('pages::platform.companies');

        foreach (['not-linked' => 'From Moodle Clinic', 'suspended' => 'Closed Clinic', 'package' => 'Paying Clinic'] as $only => $name) {
            $page->set('only', $only)->assertViewHas('companies', fn ($companies): bool => $companies->pluck('name')->all() === [$name]);
        }

        $page->set('only', 'no-package')->assertDontSee('Paying Clinic')->set('only', 'anything')->assertSee('Paying Clinic');
        Livewire::test('pages::platform.overview')->assertSee('Practices not linked to the Marketplace');
    }

    public function test_people_enrollments_and_reports_are_sorted(): void
    {
        $company = Company::factory()->create();
        $admin = $this->member($company, AccessRole::CompanyAdmin, User::factory()->create(['name' => 'Mia Admin']))->user;

        foreach (['Zed Young' => ['Alpha', 3], 'Abe Old' => ['Beta', 1]] as $name => [$title, $days]) {
            $member = $this->member($company, user: User::factory()->create(['name' => $name]));
            Enrollment::factory()->for($member, 'member')->for(Course::factory()->create(['title' => $title]))->create(['company_id' => $company->id, 'enrolled_at' => now()->subDays($days)]);
        }

        $this->actingAs($admin)->withSession(['company_id' => $company->id]);
        $names = fn (string $key, string $path): \Closure => fn (array $expected): \Closure => fn ($rows): bool => $rows->pluck($path)->all() === $expected;

        $people = $names('members', 'user.name');
        Livewire::test('pages::company.people')->assertViewHas('members', $people(['Abe Old', 'Mia Admin', 'Zed Young']))
            ->call('sortBy', 'name')->assertViewHas('members', $people(['Zed Young', 'Mia Admin', 'Abe Old']));

        $enrollments = $names('enrollments', 'member.user.name');
        Livewire::test('pages::company.enrollments')->assertViewHas('enrollments', $enrollments(['Abe Old', 'Zed Young']))
            ->call('sortBy', 'course')->assertViewHas('enrollments', $enrollments(['Zed Young', 'Abe Old']))
            ->call('sortBy', 'enrolled')->assertViewHas('enrollments', $enrollments(['Zed Young', 'Abe Old']));

        $rows = $names('rows', 'person');
        Livewire::test('reports', ['companyId' => $company->id])->set('report', 'enrollments')->assertViewHas('rows', $rows(['Abe Old', 'Zed Young']))
            ->call('sortBy', 'course')->assertViewHas('rows', $rows(['Zed Young', 'Abe Old']))
            ->call('sortBy', 'course')->assertViewHas('rows', $rows(['Abe Old', 'Zed Young']))
            ->call('sortBy', 'password')->assertOk()
            ->set('report', 'people')->assertSet('sort', '');
    }

    /** @return array<string, array{int, string}> */
    public static function problems(): array
    {
        return ['forbidden' => [403, 'You do not have access'], 'missing' => [404, 'does not exist'], 'out of date' => [419, 'out of date'], 'too many' => [429, 'Too many attempts'], 'broken' => [500, 'Something went wrong on our side'], 'maintenance' => [503, 'being updated']];
    }

    #[DataProvider('problems')]
    public function test_a_page_that_cannot_be_shown_says_what_to_do(int $status, string $text): void
    {
        config(['app.debug' => false]);
        Route::get('/problem', fn () => abort($status, 'internal detail'));

        $this->get('/problem')->assertStatus($status)->assertSee($text)->assertDontSee('internal detail');
    }
}
