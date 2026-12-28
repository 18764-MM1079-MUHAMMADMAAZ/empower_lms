<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use PHPUnit\Framework\Attributes\DataProvider;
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
            ->assertDontSee('aria-invalid', false);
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

    public function test_confirmation_runs_the_given_livewire_action(): void
    {
        $this->blade('<x-ui.confirm name="suspend" title="Suspend?" action="suspend" confirm-label="Suspend">Records are kept.</x-ui.confirm>')
            ->assertSee('wire:click="suspend"', false)
            ->assertSee('aria-labelledby="suspend-title"', false)
            ->assertSee('Records are kept.');
    }
}
