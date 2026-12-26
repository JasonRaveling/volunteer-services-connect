<?php

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\SecurityKeyController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserTwoFactorController;
use Illuminate\Support\Facades\Route;

/*
| Two-factor sign-in (T-018). Loaded with the `web` middleware group from
| AppServiceProvider, so it stays separate from routes/web.php.
*/

// Second step of sign-in: only meaningful with a pending sign-in (see PendingTwoFactorLogin).
Route::middleware('guest')->group(function () {
    Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->name('two-factor.verify');
    Route::post('two-factor-challenge/key-options', [TwoFactorChallengeController::class, 'keyOptions'])->name('two-factor.key-options');
    Route::post('two-factor-challenge/cancel', [TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');
});

Route::middleware('auth')->group(function () {
    Route::middleware('password.confirm')->group(function () {
        Route::get('profile/two-factor/setup', [TwoFactorController::class, 'setup'])->name('profile.two-factor.setup');
        Route::get('profile/two-factor/qr-code', [TwoFactorController::class, 'qrCode'])->name('profile.two-factor.qr-code');
        Route::get('profile/two-factor/recovery-codes/new', [TwoFactorController::class, 'confirmRegenerate'])->name('profile.two-factor.regenerate.confirm');
        Route::get('profile/two-factor/disable', [TwoFactorController::class, 'confirmDisable'])->name('profile.two-factor.disable');
        Route::delete('profile/two-factor', [TwoFactorController::class, 'disable'])->name('profile.two-factor.destroy');
        Route::delete('profile/two-factor/app', [TwoFactorController::class, 'removeApp'])->name('profile.two-factor.app.destroy');

        // Security keys and passkeys (T-019).
        Route::get('profile/two-factor/keys/create', [SecurityKeyController::class, 'create'])->name('profile.two-factor.keys.create');
        Route::post('profile/two-factor/keys/options', [SecurityKeyController::class, 'creationOptions'])->name('profile.two-factor.keys.options');
        Route::post('profile/two-factor/keys', [SecurityKeyController::class, 'store'])->name('profile.two-factor.keys.store');
        Route::get('profile/two-factor/keys/{credential}/edit', [SecurityKeyController::class, 'edit'])->name('profile.two-factor.keys.edit');
        Route::patch('profile/two-factor/keys/{credential}', [SecurityKeyController::class, 'update'])->name('profile.two-factor.keys.update');
        Route::delete('profile/two-factor/keys/{credential}', [SecurityKeyController::class, 'destroy'])->name('profile.two-factor.keys.destroy');
    });

    // Signing a fresh challenge with a key already proves possession; no password step needed.
    Route::post('profile/two-factor/keys/assertion-options', [SecurityKeyController::class, 'assertionOptions'])->name('profile.two-factor.keys.assertion-options');

    // "Set up two-factor sign-in": choose an app or a security key (T-038). Only links;
    // both targets ask for the password themselves.
    Route::get('profile/two-factor', [TwoFactorController::class, 'start'])->name('profile.two-factor.start');
    Route::post('profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('profile.two-factor.confirm');
    Route::post('profile/two-factor/cancel', [TwoFactorController::class, 'cancel'])->name('profile.two-factor.cancel');
    Route::put('profile/two-factor/default', [TwoFactorController::class, 'updateDefault'])->name('profile.two-factor.default.update');
    Route::post('profile/two-factor/prompt/dismiss', [TwoFactorController::class, 'dismissPrompt'])->name('profile.two-factor.prompt.dismiss');
    Route::get('profile/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('profile.two-factor.recovery-codes');
    // Not behind password.confirm (a POST can't be replayed after confirming): the
    // controller sends a stale confirmation to the GET page above instead.
    Route::post('profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerate'])->name('profile.two-factor.regenerate');

    Route::get('users/{user}/two-factor/reset', [UserTwoFactorController::class, 'confirm'])
        ->middleware(['can:admin', 'password.confirm'])
        ->name('users.two-factor.reset');
    Route::delete('users/{user}/two-factor', [UserTwoFactorController::class, 'destroy'])
        ->middleware('can:admin') // stale confirmation → the reset page above (see controller)
        ->name('users.two-factor.destroy');
});
