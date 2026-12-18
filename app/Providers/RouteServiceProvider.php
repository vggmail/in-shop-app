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
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/cp/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Limits that protect the database and the mail/SMS quota from abuse.
     * A request over the limit gets HTTP 429 (Too Many Requests).
     *
     * Keys include the host because user IDs repeat across cafes (user 1 of
     * cafe A is not user 1 of cafe B). Customers of one cafe often share the
     * cafe Wi-Fi, i.e. one IP, so per-IP limits on the storefront are generous
     * and the tight limits are per session or per phone/email.
     *
     * Needs a shared cache: CACHE_DRIVER=file (or database/redis), not array.
     */
    private function configureRateLimiting(): void
    {
        // Signup OTP mail: per e-mail and per IP
        RateLimiter::for('signup-otp', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(3)->by('signup-otp-email:'.$email),
                Limit::perHour(10)->by('signup-otp-email-h:'.$email),
                Limit::perHour(30)->by('signup-otp-ip:'.$request->ip()),
            ];
        });

        // Guessing the 6-digit OTP
        RateLimiter::for('signup-verify', function (Request $request) {
            return [
                Limit::perMinute(5)->by('signup-verify:'.strtolower((string) $request->input('email')).'|'.$request->ip()),
                Limit::perHour(30)->by('signup-verify-ip:'.$request->ip()),
            ];
        });

        // Every signup creates a whole database: keep it rare
        RateLimiter::for('signup-register', function (Request $request) {
            return [
                Limit::perMinute(2)->by('signup-register:'.$request->ip()),
                Limit::perHour(5)->by('signup-register-h:'.$request->ip()),
            ];
        });

        // Storefront order placing: per customer session, plus a wide cap per IP (shared cafe Wi-Fi)
        RateLimiter::for('storefront-orders', function (Request $request) {
            return [
                Limit::perMinute(6)->by('order-session:'.$request->getHost().'|'.$request->session()->getId()),
                Limit::perMinute(60)->by('order-ip:'.$request->getHost().'|'.$request->ip()),
            ];
        });

        // A customer following an order (polled every 3-5 seconds); also slows down guessing order numbers
        RateLimiter::for('customer-order', function (Request $request) {
            return [
                Limit::perMinute(60)->by('my-order:'.$request->getHost().'|'.$request->session()->getId()),
                Limit::perMinute(600)->by('my-order-ip:'.$request->getHost().'|'.$request->ip()),
            ];
        });

        // Customer phone/PIN/OTP endpoints (the controller also limits per phone number)
        RateLimiter::for('customer-auth', function (Request $request) {
            return Limit::perMinute(30)->by('customer-auth:'.$request->getHost().'|'.$request->ip());
        });

        // Staff panel (POS, KDS polling every few seconds included)
        RateLimiter::for('panel', function (Request $request) {
            return Limit::perMinute(600)->by('panel:'.$request->getHost().'|'.($request->user()?->id ?: $request->ip()));
        });

        // Super Admin creating cafes
        RateLimiter::for('provisioning', function (Request $request) {
            return Limit::perMinute(5)->by('provisioning:'.($request->user()?->id ?: $request->ip()));
        });
    }
}
