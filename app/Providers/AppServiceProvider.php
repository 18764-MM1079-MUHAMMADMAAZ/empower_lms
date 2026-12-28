<?php

namespace App\Providers;

use App\Modules\Companies\Http\EnsureCompanyContext;
use App\Modules\Identity\Http\EnsureUserIsActive;
use App\Modules\Roles\Http\EnsurePlatformAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Livewire repeats these for every action, not only when the page opens.
        Livewire::addPersistentMiddleware([EnsureUserIsActive::class, EnsureCompanyContext::class, EnsurePlatformAdmin::class]);

        // Lazy loading, unknown attributes and silently dropped fields are errors while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Practice names come from outside: in an email they must stay text and never become a link.
        Markdown::withSecuredEncoding();

        // Training records must survive a mistyped migrate:fresh or db:wipe.
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }
}
