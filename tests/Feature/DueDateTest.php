<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Actions\ApplyAssignmentRules;
use App\Modules\Enrollments\Actions\ChangeDueDate;
use App\Modules\Enrollments\Actions\EnrollMembers;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Enums\PracticeTask;
use App\Modules\Enrollments\Enums\RuleEffect;
use App\Modules\Enrollments\Jobs\RunPracticeTask;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Enrollments\Notifications\LateTraining;
use App\Modules\Enrollments\Notifications\TrainingReminder;
use App\Modules\Enrollments\Notifications\TrainingToRepeat;
use App\Modules\Enrollments\Services\ReminderStage;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class DueDateTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        // Late in the evening of June 9 in New York, while it is June 10 in UTC.
        Carbon::setTestNow('2026-06-10 02:00:00');
        Notification::fake();
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        CompanyEntitlement::factory()->for($this->company)->create(['starts_at' => '2026-01-01', 'ends_at' => null]);
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->course = Course::factory()->create(['title' => 'Privacy', 'due_days' => 30]);
    }

    /** @param  array<string, mixed>  $values */
    private function enrollment(array $values = [], ?CompanyMember $member = null): Enrollment
    {
        return Enrollment::factory()->for($member ?? $this->ann, 'member')->for($this->course)->create(['enrolled_at' => '2026-05-01', ...$values]);
    }

    private function runTask(PracticeTask $task): void
    {
        RunPracticeTask::everywhere($task);
    }

    private function dueOf(CompanyMember $member): ?string
    {
        return Enrollment::query()->where('company_member_id', $member->id)->latest('cycle')->firstOrFail()->due_on?->toDateString();
    }

    public function test_a_new_enrollment_gets_the_due_date_of_its_course_or_the_one_that_was_chosen(): void
    {
        $enroll = app(EnrollMembers::class);
        $enroll->handle($this->company, [$this->ann->id], [$this->course->id], false, $this->admin);
        $this->assertSame('2026-07-09', $this->dueOf($this->ann));
        Notification::assertSentTo($this->ann->user, EnrolledInCourses::class, fn (EnrolledInCourses $email): bool => str_contains($email->toMail($this->ann->user)->render()->toHtml(), 'Privacy, due on July 9, 2026'));

        $ben = $this->member($this->company);
        Livewire::actingAs($this->admin)->test('pages::company.enrollments')
            ->set(['people' => [(string) $ben->id], 'courses' => [(string) $this->course->id], 'dueOn' => '2026-06-08'])->call('enroll')->assertHasErrors('dueOn')
            ->set('dueOn', '2026-06-20')->call('enroll')->assertHasNoErrors();
        $this->assertSame('2026-06-20', $this->dueOf($ben));
    }

    public function test_the_days_of_a_rule_go_before_those_of_the_course(): void
    {
        CourseAssignmentRule::factory()->for($this->course)->create(['due_days' => 10]);
        app(ApplyAssignmentRules::class)->forCompany($this->company);
        $this->assertSame('2026-06-19', $this->dueOf($this->ann));

        Livewire::actingAs($this->platformAdmin())->test('assignment-rules')->set(['courses' => [(string) $this->course->id], 'dueDays' => '0'])->call('save')->assertHasErrors('dueDays')
            ->set(['dueDays' => '14', 'from' => '2026-07-01'])->call('save')->call('save')->assertHasNoErrors()->assertSee('Due after 14 days');
        $this->assertDatabaseHas('course_assignment_rules', ['due_days' => 14]);
    }

    /** @return array<string, array{string, string, int}> */
    public static function stages(): array
    {
        return [
            'long before' => ['2026-06-30', '2026-05-01', 0],
            'a week before' => ['2026-06-16', '2026-05-01', 1],
            'the day before' => ['2026-06-10', '2026-05-01', 2],
            'the same day' => ['2026-06-09', '2026-05-01', 2],
            'only just enrolled' => ['2026-06-10', '2026-06-08', 0],
            'one day late' => ['2026-06-08', '2026-06-07', 3],
            'a week and a day late' => ['2026-06-01', '2026-05-01', 4],
            'very late' => ['2025-06-01', '2025-05-01', 6],
        ];
    }

    #[DataProvider('stages')]
    public function test_each_day_has_its_reminder(string $due, string $enrolled, int $stage): void
    {
        $this->assertSame($stage, ReminderStage::of($due, $enrolled, '2026-06-09'));
    }

    public function test_people_are_reminded_once_for_each_step(): void
    {
        $this->enrollment(['due_on' => '2026-06-10']);
        $this->runTask(PracticeTask::Remind);
        $this->runTask(PracticeTask::Remind);
        Notification::assertSentToTimes($this->ann->user, TrainingReminder::class, 1);
        Notification::assertSentTo($this->ann->user, TrainingReminder::class, fn (TrainingReminder $email): bool => ! $email->courses[0]['isLate'] && str_contains($email->toMail($this->ann->user)->render()->toHtml(), 'Privacy, due on June 10, 2026'));

        // Still June 10 in New York: the due date itself is not late.
        Carbon::setTestNow('2026-06-11 02:00:00');
        $this->runTask(PracticeTask::Remind);
        Notification::assertSentToTimes($this->ann->user, TrainingReminder::class, 1);

        Carbon::setTestNow('2026-06-11 12:00:00');
        $this->runTask(PracticeTask::Remind);
        Notification::assertSentToTimes($this->ann->user, TrainingReminder::class, 2);
        Notification::assertSentTo($this->ann->user, TrainingReminder::class, fn (TrainingReminder $email): bool => $email->courses[0]['isLate']);
    }

    public function test_nobody_is_reminded_who_cannot_or_need_not_learn(): void
    {
        $this->enrollment(['due_on' => '2026-06-01', 'status' => EnrollmentStatus::Suspended, 'suspended_at' => now()]);
        $this->enrollment(['due_on' => '2026-06-01', 'status' => EnrollmentStatus::Completed, 'completed_at' => now()], $this->member($this->company));
        $gone = $this->member($this->company);
        $this->enrollment(['due_on' => '2026-06-01'], $gone);
        app(SuspendMembership::class)->handle($gone, SuspensionReason::RemovedByCompany);
        // A practice without a package.
        $this->enrollment(['due_on' => '2026-06-01'], $this->member(Company::factory()->create()));

        $this->runTask(PracticeTask::Remind);
        $this->runTask(PracticeTask::TellAdmins);
        Notification::assertNothingSent();

        $this->enrollment(['due_on' => '2026-06-01'], $this->member($this->company));
        $this->course->forceFill(['status' => 'archived'])->save();
        $this->runTask(PracticeTask::Remind);
        Notification::assertNothingSent();
    }

    public function test_admins_get_a_weekly_list_of_late_training_and_endings(): void
    {
        $this->enrollment(['due_on' => '2026-06-01']);
        $this->enrollment(['status' => EnrollmentStatus::Completed, 'completed_at' => '2025-07-01', 'expires_on' => '2026-07-01'], $this->member($this->company));
        $outsider = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;

        $this->runTask(PracticeTask::TellAdmins);

        Notification::assertSentTo($this->admin, LateTraining::class, fn (LateTraining $email): bool => [$email->late, $email->ending, $email->named] === [1, 1, ['Ann Lee: Privacy, due Jun 1, 2026']]
            && str_contains($email->toMail($this->admin)->render()->toHtml(), 'status=overdue') && $email->notice()->route === 'company.enrollments');
        Notification::assertNotSentTo([$outsider, $this->ann->user], LateTraining::class);
    }

    public function test_an_admin_changes_the_due_date_and_reminders_begin_again(): void
    {
        $enrollment = $this->enrollment(['due_on' => '2026-06-01', 'reminder_stage' => 4]);
        $page = Livewire::actingAs($this->admin)->test('member-training', ['memberId' => $this->ann->id])->assertSee('Late');

        $page->call('editDue', $enrollment->id)->assertSet('dueOn', '2026-06-01')->set('dueOn', '2026-06-08')->call('saveDue')->assertHasErrors('dueOn')
            ->set('dueOn', '2026-06-30')->call('saveDue')->assertHasNoErrors()->assertSee('Jun 30, 2026')->assertDontSee('Late');
        $this->assertSame(0, $enrollment->refresh()->reminder_stage);
        $this->assertSame(1, AuditLog::query()->where('action', 'enrollment.due_date_changed')->count());

        $page->call('editDue', $enrollment->id)->set('dueOn', '')->call('saveDue')->assertHasNoErrors();
        $this->assertNull($enrollment->refresh()->due_on);

        $this->assertThrows(fn () => app(ChangeDueDate::class)->handle($enrollment, '2026-07-01', $this->ann->user), AuthorizationException::class);
        $enrollment->forceFill(['status' => EnrollmentStatus::Completed, 'completed_at' => now()])->save();
        $page->call('editDue', $enrollment->id)->set('dueOn', '2026-07-01')->call('saveDue')->assertHasErrors('dueOn');
    }

    public function test_late_training_is_shown_to_the_learner_and_the_admin(): void
    {
        $this->enrollment(['due_on' => '2026-06-08']);

        $this->actingAs($this->ann->user)->withSession(['company_id' => $this->company->id])->get(route('dashboard'))->assertSee('Due Jun 8, 2026')->assertSee('Late');
        $this->actingAs($this->admin)->withSession(['company_id' => $this->company->id])->get(route('company.enrollments', ['status' => 'overdue']))->assertSee('Ann Lee')->assertSee('Jun 8, 2026');
        Enrollment::query()->update(['due_on' => '2026-06-09']);
        $this->get(route('company.enrollments', ['status' => 'overdue']))->assertSee('No enrollments found');
    }

    public function test_finishing_sets_the_end_that_stands_on_the_certificate(): void
    {
        $this->course->forceFill(['valid_months' => 12])->save();
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($this->course), 'section')->create();
        $enrollment = $this->enrollment();
        app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id);
        $certificate = Certificate::query()->sole();

        $this->assertSame(['2027-06-09', '2027-06-09'], [$enrollment->refresh()->expires_on->toDateString(), $certificate->expires_on->toDateString()]);
        $this->assertStringContainsString('Valid until June 9, 2027', view('certificates.v1', ['certificate' => $certificate])->render());
        $this->assertStringStartsWith('%PDF-', app(CertificatePdf::class)->make($certificate));
        $this->get(route('certificate.verify', $certificate->number))->assertSee('This certificate is valid')->assertSee('June 9, 2027');

        // What the course says later does not touch it.
        $this->course->forceFill(['valid_months' => null])->save();
        Carbon::setTestNow('2027-06-10 12:00:00');
        $this->get(route('certificate.verify', $certificate->number))->assertSee('This certificate has expired');
        $this->actingAs($this->ann->user)->get(route('certificates'))->assertSee('Ended Jun 9, 2027');
    }

    public function test_people_are_enrolled_again_before_the_end(): void
    {
        $this->course->forceFill(['valid_months' => 12, 'renew_days' => 30])->save();
        $old = $this->enrollment(['status' => EnrollmentStatus::Completed, 'completed_at' => '2025-07-10', 'expires_on' => '2026-07-10']);

        $this->runTask(PracticeTask::Renew);
        $this->assertDatabaseCount('enrollments', 1);

        Carbon::setTestNow('2026-06-10 12:00:00');
        $this->runTask(PracticeTask::Renew);
        $this->runTask(PracticeTask::Renew);
        $next = Enrollment::query()->where('cycle', 2)->sole();
        $this->assertSame([$this->ann->id, EnrollmentStatus::Active, 'renewal', '2026-07-10'], [$next->company_member_id, $next->status, $next->assignment_source->value, $next->due_on->toDateString()]);
        $this->assertSame(EnrollmentStatus::Completed, $old->refresh()->status);
        Notification::assertSentToTimes($this->ann->user, TrainingToRepeat::class, 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'enrollment.renewed')->count());

        // Withdrawn from the repeat: that was a decision.
        $next->forceFill(['status' => EnrollmentStatus::Withdrawn, 'withdrawn_at' => now()])->save();
        $this->runTask(PracticeTask::Renew);
        $this->assertDatabaseCount('enrollments', 2);
    }

    public function test_nobody_is_enrolled_again_against_the_wish_of_the_practice(): void
    {
        $this->course->forceFill(['valid_months' => 12, 'renew_days' => 30])->save();
        $done = ['status' => EnrollmentStatus::Completed, 'completed_at' => '2025-06-01', 'expires_on' => '2026-06-01'];
        $this->enrollment($done);
        $gone = $this->member($this->company);
        $this->enrollment($done, $gone);
        app(SuspendMembership::class)->handle($gone, SuspensionReason::RemovedByCompany);
        $rule = CourseAssignmentRule::factory()->for($this->course)->for($this->company)->create(['effect' => RuleEffect::Exclude]);

        $this->runTask(PracticeTask::Renew);
        $this->assertDatabaseCount('enrollments', 2);

        // The old end has passed: they get the usual time.
        $rule->forceFill(['is_active' => false])->save();
        $this->runTask(PracticeTask::Renew);
        $this->assertDatabaseCount('enrollments', 3);
        $this->assertSame('2026-07-09', $this->dueOf($this->ann));
    }

    public function test_the_dates_of_a_course_are_checked(): void
    {
        $editor = Livewire::actingAs($this->platformAdmin())->test('course-editor', ['courseId' => $this->course->id])->assertSet('dueDays', '30');

        $editor->set('dueDays', '0')->call('save')->assertHasErrors('dueDays')->set('dueDays', 'x')->call('save')->assertHasErrors('dueDays')
            ->set(['dueDays' => '45', 'validMonths' => '1', 'repeats' => true, 'renewDays' => '30'])->call('save')->assertHasErrors('renewDays')
            ->set('validMonths', '12')->call('save')->assertHasNoErrors();
        $this->assertSame([45, 12, 30], array_values($this->course->refresh()->only(['due_days', 'valid_months', 'renew_days'])));

        $editor->set(['dueDays' => '', 'validMonths' => ''])->call('save')->assertHasNoErrors();
        $this->assertSame([null, null, null], array_values($this->course->refresh()->only(['due_days', 'valid_months', 'renew_days'])));
    }
}
