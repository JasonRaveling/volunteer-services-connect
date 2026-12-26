<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\CongregationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EditLockController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicOverseerController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShareLinkController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VolunteerController;
use Illuminate\Support\Facades\Route;

// Public registration is disabled; users are created via User Management (later phase).
Auth::routes(['register' => false]);

// laravel/ui's auth controllers redirect to /home after login; send that to the dashboard.
Route::redirect('/home', '/');

// Public, read-only overseer share pages (token-gated, no login).
Route::get('o/{token}', [PublicOverseerController::class, 'show'])->name('share.show');
Route::post('o/{token}', [PublicOverseerController::class, 'unlock'])->middleware('throttle:10,1')->name('share.unlock');

Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // The idle sign-out timer's "Stay signed in" (T-112, resources/js/idle-logout.js).
    Route::post('session/keep-alive', [SessionController::class, 'keepAlive'])->name('session.keep-alive');

    Route::get('templates', [TemplateController::class, 'edit'])->name('templates.edit');
    Route::put('templates', [TemplateController::class, 'update'])->name('templates.update');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::resource('volunteers', VolunteerController::class)->except('show');
    Route::resource('congregations', CongregationController::class);
    Route::resource('departments', DepartmentController::class);

    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');

    // "Contacted on" saves from the Emails page (T-086): append-only, any signed-in user.
    Route::post('congregations/{congregation}/contacts', [ContactController::class, 'storeForCongregation'])
        ->middleware('throttle:contacts')->name('congregations.contacts.store');
    Route::post('departments/{department}/contacts', [ContactController::class, 'storeForDepartment'])
        ->middleware('throttle:contacts')->name('departments.contacts.store');

    // Department share-link management (any manager).
    Route::post('departments/{department}/share', [ShareLinkController::class, 'store'])->name('departments.share.store');
    Route::put('departments/{department}/share', [ShareLinkController::class, 'update'])->name('departments.share.update');
    Route::delete('departments/{department}/share', [ShareLinkController::class, 'destroy'])->name('departments.share.destroy');
    Route::put('departments/{department}/share/expiry', [ShareLinkController::class, 'updateExpiry'])->name('departments.share.expiry');

    // Administrator-only sections.
    Route::middleware('can:admin')->group(function () {
        Route::resource('users', UserController::class)->except('show');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    // Shared concurrent-edit lock endpoints for each editable resource (PLAN §6a).
    foreach (['volunteer', 'congregation', 'department'] as $param) {
        $resource = $param.'s';
        $base = $resource.'/{'.$param.'}/lock';
        Route::get($base, [EditLockController::class, 'show'])->name($resource.'.lock.show');
        Route::post($base.'/heartbeat', [EditLockController::class, 'heartbeat'])->name($resource.'.lock.heartbeat');
        Route::delete($base, [EditLockController::class, 'destroy'])->name($resource.'.lock.destroy');
    }
});
