<?php

namespace App\Providers;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use App\Company\CompanyContext;
use Laravel\Sanctum\Sanctum;
use App\Models\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(
            CompanyContext::class,
            fn() => new CompanyContext()
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        RateLimiter::for('login', function ($request) {
            return Limit::perMinute(5)
                ->by(
                    $request->string('email')->lower() . '|' . $request->ip()
                );
        });

        RateLimiter::for('location-submit', function ($request) {
            return Limit::perMinute(60)
                ->by($request->user()->id . '|' . $request->ip());
        });

        RateLimiter::for('location-sync', function ($request) {
            return Limit::perMinute(30)
                ->by($request->user()->id . '|' . $request->ip());
        });
    }
}
