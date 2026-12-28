<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\LessonFile;
use App\Modules\Enrollments\Actions\ChangeEnrollment;
use App\Modules\Enrollments\Actions\EnrollMembers;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Roles\Enums\AccessRole;
use Closure;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $manager;

    private CompanyMember $ann;

    private CompanyMember $ben;

    private Course $privacy;

    private Course $safety;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->manager = $this->member($this->company, AccessRole::CompanyManager)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->ben = $this->member($this->company, user: User::factory()->create(['name' => 'Ben Ray']));
        $this->privacy = Course::factory()->create(['title' => 'Privacy']);
        $this->safety = Course::factory()->for($this->company, 'owner')->create(['title' => 'Safety']);
    }

    /**
     * @param  list<CompanyMember>  $members
     * @param  list<Course>  $courses
     */
    private function enroll(array $members, array $courses, bool $repeat = false, ?User $by = null): void
    {
        app(EnrollMembers::class)->handle($this->company, array_column($members, 'id'), array_column($courses, 'id'), $repeat, $by ?? $this->manager);
    }

    /** @param  class-string<\Throwable>  $exception */
    private function assertStopped(string $exception, Closure $change): void
    {
        $count = Enrollment::query()->count();

        try {
            $change();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e);
            $this->assertDatabaseCount('enrollments', $count);

            return;
        }

        $this->fail('The change was allowed.');
    }

    public function test_a_manager_enrolls_people_with_one_email_each(): void
    {
        $this->enroll([$this->ann], [$this->privacy]);

        Livewire::actingAs($this->manager)->test('pages::company.enrollments')
            ->call('enroll')->assertHasErrors(['people', 'courses'])
            ->set(['people' => [(string) $this->ann->id, (string) $this->ben->id], 'courses' => [(string) $this->privacy->id, (string) $this->safety->id]])
            ->call('enroll')->assertHasNoErrors()->assertSet('people', [])
            ->assertSee('3 enrollments added.')->assertSee('Already enrolled: 1.')
            ->set('search', 'ben')->assertSee('Safety')
            ->set('status', 'completed')->assertSee('No enrollments found');

        Notification::assertSentToTimes($this->ann->user, EnrolledInCourses::class, 2);
        Notification::assertSentTo($this->ann->user, EnrolledInCourses::class, fn (EnrolledInCourses $email): bool => $email->courses === ['Safety']);
        Notification::assertSentToTimes($this->ben->user, EnrolledInCourses::class, 1);
        Notification::assertSentTo($this->ben->user, EnrolledInCourses::class, fn (EnrolledInCourses $email): bool => $email->courses === ['Privacy', 'Safety']
            && str_contains($email->toMail($this->ben->user)->render()->toHtml(), 'Safety'));

        $enrollment = Enrollment::query()->where('company_member_id', $this->ben->id)->firstOrFail();
        $this->assertSame([EnrollmentStatus::Active, 1, $this->manager->id, $this->company->id, 'manual'], [$enrollment->status, $enrollment->cycle, $enrollment->assigned_by, $enrollment->company_id, $enrollment->assignment_source->value]);
        $this->assertNotNull($enrollment->enrollment_batch_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment_batch.created', 'company_id' => $this->company->id, 'actor_id' => $this->manager->id]);
    }

    public function test_only_a_manager_of_the_company_enrolls(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->create();

        foreach ([$this->ann->user, $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user] as $by) {
            $this->assertStopped(AuthorizationException::class, fn () => $this->enroll([$this->ann], [$this->privacy], by: $by));
            $this->assertStopped(AuthorizationException::class, fn () => app(ChangeEnrollment::class)->handle($enrollment, EnrollmentStatus::Withdrawn, $by));
        }

        Notification::assertNothingSent();
    }

    public function test_only_people_and_courses_of_the_company_are_accepted(): void
    {
        $stranger = $this->member(Company::factory()->create());
        $foreign = Course::factory()->for(Company::factory(), 'owner')->create();
        $draft = Course::factory()->create(['status' => CourseStatus::Draft]);
        app(SuspendMembership::class)->handle($this->ben, SuspensionReason::RemovedByCompany);

        foreach ([[[$stranger, $this->ann], [$this->privacy]], [[$this->ben, $this->ann], [$this->privacy]], [[$this->ann], [$foreign, $this->privacy]], [[$this->ann], [$draft]], [[], [$this->privacy]], [[$this->ann], []]] as [$members, $courses]) {
            $this->assertStopped(ValidationException::class, fn () => $this->enroll($members, $courses));
        }

        $this->assertDatabaseCount('enrollment_batches', 0);
        Notification::assertNothingSent();
    }

    public function test_a_practice_without_a_package_cannot_enroll(): void
    {
        CompanyEntitlement::query()->update(['status' => EntitlementStatus::Suspended]);

        $this->assertStopped(ValidationException::class, fn () => $this->enroll([$this->ann], [$this->privacy]));
    }

    public function test_taking_a_finished_course_again_is_a_new_cycle(): void
    {
        $first = Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->completed()->create();

        $this->assertStopped(ValidationException::class, fn () => $this->enroll([$this->ann], [$this->privacy]));
        $this->enroll([$this->ann], [$this->privacy], repeat: true);

        $this->assertSame([1 => 'completed', 2 => 'active'], Enrollment::query()->orderBy('cycle')->get()->mapWithKeys(fn (Enrollment $enrollment) => [$enrollment->cycle => $enrollment->status->value])->all());
        $this->assertNotNull($first->fresh()->completed_at);
        $this->assertStopped(ValidationException::class, fn () => $this->enroll([$this->ann], [$this->privacy], repeat: true));
        $this->actingAs($this->ann->user)->get(route('dashboard'))->assertSee('Enrolled')->assertDontSee('Finished on');
    }

    public function test_the_database_refuses_a_second_open_enrollment(): void
    {
        Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->create(['status' => EnrollmentStatus::Suspended]);

        $this->expectException(UniqueConstraintViolationException::class);
        Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->create(['cycle' => 2]);
    }

    public function test_a_manager_pauses_resumes_and_withdraws(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->create();
        $this->actingAs($this->manager)->get(route('company.person', $this->ann))->assertOk()->assertSee('Privacy')->assertSee('Withdraw');
        $page = Livewire::test('member-training', ['memberId' => $this->ann->id]);

        $page->call('pause', $enrollment->id)->assertSee('Paused');
        $this->assertNotNull($enrollment->refresh()->suspended_at);
        $page->call('pause', $enrollment->id)->assertHasErrors('enrollment');
        $page->call('resume', $enrollment->id)->assertHasNoErrors();
        $this->assertSame([EnrollmentStatus::Active, null], [$enrollment->refresh()->status, $enrollment->suspended_at]);
        $page->call('withdraw', $enrollment->id)->assertSee('Withdrawn');
        $this->assertNotNull($enrollment->refresh()->withdrawn_at);
        $page->call('resume', $enrollment->id)->assertHasErrors('enrollment');

        $this->enroll([$this->ann], [$this->privacy]);
        $this->assertDatabaseCount('enrollments', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.status_changed', 'company_id' => $this->company->id]);
    }

    public function test_a_finished_course_cannot_be_changed_by_hand(): void
    {
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->completed()->create();

        foreach (EnrollmentStatus::cases() as $status) {
            $this->assertStopped(ValidationException::class, fn () => app(ChangeEnrollment::class)->handle($enrollment, $status, $this->manager));
        }
    }

    public function test_the_page_names_courses_to_finish_first(): void
    {
        $this->safety->prerequisites()->attach($this->privacy);

        Livewire::actingAs($this->manager)->test('pages::company.enrollments')->assertDontSee('These must be finished')
            ->set('courses', [(string) $this->safety->id])->assertSee('can be opened: Privacy')
            ->set('courses', [(string) $this->safety->id, (string) $this->privacy->id])->assertDontSee('These must be finished');
        Livewire::withQueryParams(['person' => $this->ann->id])->test('pages::company.enrollments')->assertSet('people', [(string) $this->ann->id]);
    }

    /** @return array{Enrollment, string, string} the enrollment, its page and its file */
    private function lesson(): array
    {
        Storage::fake('lessons');
        Storage::disk('lessons')->put('a.pdf', 'content');
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($this->safety), 'section')->create(['title' => 'Exits', 'type' => LessonType::Pdf, 'body' => null]);
        $file = (new LessonFile)->forceFill(['lesson_id' => $lesson->id, 'path' => 'a.pdf', 'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 7, 'checksum' => str_repeat('a', 64), 'uploaded_by' => $this->manager->id]);
        $file->save();
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->safety)->create();

        return [$enrollment, route('training', $enrollment), route('lesson-file', $file)];
    }

    public function test_a_learner_opens_an_assigned_course(): void
    {
        [$enrollment, $page, $file] = $this->lesson();

        $this->actingAs($this->ann->user)->get(route('dashboard'))->assertOk()->assertSee('Safety')->assertSee($page);
        $this->get($page)->assertOk()->assertSee('Exits');
        $this->get(route('training.lesson', [$enrollment, Lesson::query()->sole()]))->assertOk()->assertSee($file);
        $this->get($file)->assertOk();
        $enrollment->forceFill(['status' => EnrollmentStatus::Completed, 'completed_at' => now()])->save();
        $this->safety->prerequisites()->attach($this->privacy);
        $this->get($file)->assertOk();

        $this->actingAs($this->ben->user)->get($file)->assertNotFound();
        $this->get(route('dashboard'))->assertSee('No courses yet');
    }

    /** @param  Closure(self, Enrollment): mixed  $close */
    #[DataProvider('reasons')]
    public function test_a_closed_course_shows_no_content(Closure $close, string $reason): void
    {
        [$enrollment, $page, $file] = $this->lesson();
        $close($this, $enrollment);

        $this->actingAs($this->ann->user)->get($page)->assertOk()->assertSee($reason)->assertDontSee('Exits')->assertDontSee($file);
        $this->get($file)->assertNotFound();
        $this->get(route('training.lesson', [$enrollment, Lesson::query()->sole()]))->assertRedirect($page);
        $this->assertDatabaseCount('lesson_progress', 0);
        $this->get(route('dashboard'))->assertOk()->assertDontSee($page);
    }

    /** @return array<string, array{Closure, string}> */
    public static function reasons(): array
    {
        return [
            'paused' => [fn (self $test, Enrollment $enrollment) => $enrollment->forceFill(['status' => EnrollmentStatus::Suspended])->save(), 'paused this course'],
            'withdrawn' => [fn (self $test, Enrollment $enrollment) => $enrollment->forceFill(['status' => EnrollmentStatus::Withdrawn])->save(), 'no longer enrolled'],
            'archived' => [fn (self $test) => $test->safety->forceFill(['status' => CourseStatus::Archived])->save(), 'not available at the moment'],
            'package ended' => [fn () => CompanyEntitlement::query()->update(['status' => EntitlementStatus::Suspended]), 'no active training package'],
            'another course first' => [function (self $test): void {
                $test->safety->prerequisites()->attach($test->privacy);
                Enrollment::factory()->for($test->ben, 'member')->for($test->privacy)->completed()->create();
            }, 'Finish first: Privacy.'],
        ];
    }

    public function test_finishing_the_required_course_opens_the_next(): void
    {
        [, $page, $file] = $this->lesson();
        $this->safety->prerequisites()->attach($this->privacy);
        $required = Enrollment::factory()->for($this->ann, 'member')->for($this->privacy)->create();
        $this->actingAs($this->ann->user)->get($file)->assertNotFound();

        $required->forceFill(['status' => EnrollmentStatus::Completed, 'completed_at' => now()])->save();
        $this->get($file)->assertOk();
        $this->get($page)->assertSee('Exits');
    }

    public function test_a_suspended_member_keeps_the_record_but_opens_nothing(): void
    {
        [$enrollment, , $file] = $this->lesson();
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->actingAs($this->ann->user)->get($file)->assertNotFound();
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);
    }

    public function test_nobody_withdraws_themselves_to_start_a_quiz_again(): void
    {
        $self = CompanyMember::query()->where('user_id', $this->manager->id)->sole();
        $enrollment = Enrollment::factory()->for($self, 'member')->for($this->privacy)->create();

        $this->assertStopped(AuthorizationException::class, fn () => app(ChangeEnrollment::class)->handle($enrollment, EnrollmentStatus::Withdrawn, $this->manager));
        Livewire::actingAs($this->manager)->test('member-training', ['memberId' => $self->id])->assertSee('Pause')->assertDontSee('Withdraw');

        $other = $this->member($this->company, AccessRole::CompanyManager)->user;
        app(ChangeEnrollment::class)->handle($enrollment, EnrollmentStatus::Withdrawn, $other);
        $this->assertSame(EnrollmentStatus::Withdrawn, $enrollment->refresh()->status);
    }
}
