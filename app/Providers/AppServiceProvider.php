<?php

namespace App\Providers;

use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Discord\DiscordExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        View::composer('app', fn ($view) => $view->with('site', $this->app->make(Settings::class)->public()));

        Event::listen(SocialiteWasCalled::class, [DiscordExtendSocialite::class, 'handle']);

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);

        // Generous for people, far too slow for guessing share links.
        RateLimiter::for('shares', fn (Request $request) => Limit::perMinute(90)->by($request->ip()));

        // Invoice pages show client details, so their references must not be guessable at speed.
        RateLimiter::for('invoices', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        // Every IPN costs a call to PayPal to verify it. PayPal retries anything that is turned away.
        RateLimiter::for('ipn', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // File requests take uploads from the public: plenty for one person sending large files, not enough to hammer the disk.
        RateLimiter::for('upload-chunks', fn (Request $request) => Limit::perMinute(600)->by($request->ip()));
        RateLimiter::for('upload-files', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('public-forms', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
