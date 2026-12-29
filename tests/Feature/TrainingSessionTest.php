<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Actions\ManageContent;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\TrainingSessions\Actions\BookSession;
use App\Modules\TrainingSessions\Actions\ManageSession;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Enums\SessionNews;
use App\Modules\TrainingSessions\Jobs\RemindOfSessions;
use App\Modules\TrainingSessions\Models\SessionBooking;
use App\Modules\TrainingSessions\Models\TrainingSession;
use App\Modules\TrainingSessions\Notifications\SessionNotice;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class TrainingSessionTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    private CompanyMember $ann;

    private Lesson $lesson;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo('2026-06-10 12:00:00');
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Lee']));
        $this->lesson = Lesson::factory()->for(CourseSection::factory()->for(Course::factory()->create(['title' => 'Fire safety'])), 'section')->create(['title' => 'Fire drill', 'type' => LessonType::Session, 'body' => null]);
        $this->enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->lesson->course)->create();
    }

    /** @param  array<string, mixed>  $input */
    private function plan(string $day = '2026-06-20', array $input = [], bool $isGlobal = false): TrainingSession
    {
        return app(ManageSession::class)->save(null, $isGlobal ? null : $this->company->id, ['lesson' => $this->lesson->id, 'day' => $day, 'from' => '10:00', 'until' => '11:30', 'place' => 'Room 2', 'link' => '', 'trainer' => '', 'seats' => '', ...$input], $isGlobal ? $this->platformAdmin() : $this->admin);
    }

    private function join(TrainingSession $session): void
    {
        app(BookSession::class)->join($this->ann->user, $this->company, $this->enrollment->id, $session->id);
    }

    private function assertTold(SessionNews $news, int $times = 1): void
    {
        $this->assertCount($times, Notification::sent($this->ann->user, SessionNotice::class, fn (SessionNotice $notice): bool => $notice->news === $news));
    }

    public function test_a_session_is_planned_held_and_finishes_the_course(): void
    {
        $this->actingAs($this->admin);
        Livewire::test('session-form', ['companyId' => $this->company->id])->call('save')->assertHasErrors(['lesson', 'day', 'from', 'until', 'place'])
            ->set(['lesson' => (string) $this->lesson->id, 'day' => '2026-06-20', 'from' => '10:00', 'until' => '11:30', 'link' => 'https://example.com/meet', 'seats' => '5'])->call('save')->assertHasNoErrors()->assertRedirect();
        $session = TrainingSession::query()->sole();
        // 10 in the morning in New York.
        $this->assertSame('2026-06-20 14:00:00', $session->starts_at->toDateTimeString());

        $this->actingAs($this->ann->user);
        $this->get(route('training.lesson', [$this->enrollment, $this->lesson]))->assertOk()->assertSee('Sat, Jun 20, 2026, 10:00 AM to 11:30 AM ET')->assertDontSee('example.com/meet')->assertDontSee('Mark as done');
        $this->assertThrows(fn () => app(RecordLesson::class)->complete($this->ann->user, $this->company, $this->enrollment->id, $this->lesson->id), ValidationException::class);
        Livewire::test('choose-session', ['enrollmentId' => $this->enrollment->id, 'lessonId' => $this->lesson->id])->call('join', $session->id)->assertHasNoErrors()->assertSee(['You have a place', 'https://example.com/meet']);
        $this->assertTold(SessionNews::Booked);
        $this->get(route('dashboard'))->assertSee('Your next session');

        $this->travelTo('2026-06-20 16:00:00');
        $this->get(route('training.lesson', [$this->enrollment, $this->lesson]))->assertSee('This session is over')->assertDontSee('You have a place')->assertDontSee('example.com/meet');
        $this->travelTo('2026-06-10 12:00:00');

        $this->actingAs($this->admin);
        $booking = SessionBooking::query()->sole();
        $page = Livewire::test('session-people', ['companyId' => $this->company->id, 'sessionId' => $session->id])->assertSee('Ann Lee')->call('mark', $booking->id, true)->assertHasErrors('people');
        $this->travelTo('2026-06-20 14:05:00');
        $page->call('mark', $booking->id, false)->assertHasNoErrors()->call('mark', $booking->id, true)->assertHasNoErrors()->call('mark', $booking->id, false)->assertHasErrors('people');
        $this->assertSame(BookingState::Attended, $booking->refresh()->state);
        $this->assertSame(EnrollmentStatus::Completed, $this->enrollment->refresh()->status);
        $this->actingAs($this->ann->user)->get(route('training.lesson', [$this->enrollment, $this->lesson]))->assertSee('You took part');
        $this->actingAs($this->admin)->get(route('company.reports', ['report' => 'attendance']))->assertSee(['Ann Lee', 'Fire drill', 'Attended']);
    }

    public function test_everyone_has_one_place_and_seats_are_limited(): void
    {
        [$first, $second, $small] = [$this->plan(), $this->plan('2026-06-21'), $this->plan('2026-06-22', ['seats' => 1])];
        $this->join($first);
        $this->join($second);
        $this->assertSame([$second->id], SessionBooking::query()->pluck('training_session_id')->all());

        $bob = $this->member($this->company);
        $other = Enrollment::factory()->for($bob, 'member')->for($this->lesson->course)->create();
        $page = Livewire::actingAs($this->admin)->test('session-people', ['companyId' => $this->company->id, 'sessionId' => $small->id])->call('add')->assertHasErrors('people')->set('people', [(string) $other->id])->call('add')->assertHasNoErrors();
        $this->assertThrows(fn () => $this->join($small), ValidationException::class);

        $page->call('remove', SessionBooking::query()->where('enrollment_id', $other->id)->sole()->id)->assertHasNoErrors();
        $this->join($small);
        app(BookSession::class)->leave($this->ann->user, $this->company, $this->enrollment->id, $small->id);
        $this->assertDatabaseCount('training_session_bookings', 0);

        $this->travelTo('2026-06-22 15:00:00');
        $this->assertThrows(fn () => $this->join($small), ValidationException::class);
        // Someone who came without a place.
        $page->set('people', [(string) $other->id])->call('add')->assertHasNoErrors()->call('markAll')->assertHasNoErrors();
        $this->assertSame(EnrollmentStatus::Completed, $other->refresh()->status);
    }

    public function test_people_hear_of_changes_and_are_reminded_once(): void
    {
        $session = $this->plan();
        $this->join($session);
        Livewire::actingAs($this->admin)->test('session-form', ['companyId' => $this->company->id, 'sessionId' => $session->id])->assertSet('from', '10:00')->set('trainer', 'Dr. Fox')->call('save')->assertHasNoErrors();
        $this->assertTold(SessionNews::Changed, 0);
        Livewire::test('session-form', ['companyId' => $this->company->id, 'sessionId' => $session->id])->set('from', '09:00')->call('save')->assertHasNoErrors();
        $this->assertTold(SessionNews::Changed);

        foreach (['2026-06-18 11:00:00' => 0, '2026-06-19 11:00:00' => 1, '2026-06-19 11:05:00' => 1] as $moment => $times) {
            $this->travelTo($moment);
            (new RemindOfSessions)->handle();
            $this->assertTold(SessionNews::Tomorrow, $times);
        }

        Livewire::test('session-people', ['companyId' => $this->company->id, 'sessionId' => $session->id])->call('cancel')->assertHasNoErrors()->call('cancel')->assertHasErrors('session');
        $this->assertTold(SessionNews::Cancelled);
        $this->assertThrows(fn () => $this->join($session), ValidationException::class);
    }

    public function test_a_session_of_empower_is_for_every_practice(): void
    {
        $session = $this->plan(isGlobal: true);
        $this->join($session);
        $other = Company::factory()->create();
        CompanyEntitlement::factory()->for($other)->create();
        $colleague = $this->member($other, AccessRole::CompanyAdmin);
        $theirs = Enrollment::factory()->for($colleague, 'member')->for($this->lesson->course)->create();
        $booking = SessionBooking::query()->sole();

        $this->actingAs($colleague->user)->get(route('company.session', $session))->assertOk()->assertDontSee('Ann Lee');
        $page = Livewire::test('session-people', ['companyId' => $other->id, 'sessionId' => $session->id])->set('people', [(string) $this->enrollment->id])->call('add')->assertHasErrors('people')
            ->set('people', [(string) $theirs->id])->call('add')->assertHasNoErrors();
        $this->travelTo('2026-06-20 15:00:00');
        $page->call('mark', SessionBooking::query()->where('enrollment_id', $theirs->id)->sole()->id, true)->assertForbidden();
        Livewire::test('session-people', ['companyId' => $other->id, 'sessionId' => $session->id])->call('mark', $booking->id, true)->assertNotFound();
        Livewire::test('session-people', ['sessionId' => $session->id])->assertNotFound();

        Livewire::actingAs($this->platformAdmin())->test('session-people', ['sessionId' => $session->id])->assertSee('Ann Lee')->call('markAll')->assertHasNoErrors();
        $this->assertSame(EnrollmentStatus::Completed, $theirs->refresh()->status);
    }

    public function test_nobody_reaches_the_sessions_of_another_practice(): void
    {
        $session = $this->plan();
        $other = Company::factory()->create();
        CompanyEntitlement::factory()->for($other)->create();
        $stranger = $this->member($other, AccessRole::CompanyAdmin);
        $theirs = Enrollment::factory()->for($stranger, 'member')->for($this->lesson->course)->create();

        $this->actingAs($stranger->user)->get(route('company.session', $session))->assertNotFound();
        $this->get(route('company.sessions'))->assertOk()->assertDontSee('Room 2');
        $this->assertThrows(fn () => app(BookSession::class)->join($stranger->user, $other, $theirs->id, $session->id));
        Livewire::test('session-form', ['companyId' => $other->id, 'sessionId' => $session->id])->assertNotFound();
        $this->actingAs($this->platformAdmin())->get(route('platform.session', $session))->assertNotFound();
        $this->get(route('platform.sessions'))->assertOk()->assertDontSee('Room 2');
    }

    public function test_a_lesson_with_planned_sessions_stays(): void
    {
        $session = $this->plan();
        Lesson::factory()->for($this->lesson->section, 'section')->create();
        $by = $this->platformAdmin();
        $this->assertThrows(fn () => app(ManageContent::class)->removeLesson($this->lesson, $by), ValidationException::class);
        app(ManageSession::class)->cancel($session, $this->admin);
        app(ManageContent::class)->removeLesson($this->lesson, $by);
        $this->actingAs($this->admin)->get(route('company.session', $session))->assertOk()->assertSee('Fire drill');
    }
}
