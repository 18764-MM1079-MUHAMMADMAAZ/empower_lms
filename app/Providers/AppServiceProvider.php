<?php

namespace App\Providers;

use App\Modules\Companies\Http\EnsureCompanyContext;
use App\Modules\Identity\Http\EnsureUserIsActive;
use App\Modules\Roles\Http\EnsurePlatformAdmin;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;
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
        // Without this the LMS behind a load balancer sees its address for everyone, and http instead of https.
        if (config('app.trusted_proxies') !== []) {
            TrustProxies::at(config('app.trusted_proxies'));
        }

        // Livewire repeats these for every action, not only when the page opens.
        Livewire::addPersistentMiddleware([EnsureUserIsActive::class, EnsureCompanyContext::class, EnsurePlatformAdmin::class]);

        // Lazy loading, unknown attributes and silently dropped fields are errors while developing.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Practice names come from outside: in an email they must stay text and never become a link.
        Markdown::withSecuredEncoding();

        // A stored moment as people read it. Also for CarbonImmutable: both share their macros.
        Carbon::macro('local', fn (): CarbonImmutable => $this->toImmutable()->setTimezone(LocalTime::zone()));

        // Error pages are also shown before the session is open. The layout holds a form, which asks for the errors.
        View::share('errors', new ViewErrorBag);

        $this->limitRequests();

        // Training records must survive a mistyped migrate:fresh or db:wipe.
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }

    /** Whole practices share one address, so the limits by address are wide and each page has its own. */
    private function limitRequests(): void
    {
        foreach (['sign-in' => 120, 'invitation' => 60, 'certificate-check' => 60] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($perMinute)->by($name.':'.$request->ip()));
        }

        RateLimiter::for('uploads', fn (Request $request): array => [
            Limit::perMinute(30)->by('uploads-minute:'.$request->user()?->id),
            Limit::perDay(300)->by('uploads-day:'.$request->user()?->id),
        ]);
    }
}
