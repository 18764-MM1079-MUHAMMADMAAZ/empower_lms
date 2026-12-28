<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Services\CertificateNumber;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Departments\Models\Department;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Learning\Actions\RecordLesson;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private CompanyMember $ann;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Riverside']);
        CompanyEntitlement::factory()->for($this->company)->create();
        $this->ann = $this->member($this->company, user: User::factory()->create(['name' => 'Ann Łee <b>']));
        $this->course = Course::factory()->create(['title' => 'Privacy']);
    }

    private function finish(): Enrollment
    {
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($this->course), 'section')->create();
        $enrollment = Enrollment::factory()->for($this->ann, 'member')->for($this->course)->create();
        app(RecordLesson::class)->complete($this->ann->user, $this->company, $enrollment->id, $lesson->id);

        return $enrollment->fresh();
    }

    public function test_finishing_a_course_gives_one_certificate(): void
    {
        $enrollment = $this->finish();
        $certificate = Certificate::query()->sole();

        $this->assertSame(['Ann Łee <b>', 'Privacy', 'Riverside', $enrollment->id], [$certificate->learner_name, $certificate->course_title, $certificate->company_name, $certificate->enrollment_id]);
        $this->assertEquals($enrollment->completed_at, $certificate->completed_at);
        $this->assertSame($certificate->number, CertificateNumber::read($certificate->number));

        $this->actingAs($this->ann->user)->get(route('training', $enrollment))->assertSee(route('certificate.download', $certificate));
        $this->get(route('certificates'))->assertOk()->assertSee($certificate->number)->assertSee('Privacy');
        $pdf = $this->get(route('certificate.download', $certificate))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        // The font with the letters of other languages.
        $this->assertStringContainsString('DejaVu', $pdf->getContent());
        $this->assertStringContainsString('Ann Łee &lt;b&gt;', view('certificates.v1', ['certificate' => $certificate])->render());
    }

    public function test_a_course_without_a_certificate_gives_none(): void
    {
        Livewire::actingAs($this->platformAdmin())->test('course-editor', ['courseId' => $this->course->id])->set('givesCertificate', false)->call('save')->assertHasNoErrors();
        $this->course->refresh();

        $this->assertNotNull($this->finish()->completed_at);
        $this->assertDatabaseCount('certificates', 0);
        $this->actingAs($this->ann->user)->get(route('certificates'))->assertSee('No certificates yet');
    }

    public function test_a_certificate_never_changes(): void
    {
        $this->finish();
        $certificate = Certificate::query()->sole();
        $this->ann->user->forceFill(['name' => 'Ann Other'])->save();
        $this->course->forceFill(['title' => 'Renamed'])->save();
        $this->company->forceFill(['name' => 'Renamed'])->save();

        $this->get(route('certificate.verify', $certificate->number))->assertSee('Ann Łee')->assertSee('Privacy')->assertSee('Riverside')->assertDontSee('Renamed');

        foreach ([fn () => $certificate->forceFill(['learner_name' => 'X'])->save(), fn () => $certificate->delete()] as $change) {
            try {
                $change();
                $this->fail('It was changed.');
            } catch (LogicException) {
                $this->assertDatabaseHas('certificates', ['id' => $certificate->id, 'learner_name' => 'Ann Łee <b>']);
            }
        }
    }

    public function test_certificates_stay_after_access_has_ended(): void
    {
        $this->finish();
        $certificate = Certificate::query()->sole();
        CompanyEntitlement::query()->update(['status' => EntitlementStatus::Suspended]);
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->get(route('certificate.verify', $certificate->number))->assertOk()->assertSee('This certificate is valid');
        $this->actingAs($this->ann->user)->get(route('companies.choose'))->assertSee(route('certificates'));
        $this->get(route('certificates'))->assertOk()->assertSee($certificate->number);
        $this->get(route('certificate.download', $certificate))->assertOk();
    }

    public function test_history_and_profile_show_every_practice_and_only_oneself(): void
    {
        $this->finish();
        $other = $this->member(Company::factory()->create(['name' => 'Lakeside']), user: $this->ann->user);
        Enrollment::factory()->for($other, 'member')->for(Course::factory()->state(['title' => 'Safety']))->create(['status' => EnrollmentStatus::Withdrawn]);
        Enrollment::factory()->for($this->member($this->company), 'member')->for(Course::factory()->state(['title' => 'Not mine']))->create();
        app(SuspendMembership::class)->handle($other, SuspensionReason::RemovedByCompany);
        app(SuspendMembership::class)->handle($this->ann, SuspensionReason::RemovedByCompany);

        $this->get(route('history'))->assertRedirect(route('login'));
        $this->actingAs($this->ann->user)->get(route('history'))->assertOk()->assertSee(['Privacy', 'Riverside', '100%', 'Finished', 'Safety', 'Lakeside', 'Withdrawn'])
            ->assertSee(route('certificate.download', Certificate::query()->sole()))->assertDontSee('Not mine');
        $this->get(route('profile'))->assertOk()->assertSee([$this->ann->user->email, 'Riverside', 'Lakeside', 'Suspended']);
        $this->get(route('companies.choose'))->assertSee([route('history'), route('profile')]);
    }

    public function test_only_the_right_people_download_a_certificate(): void
    {
        $this->finish();
        $url = route('certificate.download', Certificate::query()->sole());
        $this->get($url)->assertRedirect(route('login'));

        $manager = $this->member($this->company, AccessRole::CompanyManager);
        $this->member($other = Company::factory()->create(), AccessRole::CompanyAdmin, $manager->user);
        $lead = $this->member($this->company);
        $clinical = Department::factory()->for($this->company)->create();
        $clinical->managers()->attach($lead, ['company_id' => $this->company->id]);
        $clinical->members()->attach($this->ann, ['company_id' => $this->company->id]);
        $office = Department::factory()->for($this->company)->create();
        $office->managers()->attach($otherLead = $this->member($this->company), ['company_id' => $this->company->id]);
        $colleague = $this->member($this->company);
        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin);

        foreach ([[$manager, $this->company, 200], [$manager, $other, 404], [$lead, $this->company, 200], [$otherLead, $this->company, 404], [$colleague, $this->company, 404], [$stranger, $stranger->company, 404]] as $i => [$member, $open, $status]) {
            $this->actingAs($member->user)->withSession(['company_id' => $open->id])->get($url)->assertStatus($status);
            $this->get(route('certificates'))->assertDontSee('Privacy');
        }

        $this->actingAs($manager->user)->withSession(['company_id' => $this->company->id])->get(route('company.person', $this->ann))->assertSee($url);
    }

    public function test_anyone_with_the_number_checks_a_certificate(): void
    {
        $this->finish();
        $number = Certificate::query()->sole()->number;

        $this->get(route('certificate.verify'))->assertOk()->assertDontSee('No certificate found');

        foreach ([$number, strtolower($number), substr($number, 4), str_replace('-', ' ', $number)] as $typed) {
            $this->get(route('certificate.verify', ['number' => $typed]))->assertOk()->assertSee('This certificate is valid')->assertDontSee($this->ann->user->email);
        }

        foreach (['EMP-22222-22222', '%', "1' or 1=1", str_repeat('A', 500)] as $wrong) {
            $this->get(route('certificate.verify').'?'.http_build_query(['number' => $wrong]))->assertOk()->assertSee('No certificate found')->assertDontSee('Ann');
        }

        config(['certificates.public_verification' => false]);
        $this->get(route('certificate.verify', $number))->assertRedirect(route('login'));
        $this->actingAs($this->member($this->company)->user)->get(route('certificate.verify', $number))->assertSee('This certificate is valid');
    }

    public function test_guessing_numbers_is_slowed_down(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->get(route('certificate.verify', 'EMP-22222-22222'))->assertOk();
        }

        $this->get(route('certificate.verify', 'EMP-22222-22222'))->assertTooManyRequests();
    }
}
