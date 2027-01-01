<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Banners\Actions\ManageBanner;
use App\Modules\Banners\Models\Banner;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\BannerSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class BannerTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $admin;

    private User $learner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Banner::DISK);
        $this->seed(ReferenceDataSeeder::class);
        $this->admin = $this->platformAdmin();
        $this->learner = $this->member(Company::factory()->create())->user;
    }

    private function banner(string $name, bool $isShown = true, ?string $link = null): Banner
    {
        return app(ManageBanner::class)->save(null, $name, "{$name} in words", $link, $isShown, UploadedFile::fake()->image('b.png', 1200, 300), $this->admin);
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->admin)->test('pages::platform.banners');
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk(Banner::DISK)->allFiles('banners');
    }

    public function test_a_super_admin_adds_a_banner_that_learners_see_at_the_top_of_their_training(): void
    {
        $this->page()->call('create')->assertDispatched('open-modal')
            ->set(['name' => 'Privacy month', 'description' => 'October is privacy month', 'link' => 'https://example.com/privacy', 'picture' => UploadedFile::fake()->image('b.jpg', 1400, 400)])
            ->call('save')->assertHasNoErrors()->assertDispatched('close-modal')->assertSee('Privacy month');
        $banner = Banner::query()->sole();

        $this->actingAs($this->learner)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['alt="October is privacy month"', '<h1', 'Training is not available'], false)->assertSee('https://example.com/privacy');
        $this->get($banner->pictureUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertDatabaseHas('audit_logs', ['action' => 'banner.created', 'actor_id' => $this->admin->id]);
    }

    public function test_a_hidden_or_deleted_banner_is_gone_for_learners(): void
    {
        [$hidden, $deleted] = [$this->banner('Hidden one'), $this->banner('Deleted one')];
        $this->page()->call('show', $hidden->id, false)->call('delete', $deleted->id);

        $this->actingAs($this->learner)->get(route('dashboard'))->assertOk()->assertDontSee('Hidden one')->assertDontSee('Deleted one')->assertDontSee('News from Empower');
        $this->get($hidden->pictureUrl())->assertNotFound();
        $this->get($deleted->pictureUrl())->assertNotFound();
        $this->actingAs($this->admin)->get($hidden->pictureUrl())->assertOk();
        $this->assertSame([$hidden->picture_path], $this->files());
    }

    public function test_editing_keeps_the_picture_until_there_is_a_new_one(): void
    {
        $banner = $this->banner('First');
        $page = $this->page()->call('edit', $banner->id)->assertSet('description', 'First in words')->set('name', 'Second')->call('save')->assertHasNoErrors();
        $this->assertSame([$banner->picture_path], $this->files());

        $page->call('edit', $banner->id)->set('picture', UploadedFile::fake()->image('new.png', 1500, 300))->call('save')->assertHasNoErrors();

        $changed = $banner->fresh();
        $this->assertSame(['Second', 1500], [$changed->name, $changed->width]);
        $this->assertSame([$changed->picture_path], $this->files());
        $this->assertNotSame($banner->pictureUrl(), $changed->pictureUrl());
    }

    public function test_the_order_can_be_changed(): void
    {
        [$first, $second] = [$this->banner('Alpha'), $this->banner('Beta')];

        $this->page()->call('moveUp', $second->id)->call('moveUp', $second->id);

        $this->assertSame([$second->id, $first->id], Banner::query()->inOrder()->pluck('id')->all());
        $this->actingAs($this->learner)->get(route('dashboard'))->assertSeeInOrder(['Beta in words', 'Alpha in words', 'Next banner', 'Pause the banners']);
    }

    public function test_only_real_wide_pictures_and_safe_links_are_accepted(): void
    {
        $page = $this->page()->call('create')->set(['name' => 'X', 'description' => 'X'])->call('save')->assertHasErrors('picture');

        foreach ([
            UploadedFile::fake()->createWithContent('b.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'),
            UploadedFile::fake()->image('small.png', 900, 200),
            UploadedFile::fake()->image('tall.png', 1200, 900),
            UploadedFile::fake()->image('heavy.png', 1200, 300)->size(5200),
        ] as $picture) {
            $page->set('picture', $picture)->call('save')->assertHasErrors('picture');
        }

        $page->set('picture', UploadedFile::fake()->image('b.png', 1200, 300));

        foreach (['javascript:alert(1)', 'http://example.com'] as $link) {
            $page->set('link', $link)->call('save')->assertHasErrors('link');
        }

        $this->assertDatabaseEmpty('banners');
        $this->assertSame([], $this->files());
    }

    public function test_nobody_else_manages_banners(): void
    {
        $banner = $this->banner('Alpha');

        foreach ([$this->learner, $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user] as $user) {
            $this->actingAs($user)->get(route('platform.banners'))->assertNotFound();
            Livewire::test('pages::platform.banners')->assertNotFound();
            $this->assertThrows(fn () => app(ManageBanner::class)->delete($banner, $user), AuthorizationException::class);
            $this->app['session']->flush();
        }

        $this->assertNotNull($banner->fresh());
    }

    public function test_the_first_banner_does_not_come_back_after_it_is_deleted(): void
    {
        $this->seed(BannerSeeder::class);
        $this->seed(BannerSeeder::class);
        app(ManageBanner::class)->delete(Banner::query()->sole(), $this->admin);
        $this->seed(BannerSeeder::class);

        $this->assertDatabaseCount('banners', 1);
        $this->assertSame(0, Banner::query()->count());
    }
}
