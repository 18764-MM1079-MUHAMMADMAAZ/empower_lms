<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Feedback\Actions\GiveFeedback;
use App\Modules\Feedback\Models\CourseFeedback;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CourseFeedbackTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const string QUESTION = 'How was this course?';

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-10 12:00:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee', 'email' => 'ann@clinic.test']));
        $this->course = Course::factory()->for($this->company, 'owner')->create(['title' => 'Fire safety']);
        Lesson::factory()->for(CourseSection::factory()->for($this->course), 'section')->create();
    }

    private function finished(string $day = '2026-06-09', ?CompanyMember $member = null): Enrollment
    {
        return Enrollment::factory()->for($member ?? $this->ann, 'member')->for($this->course)->completed()->create(['completed_at' => $day]);
    }

    public function test_people_answer_once_and_admins_see_it_without_a_name(): void
    {
        $enrollment = $this->finished();
        $before = AuditLog::query()->count();
        $this->actingAs($this->ann->user)->get(route('training', $enrollment))->assertOk()->assertSee(self::QUESTION);
        Livewire::test('give-feedback', ['enrollmentId' => $enrollment->id])->call('send')->assertHasErrors(['usefulness', 'clarity'])
            ->set(['usefulness' => '6', 'clarity' => '0'])->call('send')->assertHasErrors(['usefulness', 'clarity'])
            ->set(['usefulness' => '4', 'clarity' => '5', 'comment' => '<b>More examples</b>'])->call('send')->assertHasNoErrors()->assertSee('Thank you');
        $this->assertSame([4, 5, '2026-06-10'], [($given = CourseFeedback::query()->sole())->usefulness, $given->clarity, $given->given_on->toDateString()]);
        $this->assertSame($before, AuditLog::query()->count());
        $this->get(route('training', $enrollment))->assertDontSee(self::QUESTION);
        $this->assertThrows(fn () => app(GiveFeedback::class)->handle($this->ann->user, $this->company, $enrollment->id, 1, 1, null), ValidationException::class);

        $this->actingAs($this->admin);
        Livewire::test('course-feedback', ['companyId' => $this->company->id, 'courseId' => $this->course->id])->assertSee(['4.0 of 5', '5.0 of 5', '<b>More examples</b>'])->assertDontSee('Ann');
        $this->get(route('company.course', $this->course))->assertOk()->assertSee('More examples');
        $this->get(route('company.reports', ['report' => 'feedback', 'courseId' => $this->course->id]))->assertOk()->assertSee(['2026-06', 'More examples'])->assertDontSee(['Ann Lee', 'ann@clinic.test']);
    }

    public function test_only_people_who_finished_lately_are_asked(): void
    {
        $open = Enrollment::factory()->for($this->ann, 'member')->for($this->course)->create();
        $give = app(GiveFeedback::class);
        $this->assertThrows(fn () => $give->handle($this->ann->user, $this->company, $open->id, 5, 5, null), ValidationException::class);
        $colleague = $this->member($this->company);
        $this->assertFalse($give->isAsked($this->finished('2026-03-01', $colleague)->load('course')));

        // Nobody answers for someone else.
        $theirs = $this->finished(member: $this->member($this->company));
        $this->assertThrows(fn () => $give->handle($this->ann->user, $this->company, $theirs->id, 1, 1, null));
        $this->assertDatabaseCount('course_feedback', 0);

        Livewire::actingAs($this->admin)->test('course-editor', ['companyId' => $this->company->id, 'courseId' => $this->course->id])->assertSet('asksFeedback', true)->set('asksFeedback', false)->call('save')->assertHasNoErrors();
        $this->assertFalse($give->isAsked($theirs->load('course')));
        $this->assertThrows(fn () => $give->handle($theirs->member->user, $this->company, $theirs->id, 1, 1, null), ValidationException::class);
    }

    public function test_another_practice_does_not_see_the_answers(): void
    {
        $enrollment = $this->finished();
        app(GiveFeedback::class)->handle($this->ann->user, $this->company, $enrollment->id, 2, 3, 'Too long');
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        $this->actingAs($stranger->user);
        Livewire::test('course-feedback', ['companyId' => $stranger->company_id, 'courseId' => $this->course->id])->assertNotFound();
        Livewire::test('course-feedback', ['companyId' => $this->company->id, 'courseId' => $this->course->id])->assertStatus(419);
        Livewire::test('course-feedback', ['courseId' => $this->course->id])->assertNotFound();
        $this->get(route('company.reports', ['report' => 'feedback']))->assertOk()->assertDontSee('Too long');
    }
}
