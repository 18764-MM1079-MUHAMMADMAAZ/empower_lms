<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\LiftSuspension;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Actions\ApplyAssignmentRules;
use App\Modules\Enrollments\Actions\ManageRules;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Jobs\ApplyAllRules;
use App\Modules\Enrollments\Jobs\ApplyCompanyRules;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Actions\ChangeTrainingRole;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Models\TrainingRole;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class AssignmentRuleTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const NO_CONDITIONS = ['partner' => null, 'state_code' => null, 'training_role_id' => null, 'effect' => RuleEffect::Assign, 'effective_from' => null, 'effective_until' => null];

    /** A talkEHR practice in Texas. */
    private Company $company;

    private CompanyMember $ann;

    private Course $privacy;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Queue::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->privacy = Course::factory()->create(['title' => 'Privacy']);
    }

    /** @param  array<string, mixed>  $conditions */
    private function rule(array $conditions = [], ?Course $course = null): CourseAssignmentRule
    {
        return CourseAssignmentRule::factory()->for($course ?? $this->privacy)->create($conditions);
    }

    private function apply(): void
    {
        app(ApplyAssignmentRules::class)->forCompany($this->company);
    }

    /** @return list<string> titles of Ann's courses */
    private function courses(): array
    {
        return Enrollment::query()->with('course')->where('company_member_id', $this->ann->id)->get()->pluck('course.title')->sort()->values()->all();
    }

    /** @param  Closure(self): array<string, mixed>  $conditions */
    #[DataProvider('conditions')]
    public function test_every_condition_must_fit(Closure $conditions, bool $fits): void
    {
        $this->travelTo('2027-03-10 12:00');
        $this->rule($conditions($this));

        $this->apply();

        $this->assertSame($fits ? ['Privacy'] : [], $this->courses());
    }

    /** @return array<string, array{Closure, bool}> */
    public static function conditions(): array
    {
        return [
            'none' => [fn () => [], true],
            'role' => [fn (self $test) => ['training_role_id' => $test->ann->training_role_id], true],
            'other role' => [fn () => ['training_role_id' => TrainingRole::factory()->create()->id], false],
            'state' => [fn () => ['state_code' => 'TX'], true],
            'other state' => [fn () => ['state_code' => 'NY'], false],
            'partner' => [fn () => ['partner' => 'talkehr'], true],
            'other partner' => [fn () => ['partner' => 'cch'], false],
            'practice' => [fn (self $test) => ['company_id' => $test->company->id], true],
            'other practice' => [fn () => ['company_id' => Company::factory()->create()->id], false],
            'one of several' => [fn (self $test) => ['training_role_id' => $test->ann->training_role_id, 'state_code' => 'NY'], false],
            'first day' => [fn () => ['effective_from' => '2027-03-10'], true],
            'not yet' => [fn () => ['effective_from' => '2027-03-11'], false],
            'last day' => [fn () => ['effective_until' => '2027-03-10'], true],
            'over' => [fn () => ['effective_until' => '2027-03-09'], false],
            'off' => [fn () => ['is_active' => false], false],
        ];
    }

    public function test_a_practice_without_a_known_state_gets_only_rules_for_every_state(): void
    {
        $this->company->forceFill(['state_code' => null])->save();
        $this->rule(['state_code' => 'TX']);
        $this->rule([], Course::factory()->create(['title' => 'For all']));

        $this->apply();

        $this->assertSame(['For all'], $this->courses());
    }

    public function test_all_matching_rules_add_up_with_one_email(): void
    {
        $this->rule();
        $own = $this->rule(['company_id' => $this->company->id], Course::factory()->for($this->company, 'owner')->create(['title' => 'Front desk']));
        $this->rule([], Course::factory()->create(['title' => 'Draft', 'status' => CourseStatus::Draft]));

        $this->apply();
        $this->apply();

        $this->assertSame(['Front desk', 'Privacy'], $this->courses());
        Notification::assertSentToTimes($this->ann->user, EnrolledInCourses::class, 1);
        Notification::assertSentTo($this->ann->user, EnrolledInCourses::class, fn (EnrolledInCourses $email): bool => $email->courses === ['Front desk', 'Privacy']);
        $enrollment = Enrollment::query()->where('course_id', $own->course_id)->sole();
        $this->assertSame(['rule', $own->id, null], [$enrollment->assignment_source->value, $enrollment->assignment_rule_id, $enrollment->assigned_by]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment_rule.applied', 'company_id' => $this->company->id, 'actor_id' => null]);
    }

    public function test_the_closest_rule_is_recorded(): void
    {
        $this->rule();
        $specific = $this->rule(['state_code' => 'TX']);
        $this->rule(['partner' => 'talkehr']);
        $this->apply();
        $this->assertSame($specific->id, Enrollment::query()->sole()->assignment_rule_id);

        Enrollment::query()->delete();
        $own = $this->rule(['company_id' => $this->company->id]);
        $this->apply();
        $this->assertSame($own->id, Enrollment::query()->sole()->assignment_rule_id);
    }

    public function test_a_practice_leaves_out_a_course_for_a_role(): void
    {
        $ben = $this->member($this->company);
        $this->rule();
        $this->rule(['company_id' => $this->company->id, 'training_role_id' => $this->ann->training_role_id, 'effect' => RuleEffect::Exclude]);
        $other = Company::factory()->create();
        CompanyEntitlement::factory()->for($other)->create();
        $cara = $this->member($other);

        $this->apply();
        app(ApplyAssignmentRules::class)->forCompany($other);

        $this->assertSame([$ben->id, $cara->id], Enrollment::query()->orderBy('company_member_id')->pluck('company_member_id')->all());
    }

    public function test_what_someone_had_before_is_not_given_again(): void
    {
        $this->rule();

        foreach ([EnrollmentStatus::Withdrawn, EnrollmentStatus::Completed, EnrollmentStatus::Suspended] as $status) {
            Enrollment::query()->delete();
            Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->create(['status' => $status]);
            $this->apply();
            $this->assertDatabaseCount('enrollments', 1);
        }

        Notification::assertNothingSent();
    }

    public function test_nobody_is_enrolled_where_training_is_closed(): void
    {
        $this->rule();
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);
        $this->apply();
        $this->assertSame([], $this->courses());

        $this->company->forceFill(['status' => CompanyStatus::Suspended])->save();
        app(LiftSuspension::class)->handle($this->ann, SuspensionReason::RemovedByCompany);
        $this->assertSame([], $this->courses());

        $this->company->forceFill(['status' => CompanyStatus::Active])->save();
        $package = CompanyEntitlement::query()->sole();
        $package->forceFill(['ends_at' => now()->subDay()])->save();
        $this->apply();
        $this->assertSame([], $this->courses());

        $package->forceFill(['ends_at' => null])->save();
        $this->apply();
        $this->assertSame(['Privacy'], $this->courses());
    }

    public function test_someone_who_returns_gets_what_they_missed(): void
    {
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);
        $this->rule();

        app(LiftSuspension::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->assertSame(['Privacy'], $this->courses());
    }

    public function test_a_new_training_role_adds_courses_and_takes_none(): void
    {
        $nurse = TrainingRole::factory()->create(['name' => 'Nurse']);
        $manager = $this->member($this->company, AccessRole::CompanyManager)->user;
        $this->rule(['training_role_id' => $this->ann->training_role_id]);
        $this->rule(['training_role_id' => $nurse->id], Course::factory()->create(['title' => 'Vaccines']));
        $this->apply();

        Livewire::actingAs($manager)->test('pages::company.person', ['member' => $this->ann])
            ->set('trainingRole', '999999')->call('saveTrainingRole')->assertHasErrors('trainingRole')
            ->set('trainingRole', (string) $nurse->id)->call('saveTrainingRole')->assertHasNoErrors()->assertSee('is Nurse');

        $this->assertSame([$nurse->id, 'manager'], [$this->ann->refresh()->training_role_id, $this->ann->role_source->value]);
        $this->assertSame(['Privacy', 'Vaccines'], $this->courses());
        $this->assertDatabaseHas('audit_logs', ['action' => 'training_role.changed', 'actor_id' => $manager->id]);

        foreach ([$this->ann->user, $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user] as $by) {
            try {
                app(ChangeTrainingRole::class)->handle($this->ann, TrainingRole::factory()->create(), $by);
                $this->fail('The change was allowed.');
            } catch (AuthorizationException) {
                $this->assertSame($nurse->id, $this->ann->refresh()->training_role_id);
            }
        }
    }

    public function test_a_platform_admin_previews_and_saves_rules(): void
    {
        $this->member($this->company, user: User::factory()->create(['name' => 'Ben Ray']));
        $texas = Company::factory()->create(['name' => 'Lakeside']);
        CompanyEntitlement::factory()->for($texas)->create();
        $this->member($texas, user: User::factory()->create(['name' => 'Cara Diaz']));
        $this->member(Company::factory()->create(), user: User::factory()->create(['name' => 'No Package']));
        $safety = Course::factory()->create(['title' => 'Safety']);
        Enrollment::factory()->for($this->ann, 'member')->for($safety)->create();

        $page = Livewire::actingAs($this->platformAdmin())->test('assignment-rules')
            ->call('save')->assertHasErrors('courses')
            ->set(['state' => 'TX', 'courses' => [(string) $this->privacy->id, (string) $safety->id]])->call('save')->assertHasNoErrors()
            ->assertSee('3 people get 5 new enrollments in 2 practices')->assertSee('Cara Diaz (Lakeside)')->assertDontSee('No Package');
        $this->assertDatabaseEmpty('course_assignment_rules');
        Queue::assertNothingPushed();

        $page->set('state', 'NY')->assertSet('preview', null)->set('state', 'TX')->call('save')->call('save')->assertSee('Saved.');
        $this->assertSame([['TX', null, true], ['TX', null, true]], CourseAssignmentRule::query()->get()->map(fn (CourseAssignmentRule $rule) => [$rule->state_code, $rule->company_id, $rule->is_active])->all());
        Queue::assertPushed(ApplyAllRules::class, 1);
        $this->assertDatabaseCount('enrollments', 1);

        $page->set(['state' => 'TX', 'courses' => [(string) $safety->id]])->call('save')->assertHasErrors('courses');
        $rule = CourseAssignmentRule::query()->firstOrFail();
        $page->call('turn', $rule->id, false)->assertSee('The rule is off');
        $this->assertFalse($rule->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment_rule.turned', 'company_id' => null]);
    }

    public function test_the_preview_counts_only_the_new_rule(): void
    {
        $this->rule([], Course::factory()->create(['title' => 'Not applied yet']));

        Livewire::actingAs($this->platformAdmin())->test('assignment-rules')
            ->set('courses', [(string) $this->privacy->id])->call('save')->assertSee('1 person gets 1 new enrollment in 1 practice');
    }

    public function test_a_company_admin_sets_rules_for_the_own_practice_only(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $foreign = Course::factory()->for(Company::factory(), 'owner')->create();

        Livewire::actingAs($admin)->test('assignment-rules', ['companyId' => $this->company->id])
            ->set('courses', [(string) $foreign->id])->call('save')->assertHasErrors('courses')
            ->set(['courses' => [(string) $this->privacy->id], 'state' => 'NY', 'partner' => 'cch'])->call('save')->assertSee('2 people get 2 new enrollments')
            ->call('save')->assertHasNoErrors()
            ->set(['ruleEffect' => 'exclude', 'courses' => [(string) $this->privacy->id]])->call('save')->assertSee('no longer given automatically')->call('save')->assertHasNoErrors();

        $rules = CourseAssignmentRule::query()->orderBy('id')->get();
        $this->assertSame([[$this->company->id, null, null, 'assign'], [$this->company->id, null, null, 'exclude']], $rules->map(fn (CourseAssignmentRule $rule) => [$rule->company_id, $rule->state_code, $rule->partner, $rule->effect->value])->all());
        Queue::assertPushed(fn (ApplyCompanyRules $job): bool => $job->companyId === $this->company->id);
        Queue::assertNotPushed(ApplyAllRules::class);
    }

    public function test_only_the_owner_manages_rules(): void
    {
        $admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $manager = $this->member($this->company, AccessRole::CompanyManager)->user;
        $global = $this->rule();
        $own = $this->rule(['company_id' => $this->company->id]);
        $manage = app(ManageRules::class);

        foreach ([[null, $global, $admin], [$this->company->id, $own, $manager]] as [$companyId, $rule, $by]) {
            foreach ([
                fn () => $manage->draft($companyId, self::NO_CONDITIONS, [$this->privacy->id], $by),
                fn () => $manage->create($companyId, self::NO_CONDITIONS, [$this->privacy->id], $by),
                fn () => $manage->turn($rule, false, $by),
            ] as $change) {
                try {
                    $change();
                    $this->fail('The change was allowed.');
                } catch (AuthorizationException) {
                    $this->assertTrue($rule->fresh()->is_active);
                }
            }
        }

        $this->assertDatabaseCount('course_assignment_rules', 2);
    }

    public function test_a_global_rule_names_no_course_of_a_practice_and_leaves_none_out(): void
    {
        $own = Course::factory()->for($this->company, 'owner')->create();
        $admin = $this->platformAdmin();

        foreach ([[self::NO_CONDITIONS, $own], [['effect' => RuleEffect::Exclude] + self::NO_CONDITIONS, $this->privacy]] as [$conditions, $course]) {
            try {
                app(ManageRules::class)->create(null, $conditions, [$course->id], $admin);
                $this->fail('The rule was accepted.');
            } catch (ValidationException) {
                $this->assertDatabaseEmpty('course_assignment_rules');
            }
        }
    }

    public function test_the_daily_run_reaches_every_practice_with_a_package(): void
    {
        Company::factory()->create();
        $suspended = Company::factory()->create(['status' => CompanyStatus::Suspended]);
        CompanyEntitlement::factory()->for($suspended)->create();

        (new ApplyAllRules)->handle();

        Queue::assertPushed(ApplyCompanyRules::class, 1);
        $this->rule();
        (new ApplyCompanyRules($this->company->id))->handle(app(ApplyAssignmentRules::class));
        $this->assertSame(['Privacy'], $this->courses());
        $this->artisan('schedule:list')->expectsOutputToContain('apply-assignment-rules');
    }

    public function test_a_practice_does_not_learn_of_courses_closed_to_it(): void
    {
        $draft = ['status' => CourseStatus::Draft];
        Course::factory()->create(['title' => 'Unannounced'] + $draft);
        Course::factory()->create(['title' => 'Pilot only', 'is_available_by_default' => false]);
        Course::factory()->for($this->company, 'owner')->create(['title' => 'Own draft'] + $draft);
        $titles = fn (?int $companyId): array => app(ManageRules::class)->courses($companyId)->orderBy('title')->pluck('title')->all();

        $this->assertSame(['Own draft', 'Privacy'], $titles($this->company->id));
        $this->assertSame(['Pilot only', 'Privacy', 'Unannounced'], $titles(null));
    }
}
