<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Models\RoleRequest;
use App\Modules\Approvals\Notifications\RoleRequestWaiting;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Notifications\InvitationToJoin;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseSection;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Models\CourseAssignmentRule;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Integrations\Marketplace\Models\ProvisioningRequest;
use App\Modules\Integrations\Marketplace\Notifications\ProvisioningNeedsAttention;
use App\Modules\Integrations\Marketplace\Services\WebhookSignature;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Services\CompanyAccess;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\Support\FakeMarketplace;
use Tests\TestCase;

/**
 * The business workflows A to I of the brief from end to end: through the pages, the signed events and
 * a real queue worker, against the simulated Marketplace. The details are in the tests of each module.
 */
class WorkflowTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const SECRET = 'not-a-real-webhook-secret';

    private const ADMIN = ['is_admin_on_record' => true];

    private const BEN = ['sub' => '54', 'name' => 'Ben Ray', 'email' => 'ben@practice.test'];

    private FakeMarketplace $marketplace;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Sleep::fake();
        Storage::fake(ReportExport::DISK);
        config(['queue.default' => 'database', 'marketplace.webhooks' => ['secret' => self::SECRET, 'previous_secret' => null]]);
        $this->seed(ReferenceDataSeeder::class);
        $this->marketplace = new FakeMarketplace;
        $this->marketplace->practices['talkehr/1011163'] = FakeMarketplace::practiceExample();
        $course = Course::factory()->create(['title' => 'Privacy']);
        $this->lesson = Lesson::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        CourseAssignmentRule::factory()->for($course)->create();
    }

    /** Runs what is waiting, as the queue workers do. */
    private function work(): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'integration,default,mail,exports', '--memory' => 1024, '--sleep' => 0]);
    }

    /** @param  array<string, mixed>  $claims  replaces what the Marketplace says about the person */
    private function signIn(array $claims = []): void
    {
        $this->post(route('logout'));
        $this->get(route('home'))->assertOk()->assertSee(route('login'));
        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url, $claims)))->assertRedirect();
    }

    /** @param  array<string, mixed>  $claims */
    private function join(array $claims = []): CompanyMember
    {
        $this->signIn($claims);
        Livewire::test('pages::onboarding')->call('confirm')->assertHasNoErrors()->assertRedirect(route('dashboard'));
        $this->work();

        return CompanyMember::query()->with(['user', 'company'])->where('user_id', auth()->id())->latest('id')->firstOrFail();
    }

    /** The admin invites a colleague, who follows the link in the email and joins. */
    private function inviteAndJoin(User $admin, array $claims): CompanyMember
    {
        $this->actingAs($admin);
        Livewire::test('pages::company.invitations')->set(['name' => $claims['name'], 'email' => $claims['email'], 'role' => 'provider'])->call('invite')->assertHasNoErrors();
        $this->work();
        $link = null;
        Notification::assertSentOnDemand(InvitationToJoin::class, function (InvitationToJoin $mail) use (&$link): bool {
            $link = $mail->url();

            return true;
        });

        $this->post(route('logout'));
        $this->get($link)->assertOk();
        $url = $this->get(route('login'))->headers->get('Location');
        $this->get(route('auth.marketplace.callback', $this->marketplace->approve($url, $claims)))->assertRedirect(route('onboarding'));
        Livewire::test('pages::onboarding')->call('confirm')->assertHasNoErrors()->assertRedirect(route('dashboard'));
        $this->work();

        return CompanyMember::query()->with(['user', 'company'])->where('user_id', auth()->id())->firstOrFail();
    }

    /** @param  array<string, mixed>  $data  replaces fields of the example's data */
    private function event(string $example, string $id, array $data): void
    {
        $event = json_decode(file_get_contents(__DIR__."/../Fixtures/marketplace/{$example}.json"), true, flags: JSON_THROW_ON_ERROR);
        $body = json_encode(['event_id' => $id, 'data' => array_replace($event['data'], $data)] + $event);
        $time = (string) now()->getTimestamp();
        $this->call('POST', '/api/marketplace/webhooks', server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json', 'X-Empower-Event-Id' => $id, 'X-Empower-Timestamp' => $time, 'X-Empower-Signature' => WebhookSignature::sign($time, $body, self::SECRET),
        ]), content: $body)->assertStatus(202);
        $this->work();
    }

    private function order(string $id, string $status, int $version): void
    {
        $entitlement = ['status' => $status, 'version' => $version] + FakeMarketplace::practiceExample()['entitlements'][0];
        $this->event('entitlement-changed', $id, ['entitlements' => [$entitlement]]);
    }

    private function enrollment(CompanyMember $member): Enrollment
    {
        return Enrollment::query()->where('company_member_id', $member->id)->sole();
    }

    /** Finishes the only lesson, and with it the course. */
    private function finishCourse(CompanyMember $member): Certificate
    {
        $enrollment = $this->enrollment($member);
        Livewire::actingAs($member->user)->test('pages::training-lesson', ['enrollment' => $enrollment, 'lesson' => $this->lesson])->call('done')->assertHasNoErrors();

        return Certificate::query()->where('enrollment_id', $enrollment->id)->sole();
    }

    private function assertHistoryIsKept(Certificate $certificate, User $user): void
    {
        $this->assertDatabaseHas('enrollments', ['id' => $certificate->enrollment_id, 'status' => 'completed']);
        $this->assertDatabaseHas('lesson_progress', ['enrollment_id' => $certificate->enrollment_id]);
        $this->actingAs($user)->get(route('certificate.download', $certificate))->assertOk();
        $this->get(route('certificate.verify', $certificate->number))->assertOk()->assertSee($certificate->learner_name);
    }

    public function test_workflow_a_first_time_user(): void
    {
        $this->signIn();
        $this->get(route('onboarding'))->assertOk()->assertSee('Example Clinic')->assertSee('NP');
        $this->assertDatabaseEmpty('users');

        Livewire::test('pages::onboarding')->call('confirm')->assertRedirect(route('dashboard'));
        $this->work();

        $member = CompanyMember::query()->with(['user', 'company', 'trainingRole'])->sole();
        $this->assertAuthenticatedAs($member->user);
        $this->assertSame(['Jane Provider', 'jane@practice.test', '1011163', 'np'], [$member->user->name, $member->user->email, $member->company->external_practice_id, $member->trainingRole->key]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Example Clinic')->assertSee('Privacy');
        $this->get(route('training.lesson', [$this->enrollment($member), $this->lesson]))->assertOk();
    }

    public function test_workflow_b_additional_practice_staff(): void
    {
        $jane = $this->join(self::ADMIN);

        // Without an invitation nobody gets into a practice that is already here (decision D1).
        $this->signIn(self::BEN);
        Livewire::test('pages::onboarding')->call('confirm')->assertNoRedirect();
        $this->assertGuest();

        $ben = $this->inviteAndJoin($jane->user, self::BEN);
        $this->assertSame($jane->company_id, $ben->company_id);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('company_entitlements', 1);
        $this->get(route('dashboard'))->assertOk()->assertSee('Privacy');
        $this->get(route('company.people'))->assertForbidden();
    }

    public function test_workflow_c_administrator_approval(): void
    {
        $roles = fn (CompanyMember $member): array => app(CompanyAccess::class)->rolesOf($member);
        $jane = $this->join(self::ADMIN);
        $this->assertSame([AccessRole::CompanyAdmin], $roles($jane));

        $ben = $this->inviteAndJoin($jane->user, self::ADMIN + self::BEN);
        $olga = $this->inviteAndJoin($jane->user, ['sub' => '55', 'name' => 'Olga Office', 'email' => 'olga@practice.test', 'partner_role' => 'Office Manager', 'partner_is_admin' => false]);

        // The Marketplace knows Ben as an admin too. Olga asks, and learns meanwhile.
        $this->assertSame([[AccessRole::CompanyAdmin], []], [$roles($ben), $roles($olga)]);
        $this->actingAs($olga->user)->get(route('dashboard'))->assertOk()->assertSee('Privacy');
        $this->get(route('company.approvals'))->assertForbidden();
        Livewire::test('pages::access')->set('reason', 'I run the front desk.')->call('ask')->assertHasNoErrors();
        Notification::assertSentTo([$jane->user, $ben->user], RoleRequestWaiting::class);

        Livewire::actingAs($jane->user)->test('role-requests', ['companyId' => $jane->company_id])->call('review', RoleRequest::query()->sole()->id)->call('approve')->assertHasNoErrors();
        $this->assertSame([AccessRole::CompanyAdmin], $roles($olga));

        // Ben stops being an admin at the partner: his next sign-in ends the role. Olga keeps hers.
        $this->signIn(['partner_is_admin' => false] + self::BEN);
        $this->assertSame([[], [AccessRole::CompanyAdmin]], [$roles($ben), $roles($olga)]);
        $this->get(route('company.people'))->assertForbidden();
    }

    public function test_workflows_d_and_e_subscription_cancellation_and_renewal(): void
    {
        $jane = $this->join();
        $certificate = $this->finishCourse($jane);
        $open = Enrollment::factory()->for($jane, 'member')->for($second = Course::factory()->create())->create();
        $lesson = Lesson::factory()->for(CourseSection::factory()->for($second), 'section')->create();
        $this->actingAs($jane->user)->get(route('training.lesson', [$open, $lesson]))->assertOk();

        $this->order('evt_cancelled', 'suspended', 15);
        $this->get(route('training.lesson', [$open, $lesson]))->assertRedirect(route('training', $open));
        $this->assertSame('active', $open->refresh()->status->value);
        $this->assertHistoryIsKept($certificate, $jane->user);

        $this->order('evt_renewed', 'active', 16);
        $this->signIn();
        $this->assertAuthenticatedAs($jane->user);
        $this->get(route('training.lesson', [$open, $lesson]))->assertOk();
        $this->assertHistoryIsKept($certificate, $jane->user);
        $this->assertSame([1, 1, 2], [User::query()->count(), CompanyMember::query()->count(), Enrollment::query()->count()]);
    }

    public function test_workflow_f_user_deactivation_and_reactivation(): void
    {
        $jane = $this->join();
        $certificate = $this->finishCourse($jane);
        $this->actingAs($jane->user);

        $this->event('user-changed', 'evt_off', ['status' => 'inactive']);
        $this->assertFalse($jane->fresh()->isActive());
        $this->get(route('dashboard'))->assertDontSee('Privacy');
        $this->assertHistoryIsKept($certificate, $jane->user);

        $this->event('user-changed', 'evt_on', ['status' => 'active', 'version' => 8]);
        $this->assertTrue($jane->fresh()->isActive());
        $this->signIn();
        $this->get(route('dashboard'))->assertOk()->assertSee('Privacy');
        $this->assertHistoryIsKept($certificate, $jane->user);
    }

    public function test_workflow_g_integration_failure(): void
    {
        $admin = $this->platformAdmin();
        $this->signIn();
        $this->marketplace->failFromCall = 1;
        Livewire::test('pages::onboarding')->call('confirm')->assertSee('We are finishing your setup');
        $request = ProvisioningRequest::query()->sole();

        // Tried again after 1, 6, 21 and 51 minutes, and not before.
        foreach ([1, 5, 15, 30] as $minutes) {
            $this->assertSame(ProvisioningStatus::Pending, $request->refresh()->status);
            $attempts = $request->attempts;
            $this->work();
            $this->assertSame($attempts, $request->refresh()->attempts);
            $this->travel($minutes)->minutes();
            $this->travel(1)->seconds();
            $this->work();
            $this->assertSame($attempts + 1, $request->refresh()->attempts);
        }

        $this->assertSame(ProvisioningStatus::Failed, $request->status);
        $this->assertDatabaseEmpty('company_members');
        $this->assertDatabaseHas('integration_logs', ['direction' => 'outgoing', 'http_status' => 500]);
        Notification::assertSentTo($admin, ProvisioningNeedsAttention::class);

        // The Marketplace is back, and an admin starts the setup again.
        $this->marketplace->failFromCall = null;
        $this->actingAs($admin)->get(route('platform.setups'))->assertOk()->assertSee('jane@practice.test');
        Livewire::test('pages::platform.setups')->call('retry', $request->id);
        $this->work();
        $this->assertSame('jane@practice.test', CompanyMember::query()->with('user')->sole()->user->email);
    }

    public function test_workflow_h_nightly_reconciliation(): void
    {
        $jane = $this->join(self::ADMIN);
        $certificate = $this->finishCourse($jane);
        $ben = $this->inviteAndJoin($jane->user, self::BEN);
        $second = FakeMarketplace::practiceExample()['entitlements'][0];
        $practice = FakeMarketplace::practiceExample()['practice'];

        // No event told the LMS that the order became another one and that Ben has left.
        $this->marketplace->entitlements = [
            ['practice' => $practice, 'status' => 'revoked', 'version' => 20] + $second,
            ['practice' => $practice, 'entitlement_id' => 'order:9000', 'order_id' => '9000', 'version' => 1] + $second,
        ];
        $this->marketplace->users = ['54' => ['status' => 'inactive', 'version' => 5]];

        $this->travelTo(Carbon::parse('tomorrow 03:30', 'America/New_York')->utc());
        $due = app(Schedule::class)->dueEvents($this->app)->map(fn (Event $event): string => (string) $event->command)->filter(fn (string $command): bool => str_contains($command, 'lms:reconcile'));
        $this->assertCount(1, $due);
        Artisan::call(str($due->first())->after('artisan')->ltrim('\'" ')->toString());
        $this->work();

        $this->assertDatabaseHas('company_entitlements', ['external_entitlement_id' => 'order:8812', 'status' => 'revoked']);
        $this->assertDatabaseHas('company_entitlements', ['external_entitlement_id' => 'order:9000', 'status' => 'active']);
        $this->assertSame([true, false], [$jane->fresh()->isActive(), $ben->fresh()->isActive()]);
        $this->actingAs($jane->user)->get(route('dashboard'))->assertOk()->assertSee('Privacy');
        $this->assertHistoryIsKept($certificate, $jane->user);
        $this->assertSame(2, Enrollment::query()->count());
    }

    public function test_workflow_i_company_isolation(): void
    {
        $jane = $this->join(self::ADMIN);
        $other = ['partner' => 'cch', 'id' => '77', 'name' => 'Lakeside', 'state' => 'NY'];
        $this->marketplace->practices['cch/77'] = ['practice' => $other, 'entitlements' => [['entitlement_id' => 'order:77', 'order_id' => '77'] + FakeMarketplace::practiceExample()['entitlements'][0]]];
        $zoe = $this->join(['practice' => $other, 'sub' => '90', 'name' => 'Zoe Stranger', 'email' => 'zoe@lakeside.test'] + self::ADMIN);
        $certificate = $this->finishCourse($zoe);
        $course = Course::factory()->for($zoe->company, 'owner')->create(['title' => 'Lakeside secrets']);
        Livewire::test('reports', ['companyId' => $zoe->company_id])->call('export', 'csv')->assertHasNoErrors();
        $this->work();
        $export = ReportExport::query()->sole();
        $this->get(route('report-file', $export))->assertOk();
        $enrollment = $certificate->enrollment_id;

        $this->signIn(self::ADMIN);
        $this->assertAuthenticatedAs($jane->user);

        foreach (['company.person' => $zoe, 'company.course' => $course, 'company.course.preview' => $course, 'training' => $enrollment, 'report-file' => $export, 'certificate.download' => $certificate] as $route => $record) {
            $this->get(route($route, $record))->assertNotFound();
        }

        $this->get(route('training.lesson', [$enrollment, $this->lesson]))->assertNotFound();
        $this->post(route('companies.switch'), ['company' => $zoe->company_id]);

        foreach (['dashboard', 'company.overview', 'company.people', 'company.reports', 'company.enrollments', 'company.courses', 'company.rules', 'company.groups', 'company.invitations', 'history', 'certificates', 'badges', 'levels'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Zoe Stranger')->assertDontSee('Lakeside');
        }

        $this->get(route('platform.reports'))->assertNotFound();
        $this->assertSame(2, Company::query()->count());
        $this->assertSame(1, DB::table('model_has_roles')->where('model_id', $jane->user_id)->count());
    }
}
