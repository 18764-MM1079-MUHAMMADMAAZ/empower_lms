<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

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
        // Lazy loading, unknown attributes and silently dropped fields are errors while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Training records must survive a mistyped migrate:fresh or db:wipe.
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }
}
