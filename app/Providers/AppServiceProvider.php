<?php

namespace App\Providers;

use App\Content\LessonRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The lesson series is read-only, version-controlled content; one
        // instance per request is enough, so cache it as a singleton.
        $this->app->singleton(
            LessonRepository::class,
            fn () => new LessonRepository(resource_path('content/lessons/azerbaijani'))
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('contact', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('contact-captcha', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->input('login').'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('sitemap', function (Request $request): Limit {
            return Limit::perMinute(5)->by('sitemap:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('password-email', function (Request $request): array {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('password:'.$email.'|'.$request->ip()),
                Limit::perMinute(10)->by('password-ip:'.$request->ip()),
            ];
        });
    }
}
