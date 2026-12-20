<?php

namespace App\Providers;

use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Security keys are a second factor only (T-019/T-026): no passkey login,
        // confirm or management routes from laravel/passkeys. Ours are in routes/two-factor.php.
        Passkeys::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production is HTTPS-only (DEPLOYMENT.md): generate https:// links even if a
        // proxy in front of PHP speaks plain HTTP, so reset links and redirects stay secure.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Absolute URLs (reset links, share links, notice emails, redirects) are built on
        // APP_URL, never on the request's Host header, which a client can forge (T-079).
        // Local dev and tests keep the request's host (php artisan serve, e2e ports).
        if (! $this->app->environment('local', 'testing') && filled(config('app.url'))) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
        }

        // Only administrators may manage users (and, later, the settings page).
        Gate::define('admin', fn (User $user) => $user->is_admin);

        // Explicit bindings so the generic EditLockController (whose actions are not
        // type-hinted per entity) still receives model instances on the lock routes.
        Route::model('volunteer', Volunteer::class);
        Route::model('congregation', Congregation::class);
        Route::model('department', Department::class);

        // Two-factor sign-in routes live in their own file (T-018).
        Route::middleware('web')->group(base_path('routes/two-factor.php'));

        // 2FA policy (ivs.two_factor.required, default 'admins'); does nothing while it's 'off' (T-020).
        // (Through the HTTP kernel, which keeps the router in sync; bootstrap/app.php is left alone.)
        $this->app->make(HttpKernel::class)->appendMiddlewareToGroup('web', EnsureTwoFactorEnabled::class);

        // One product name (A-29, T-062): config ivs.tool_name ("VS Connect") also becomes
        // app.name (used by Laravel's mail layout and reset emails) and the mail From name,
        // unless MAIL_FROM_NAME was set to something other than APP_NAME.
        $toolName = (string) config('ivs.tool_name');
        if (config('mail.from.name') === config('app.name')) {
            config(['mail.from.name' => $toolName]);
        }
        config(['app.name' => $toolName]);

        // The product name on every page (navbar, title, footer, About).
        View::composer(['layouts.app', 'layouts.public'], function ($view) use ($toolName) {
            $view->with('toolName', $toolName);
        });
    }
}
