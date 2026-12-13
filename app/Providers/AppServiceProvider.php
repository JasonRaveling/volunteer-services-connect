<?php

namespace App\Providers;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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

        // Make the configurable tool name available on every page (navbar + tab title).
        View::composer(['layouts.app', 'layouts.public'], function ($view) {
            $view->with('toolName', rescue(
                fn () => Setting::get('tool_name', config('ivs.default_settings.tool_name')),
                config('ivs.default_settings.tool_name'),
                report: false,
            ));
        });
    }
}
