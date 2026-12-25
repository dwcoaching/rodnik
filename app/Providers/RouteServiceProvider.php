<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::prefix('api/v1')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api/v1.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(600)->by(optional($request->user())->id ?: $request->ip());
        });

        RateLimiter::for('tracks-upload', function (Request $request) {
            // The API route is public, so a bearer token has to be read explicitly.
            $user = $request->user() ?? $request->user('sanctum');
            if ($user !== null) {
                return Limit::perMinute(30)->by('user:'.$user->id);
            }

            return [
                Limit::perMinute(30)->by('guest:'.$request->ip()),
                Limit::perDay(100)->by('guest-day:'.$request->ip()),
            ];
        });

        // Three accounts per hour per IP; failed attempts (typos, taken emails) only count
        // towards the looser per-minute limit so people aren't locked out for an hour.
        RateLimiter::for('api-register', function (Request $request) {
            return [
                Limit::perHour(3)->by('api-register:'.$request->ip())
                    ->after(fn ($response): bool => $response->getStatusCode() === 201),
                Limit::perMinute(10)->by('api-register-attempts:'.$request->ip()),
            ];
        });

        RateLimiter::for('api-forgot-password', function (Request $request) {
            // Runs before validation, so the email can still be anything.
            $email = is_string($request->input('email')) ? Str::lower(Str::transliterate($request->input('email'))) : '';

            return [
                Limit::perMinute(5)->by('api-forgot-password:'.$email.'|'.$request->ip()),
                Limit::perHour(30)->by('api-forgot-password-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('api-springs', function (Request $request) {
            return Limit::perHour(30)->by('api-springs:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('api-reports', function (Request $request) {
            return Limit::perHour(30)->by('api-reports:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('api-token', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->string('email')->transliterate()).'|'.$request->ip(),
            );
        });
    }
}
