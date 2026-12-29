<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * This namespace is applied to your controller routes.
     *
     * In addition, it is set as the URL generator's root namespace.
     *
     * @var string
     */
    protected $namespace = 'App\Http\Controllers';

    /**
     * The path to the "home" route for your application.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The path to the "App_Home" route for your application.
     *
     * @var string
     */
    public const APP_HOME = '/dashboard';

    /**
     * The path to the "App_Login" route for your application.
     *
     * @var string
     */
    public const APP_LOGIN = '/dashboard/signin';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        // forgot/reset password: its own counter (the api group's limiter must not double-count), 5 tries a minute per IP
        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(5)->by('pwreset|' . $request->ip());
        });

        // password guesses: per address and per account
        RateLimiter::for('account-deletion', function (Request $request) {
            $who = $request->user()?->id ?: strtolower(trim((string) $request->input('email')));
            return [
                Limit::perMinute(5)->by('accdel|ip|' . $request->ip()),
                Limit::perHour(10)->by('accdel|who|' . $who),
            ];
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            $this->mapApiRoutes();
            $this->mapDashboardRoutes();
            $this->mapWebRoutes();
        });
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */
    protected function mapWebRoutes()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiRoutes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/api.php'));
    }

    /**
     * Define the "dashboard" routes for the application.
     *
     * These routes serve the Vue single-page app and its API calls.
     *
     * @return void
     */
    protected function mapDashboardRoutes()
    {
        Route::prefix('dashboard')
            ->middleware('api')
            ->namespace($this->namespace)
            ->group(base_path('routes/dashboard.php'));
    }
}