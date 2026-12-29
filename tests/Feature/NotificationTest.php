<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Approvals\Actions\DecideRoleRequest;
use App\Modules\Approvals\Actions\RequestAccessRole;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Enrollments\Notifications\EnrolledInCourses;
use App\Modules\Integrations\Marketplace\Notifications\EventNeedsAttention;
use App\Modules\Learning\Notifications\CourseFinished;
use App\Modules\Notifications\Models\StoredNotification;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $riverside;

    private CompanyMember $ann;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        $this->riverside = Company::factory()->create(['name' => 'Riverside']);
        $this->ann = $this->member($this->riverside);
    }

    public function test_the_bell_is_filled_without_a_queue_worker_and_the_email_waits_for_one(): void
    {
        Queue::fake();
        $this->ann->user->notify(new EnrolledInCourses($this->riverside->id, 'Riverside', ['Safety']));

        // Both are handed to the queue; only the email to one that needs a worker.
        $connections = Queue::pushed(SendQueuedNotifications::class)->mapWithKeys(fn (SendQueuedNotifications $job): array => [$job->channels[0] => [$job->connection, $job->queue]]);
        $this->assertSame('sync', $connections['database'][0]);
        $this->assertSame([null, 'mail'], $connections['mail']);
    }

    public function test_someone_sees_opens_and_reads_their_notifications(): void
    {
        $this->ann->user->notify(new EnrolledInCourses($this->riverside->id, 'Riverside', ['Safety', 'Privacy']));
        $this->ann->user->notify(new CourseFinished($this->riverside->id, 'Safety', hasCertificate: true));
        $this->actingAs($this->ann->user);
        $certificate = $this->ann->user->notifications()->where('data->route', 'certificates')->sole();

        $this->get(route('dashboard'))->assertSeeLivewire('notification-bell')->assertSee('Notifications, 2 not read');
        $bell = Livewire::test('notification-bell')->assertSee(['2 new courses', 'Riverside enrolled you in: Safety, Privacy', 'Your certificate is ready', 'My learning']);
        $bell->call('openNotification', $certificate->id)->assertRedirect(route('certificates'));
        $this->assertSame(1, $this->ann->user->unreadNotifications()->count());

        $bell->call('readAll')->assertDontSee('Mark all as read');
        $this->assertSame(0, $this->ann->user->unreadNotifications()->count());
    }

    public function test_nobody_reaches_the_notifications_of_another_person(): void
    {
        $this->ann->user->notify(new CourseFinished($this->riverside->id, 'Secret course', true));
        $id = $this->ann->user->notifications()->sole()->id;
        $this->actingAs($this->member($this->riverside, AccessRole::CompanyAdmin)->user);

        foreach (['notification-bell', 'pages::notifications'] as $component) {
            $page = Livewire::test($component)->assertDontSee('Secret course')->call('readAll');
            $page->call('openNotification', $id)->assertNotFound();
        }

        $this->assertNull($this->ann->user->notifications()->sole()->read_at);
    }

    public function test_a_notification_opens_its_own_practice_while_the_person_belongs_to_it(): void
    {
        $lakeside = Company::factory()->create(['name' => 'Lakeside']);
        $other = $this->member($lakeside, user: $this->ann->user);
        $this->actingAs($this->ann->user)->withSession(['company_id' => $lakeside->id]);
        session(['company_id' => $lakeside->id]);
        $this->ann->user->notify(new EnrolledInCourses($this->riverside->id, 'Riverside', ['Safety']));
        $id = $this->ann->user->notifications()->sole()->id;

        Livewire::test('notification-bell')->call('openNotification', $id)->assertRedirect(route('dashboard'));
        $this->assertSame($this->riverside->id, session('company_id'));

        session(['company_id' => $lakeside->id]);
        $this->ann->forceFill(['membership_status' => 'suspended'])->save();
        Livewire::test('notification-bell')->call('openNotification', $id)->assertRedirect(route('companies.choose'));
        $this->assertSame($lakeside->id, session('company_id'));
        $this->assertTrue($other->exists);
    }

    public function test_each_portal_has_its_own_notifications(): void
    {
        $admin = $this->member($this->riverside, AccessRole::CompanyAdmin);
        $empower = $this->platformAdmin();
        $request = app(RequestAccessRole::class)->handle($this->ann, AccessRole::OfficeManager, 'I run the front desk.');
        app(DecideRoleRequest::class)->approve($request, $admin->user);
        $empower->notify(new EventNeedsAttention);

        $portals = fn (User $user): array => $user->notifications()->get()->pluck('data.portal')->all();
        $this->assertSame(['practice'], $portals($admin->user));
        $this->assertSame(['learner'], $portals($this->ann->user));
        $this->assertSame(['platform'], $portals($empower));

        $admin->user->notify(new CourseFinished($this->riverside->id, 'Safety', false));
        $this->actingAs($admin->user);
        Livewire::test('pages::notifications')->assertSee(['Role request waiting', 'Course finished'])->assertDontSee('Platform')
            ->set('portal', 'learner')->assertSee('Course finished')->assertDontSee('Role request waiting')
            // Only what is shown.
            ->call('readAll');
        $this->assertSame(['Role request waiting'], $admin->user->unreadNotifications()->get()->pluck('data.title')->all());
    }

    public function test_old_notifications_are_removed(): void
    {
        $this->ann->user->notify(new CourseFinished($this->riverside->id, 'Safety', true));
        $this->travel(StoredNotification::DAYS - 1)->days();
        $this->artisan('model:prune', ['--model' => [StoredNotification::class]]);
        $this->assertDatabaseCount('notifications', 1);

        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [StoredNotification::class]]);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_the_account_menu_holds_the_sign_out(): void
    {
        $html = $this->actingAs($this->ann->user)->get(route('dashboard'))->assertSee('id="account-menu"', false)->getContent();

        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
        $this->assertGreaterThan(strpos($html, 'id="account-menu"'), strpos($html, 'action="'.route('logout').'"'));
    }
}
