<?php

namespace Tests\Feature;

use App\Modules\Companies\Services\PortalNavigation;
use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

class InterfaceTest extends TestCase
{
    use InteractsWithViews;

    public function test_start_page_sends_people_to_the_marketplace_to_sign_in(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('sign in to Empower Marketplace')
            ->assertDontSee('type="password"', false);
    }

    public function test_component_page_is_not_available_outside_local_development(): void
    {
        $this->get('/dev/ui')->assertNotFound();
    }

    public function test_every_shared_component_renders(): void
    {
        $this->app['router']->view('/dev/ui', 'dev.ui')->name('dev.ui');
        $this->app['router']->getRoutes()->refreshNameLookups();

        $this->withViewErrors([])
            ->view('dev.ui')
            ->assertSee('aria-current="page"', false)
            ->assertSee('Suspend this member?');
    }

    public function test_field_without_an_error_links_its_hint_and_required_state_to_the_control(): void
    {
        $this->withViewErrors([])
            ->blade('<x-ui.field name="email" label="Email" hint="Work address" required><x-ui.input name="email" type="email" /></x-ui.field>')
            ->assertSee('type="email"', false)
            ->assertSee('aria-describedby="email-hint"', false)
            ->assertSee(' required', false)
            ->assertDontSee('aria-invalid="', false);
    }

    public function test_a_field_in_a_card_with_an_id_keeps_its_own(): void
    {
        $this->withViewErrors([])
            ->blade('<x-ui.card id="details" title="Details"><x-ui.field name="title" label="Title"><x-ui.input name="title" /></x-ui.field><x-ui.field name="name" control-id="team-name" label="Name"><x-ui.input name="name" /></x-ui.field></x-ui.card>')
            ->assertSeeInOrder(['for="title"', '<input id="title"', 'id="title-error"', 'for="team-name"', '<input id="team-name"', 'id="team-name-error"'], false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function controls(): array
    {
        return ['input' => ['input'], 'select' => ['select'], 'textarea' => ['textarea']];
    }

    #[DataProvider('controls')]
    public function test_field_with_an_error_marks_the_control_and_shows_the_message(string $control): void
    {
        $this->withViewErrors(['email' => 'Enter an email address.'])
            ->blade("<x-ui.field name=\"email\" label=\"Email\"><x-ui.{$control} name=\"email\"></x-ui.{$control}></x-ui.field>")
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('Enter an email address.');
    }

    public function test_the_browsers_own_dialogs_are_not_used(): void
    {
        $this->withoutVite()->get(route('login'))->assertSee('id="ask-title"', false);

        foreach (File::allFiles(resource_path()) as $file) {
            // wire:confirm="..." is ours too: resources/js/ask.js answers it.
            $this->assertDoesNotMatchRegularExpression('/(?<![\w>:.-])(window\.)?(confirm|prompt|alert)\((?!\))(?!StartProvisioning)/', $file->getContents(), $file->getFilename());
        }
    }

    public function test_every_page_outside_the_menu_has_a_way_back(): void
    {
        $belongings = (new ReflectionClass(PortalNavigation::class))->getConstant('BELONGS_TO');
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $page = $route->getAction('livewire_component');

            if (isset($belongings[$route->getName()]) && is_string($page)) {
                $view = preg_replace('/([^.]+)$/', '⚡$1', str_replace('pages::', 'pages.', $page));
                $this->assertMatchesRegularExpression('/:back(-url)?="[^"]*route\(/', File::get(resource_path('views/'.str_replace('.', '/', $view).'.blade.php')), $page);
                $checked++;
            }
        }

        $this->assertGreaterThan(15, $checked);
    }

    public function test_confirmation_runs_the_given_livewire_action(): void
    {
        $this->blade('<x-ui.confirm name="suspend" title="Suspend?" action="suspend" confirm-label="Suspend">Records are kept.</x-ui.confirm>')
            ->assertSee('wire:click="suspend"', false)
            ->assertSee('aria-labelledby="suspend-title"', false)
            ->assertSee('Records are kept.');
    }

    /** In the browser such a field shows Livewire's own function instead of its value, and no other test notices. */
    public function test_no_livewire_field_has_a_name_that_livewire_keeps_for_itself(): void
    {
        $script = file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.js'));
        $this->assertSame(1, preg_match('/var aliases = \{(.+?)\};/s', $script, $aliases));
        preg_match_all('/"(\w+)": "\$\1"/', $aliases[1], $reserved);
        $this->assertContains('effect', $reserved[1]);
        $checked = 0;

        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all('/public (?:\??\w+ )?\$(\w+)/', $view->getContents(), $fields);
            $checked += count($fields[1]);
            $this->assertSame([], array_values(array_intersect($fields[1], $reserved[1])), $view->getFilename());
        }

        $this->assertGreaterThan(20, $checked);
    }
}
