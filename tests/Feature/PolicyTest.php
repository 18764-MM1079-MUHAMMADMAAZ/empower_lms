<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Enums\PracticeTask;
use App\Modules\Enrollments\Jobs\RunPracticeTask;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Policies\Actions\ManagePolicy;
use App\Modules\Policies\Models\Policy;
use App\Modules\Policies\Models\PolicyAcceptance;
use App\Modules\Policies\Models\PolicyVersion;
use App\Modules\Policies\Notifications\PolicyToRead;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake(Policy::DISK);
        $this->travelTo('2026-06-10 12:00:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
    }

    private function publish(string $title = 'Phone policy', string $body = 'No phones.', ?Company $company = null, bool $isGlobal = false): Policy
    {
        [$manage, $by] = [app(ManagePolicy::class), $isGlobal ? $this->platformAdmin() : $this->admin];
        $policy = $manage->create($isGlobal ? null : ($company ?? $this->company)->id, $title, $by);
        $manage->save($policy, $title, $body, null, $by);
        $manage->publish($policy, true, $by);

        return $policy->refresh();
    }

    private function pdf(string $name = 'policy.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    private function confirm(Policy $policy): void
    {
        Livewire::actingAs($this->ann->user)->test('pages::policy', ['policy' => $policy])->set('isRead', true)->call('acknowledge')->assertHasNoErrors()->assertSee('You confirmed this policy on June');
    }

    public function test_an_admin_publishes_a_policy_and_people_confirm_it(): void
    {
        $this->actingAs($this->admin);
        Livewire::test('policy-list', ['companyId' => $this->company->id])->set('title', 'Phone policy')->call('create')->assertRedirect();
        $policy = Policy::query()->sole();
        $this->actingAs($this->ann->user)->get(route('policy', $policy))->assertNotFound();

        Livewire::actingAs($this->admin)->test('policy-editor', ['companyId' => $this->company->id, 'policyId' => $policy->id])->call('publish')->assertHasErrors('status')
            ->set('body', '<p>No phones.</p><script>alert(1)</script>')->call('publish')->assertHasNoErrors()
            ->call('publish')->assertHasErrors('status');
        Notification::assertSentToTimes($this->ann->user, PolicyToRead::class, 1);

        $this->actingAs($this->ann->user)->get(route('dashboard'))->assertSee('Please read a policy');
        $this->get(route('policies'))->assertSee(['To read', 'Phone policy']);
        $this->get(route('policy', $policy))->assertSee('<p>No phones.</p>', false)->assertDontSee('alert(1)');
        Livewire::test('pages::policy', ['policy' => $policy])->call('acknowledge')->assertHasErrors('isRead');
        $this->assertDatabaseCount('policy_acceptances', 0);
        $this->confirm($policy);
        $this->confirm($policy);

        $this->assertDatabaseCount('policy_acceptances', 1);
        $this->assertDatabaseHas('policy_acceptances', ['company_member_id' => $this->ann->id, 'person_name' => 'Ann Lee', 'accepted_at' => '2026-06-10 12:00:00']);
        $this->get(route('dashboard'))->assertDontSee('Please read a policy');
        $this->actingAs($this->admin)->get(route('company.policy', $policy))->assertSee('1 of 2 have confirmed it');
        Livewire::test('pages::company.policy', ['policy' => $policy])->set('show', 'confirmed')->assertSee('Ann Lee')->set('show', 'waiting')->assertDontSee('Ann Lee');
    }

    public function test_a_new_version_can_ask_everyone_again(): void
    {
        $policy = $this->publish();
        $this->confirm($policy);
        $editor = Livewire::actingAs($this->admin)->test('policy-editor', ['companyId' => $this->company->id, 'policyId' => $policy->id]);

        // A draft changes nothing for people.
        $editor->set('body', '<p>No phones please.</p>')->call('save')->assertHasNoErrors()->assertSee('people do not see that yet');
        $this->actingAs($this->ann->user)->get(route('policy', $policy))->assertSee('No phones.')->assertDontSee('No phones please.');

        $this->actingAs($this->admin);
        $editor->set('asksAgain', false)->call('publish')->assertHasNoErrors();
        $this->actingAs($this->ann->user)->get(route('policy', $policy))->assertSee('No phones please.')->assertSee('You confirmed this policy');
        Notification::assertSentToTimes($this->ann->user, PolicyToRead::class, 1);

        $open = Livewire::test('pages::policy', ['policy' => $policy]);
        $this->actingAs($this->admin);
        $editor->set('body', '<p>Phones allowed.</p>')->call('publish')->assertHasNoErrors();
        Notification::assertSentToTimes($this->ann->user, PolicyToRead::class, 2);

        // Whoever still has the old text on the screen reads the new one first.
        $this->actingAs($this->ann->user);
        $open->set('isRead', true)->call('acknowledge')->assertHasErrors('isRead')->assertSee('Phones allowed.')->assertSet('isRead', false);
        $this->assertDatabaseCount('policy_acceptances', 1);
        $this->confirm($policy);
        $this->assertSame([1, 3], PolicyAcceptance::query()->with('version')->orderBy('id')->get()->pluck('version.number')->all());
    }

    public function test_records_never_change(): void
    {
        $policy = $this->publish();
        $this->confirm($policy);
        $this->assertThrows(fn () => PolicyVersion::query()->sole()->forceFill(['body' => 'Other'])->save(), LogicException::class);
        $this->assertThrows(fn () => PolicyAcceptance::query()->sole()->delete(), LogicException::class);

        Livewire::actingAs($this->admin)->test('policy-editor', ['companyId' => $this->company->id, 'policyId' => $policy->id])->call('delete')->assertHasErrors('status')->call('archive');
        $this->actingAs($this->ann->user)->get(route('policy', $policy))->assertNotFound();
        $this->assertDatabaseCount('policy_acceptances', 1);
    }

    public function test_a_pdf_is_kept_as_long_as_a_version_has_it(): void
    {
        $manage = app(ManagePolicy::class);
        $policy = $manage->create($this->company->id, 'Phone policy', $this->admin);
        $this->assertThrows(fn () => $manage->save($policy, 'Phone policy', '', UploadedFile::fake()->create('fake.pdf', 5), $this->admin));
        $manage->save($policy, 'Phone policy', '', $this->pdf(), $this->admin);
        $manage->save($policy, 'Phone policy', '', $this->pdf('better.pdf'), $this->admin);
        $files = fn (): int => count(Storage::disk(Policy::DISK)->allFiles('policies'));
        $this->assertSame(1, $files());

        $this->actingAs($this->ann->user)->get(route('policy-draft', $policy))->assertNotFound();
        $manage->publish($policy, true, $this->admin);
        $version = PolicyVersion::query()->sole();
        $this->get(route('policy-file', $version))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->admin)->get(route('policy-draft', $policy))->assertOk();

        $manage->save($policy, 'Phone policy', '<p>Text</p>', false, $this->admin);
        $this->assertSame(1, $files());
        $this->get(route('policy-file', $version))->assertOk();
    }

    public function test_nobody_reaches_the_policies_of_another_practice(): void
    {
        $other = Company::factory()->create();
        $stranger = $this->member($other, AccessRole::CompanyAdmin)->user;
        $policy = $this->publish('Secret policy');
        $global = $this->publish('Global policy', isGlobal: true);
        $this->confirm($global);

        $this->actingAs($stranger);
        session()->flush();
        $this->get(route('policies'))->assertOk()->assertSee('Global policy')->assertDontSee('Secret policy');
        $this->get(route('policy', $policy))->assertNotFound();
        $this->get(route('company.policy', $policy))->assertNotFound();
        $this->get(route('company.policy', $global))->assertOk()->assertSee('0 of 1 have confirmed it')->assertDontSee('Ann Lee');
        $this->get(route('platform.policy', $global))->assertNotFound();
        Livewire::test('policy-editor', ['companyId' => $this->company->id, 'policyId' => $policy->id])->assertStatus(419);
        Livewire::test('policy-editor', ['policyId' => $global->id])->assertNotFound();
        $this->actingAs($this->platformAdmin())->get(route('platform.policy', $policy))->assertNotFound();
        $this->get(route('platform.policies'))->assertOk()->assertSee('1 of 3')->assertDontSee('Secret policy');
    }

    public function test_people_are_reminded_for_some_weeks(): void
    {
        $this->publish();
        $this->publish('Dress code');
        $this->confirm($this->publish('Read already'));
        Notification::fake();

        foreach ([1 => 0, 5 => 1, 12 => 2, 19 => 3, 26 => 4, 33 => 4] as $days => $sent) {
            $this->travelTo("2026-06-10 12:00:00 +{$days} days");
            RunPracticeTask::everywhere(PracticeTask::RemindOfPolicies);
            Notification::assertSentToTimes($this->ann->user, PolicyToRead::class, $sent);
        }

        Notification::assertSentTo($this->ann->user, PolicyToRead::class, fn (PolicyToRead $notice): bool => $notice->titles === ['Dress code', 'Phone policy']);
    }

    public function test_the_report_shows_who_still_has_to_confirm(): void
    {
        $this->confirm($this->publish());
        $builder = app(ReportBuilder::class);
        $columns = $builder->columns(ReportKind::Policies, false);
        $rows = $builder->page($builder->query(ReportKind::Policies, $this->admin, $this->company->id, ReportFilters::of([])), 10)->getCollection()->map(fn (object $row): array => $builder->row(ReportKind::Policies, $row, $columns));

        $this->assertSame([[$this->admin->name, 'Waiting', null, null], ['Ann Lee', 'Confirmed', 1, '2026-06-10 08:00']], $rows->map(fn (array $row): array => [$row['person'], $row['result'], $row['version'], $row['confirmed']])->all());
        $this->actingAs($this->admin)->get(route('company.reports', ['report' => 'policies']))->assertOk()->assertSee('Ann Lee');
    }
}
