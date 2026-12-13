<?php

namespace App\Providers;

use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Pagination\Paginator;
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
        Paginator::useBootstrapFive();

        // Production is HTTPS-only (DEPLOYMENT.md): generate https:// links even if a
        // proxy in front of PHP speaks plain HTTP, so reset links and redirects stay secure.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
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

        // Optional 2FA policy (ivs.two_factor.required); does nothing while it's 'off' (T-020).
        // (Through the HTTP kernel, which keeps the router in sync; bootstrap/app.php is left alone.)
        $this->app->make(HttpKernel::class)->appendMiddlewareToGroup('web', EnsureTwoFactorEnabled::class);

        // One product name (A-29): the Settings tool name also becomes app.name (used by
        // Laravel's mail layout and reset emails) and the mail From name, unless
        // MAIL_FROM_NAME was set to something other than APP_NAME.
        $toolName = Setting::toolName();
        if (config('mail.from.name') === config('app.name')) {
            config(['mail.from.name' => $toolName]);
        }
        config(['app.name' => $toolName]);

        // Make the configurable tool name available on every page (navbar, title, footer).
        View::composer(['layouts.app', 'layouts.public'], function ($view) {
            $view->with('toolName', Setting::toolName());
        });
    }
}
