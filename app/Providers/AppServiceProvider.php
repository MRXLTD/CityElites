<?php

namespace App\Providers;

use App\Domain\Billing\FakeStripe;
use App\Domain\Billing\Stripe;
use App\Domain\Collaboration\BasicTierResolver;
use App\Domain\Collaboration\CollaborationTransitioned;
use App\Domain\Collaboration\Listeners\NotifyParties;
use App\Domain\Collaboration\TierResolver;
use App\Domain\Ops\EmailCount;
use App\Domain\Ops\JobRuns;
use App\Models\PushSubscription;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TierResolver::class, BasicTierResolver::class);
        // What a form says about a field goes through the admin's texts as well.
        $this->app->extend('translator', function ($original, $app) {
            $words = new \App\Domain\Words\FormWords($app['translation.loader'], $app->getLocale());
            $words->setFallback($app->getFallbackLocale());

            return $words;
        });
        // The sandbox pays with an account that isn't there.
        $this->app->singleton(Stripe::class, fn () => config('services.stripe.fake') ? new FakeStripe : new Stripe);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // docs/openapi.json names neither the product nor its domain, so the
        // export is identical on every machine (GitHub CI has no .env).
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
            $openApi->info->title = 'API';
            $openApi->servers = [new Server('/api/v1')];
        });

        // What the admin's Health page looks at.
        JobRuns::watch();
        EmailCount::watch();

        // Logging out stops push to THIS device for that account (the
        // endpoint is remembered in the session). Logout fires before the
        // session is invalidated.
        Event::listen(CollaborationTransitioned::class, NotifyParties::class);

        Event::listen(Logout::class, function (Logout $event) {
            $endpoint = request()->hasSession() ? request()->session()->get('push_endpoint') : null;

            if ($endpoint && $event->user) {
                PushSubscription::where('user_id', $event->user->getAuthIdentifier())
                    ->where('endpoint', $endpoint)
                    ->delete();
            }
        });

        // Applied per-route in routes/web.php as `throttle:<name>`. Keyed
        // by user id (every one of these routes is behind `auth`), falling
        // back to IP. A 429 comes back as JSON {message} for fetch()
        // callers, which every caller already surfaces via AppToast.

        // Anything that sends an email code (an email change) — each code allows 5 guesses, so an unthrottled
        // resend was both unlimited guessing and an email-spam vector.
        RateLimiter::for('email-code', fn (Request $request) => [
            Limit::perMinute(2)->by('email-code-m:'.($request->user()?->id ?? $request->ip())),
            Limit::perHour(10)->by('email-code-h:'.($request->user()?->id ?? $request->ip())),
        ]);

        // LocationIQ is a metered third-party API (the influencer city
        // search is local GeoNames and deliberately unthrottled).
        // Membership requests: five an hour per address, so the form cannot be used to spam.
        // Login codes per address asking (each member also has their own
        // limits in LoginCodes: one per 30 s, ten per hour).
        RateLimiter::for('login-code', fn (Request $request) => [
            Limit::perMinute(5)->by('login-code-m:'.$request->ip()),
            Limit::perHour(30)->by('login-code-h:'.$request->ip()),
        ]);
        // The login's first step. It says whether somebody without a password belongs to an address, so few tries.
        RateLimiter::for('login-start', fn (Request $request) => [
            Limit::perMinute(10)->by('login-start-m:'.$request->ip()),
            Limit::perHour(60)->by('login-start-h:'.$request->ip()),
        ]);
        RateLimiter::for('join', fn (Request $request) => Limit::perHour(10)->by('join:'.$request->ip()));
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)->by('contact:'.$request->ip()));
        RateLimiter::for('translate', fn (Request $request) => Limit::perMinute(120)->by('translate:'.$request->user()?->id));
        RateLimiter::for('geocode', fn (Request $request) => Limit::perMinute(40)->by('geocode:'.($request->user()?->id ?? $request->ip())));
    }
}
