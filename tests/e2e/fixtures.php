<?php

// Extra data for the Playwright suite, run by tests/e2e/server.mjs (through tinker) on the
// throwaway database after DemoDataSeeder. Returns what the specs need to reach every page;
// server.mjs writes it to fixtures.json next to the temp database.

use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\TwoFactor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

// Enough rows for two pages of volunteers, plus a name with an apostrophe.
Volunteer::factory()->count(30)->create();
Volunteer::factory()->create(['first_name' => 'Sean', 'last_name' => "O'Brien"]);

// A user with an authenticator app, recovery codes and one security key, for the challenge,
// the key pages and the admin's "reset two-factor" page. The key row is enough to render
// those pages; signing with it would need a real (or virtual) authenticator.
$secret = (new Google2FA)->generateSecretKey();
$twoFactorUser = User::factory()->create([
    'name' => 'Tamsin Twofactor',
    'email' => 'twofa@example.com',
    'password' => Hash::make('demo-2fa-password'),
]);
$twoFactorUser->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
$recoveryCodes = app(TwoFactor::class)->regenerateRecoveryCodes($twoFactorUser);
$key = $twoFactorUser->passkeys()->create([
    'name' => 'Desk key',
    'credential_id' => Str::random(32),
    'credential' => ['note' => 'placeholder for page rendering only'],
]);

// Users without two-factor sign-in who walk through the app setup (one per theme run).
$setupUsers = [];
foreach (['light', 'dark'] as $theme) {
    $setupUsers[$theme] = ['email' => "setup-{$theme}@example.com", 'password' => 'demo-setup-password'];
    User::factory()->create(['name' => "Setup {$theme}", 'email' => "setup-{$theme}@example.com", 'password' => Hash::make('demo-setup-password')]);
}

// A user without two-factor sign-in who adds a real (virtual-authenticator) key (T-077).
User::factory()->create(['name' => 'Kim Keyholder', 'email' => 'key-user@example.com', 'password' => Hash::make('demo-key-password')]);

// Default two-factor method (T-117): app + key with the key as default (the challenge
// auto-starts the key step), and app + key with no default (chooses one on the profile).
$defaultUsers = [];
foreach (['keyDefault' => 'key', 'chooser' => null] as $handle => $default) {
    $defaultSecret = (new Google2FA)->generateSecretKey();
    $defaultUser = User::factory()->create([
        'name' => "Default {$handle}",
        'email' => strtolower($handle).'@example.com',
        'password' => Hash::make('demo-default-password'),
    ]);
    $defaultUser->forceFill(['two_factor_secret' => $defaultSecret, 'two_factor_confirmed_at' => now(), 'two_factor_default' => $default])->save();
    app(TwoFactor::class)->regenerateRecoveryCodes($defaultUser);
    $defaultUser->passkeys()->create(['name' => 'Desk key', 'credential_id' => Str::random(32), 'credential' => ['note' => 'placeholder']]);
    $defaultUsers[$handle] = ['email' => $defaultUser->email, 'password' => 'demo-default-password', 'secret' => $defaultSecret];
}

// A share link whose expiry date has passed.
$expired = Department::factory()->create([
    'name' => 'Expired Share Dept',
    'share_token' => Str::random(48),
    'share_token_created_at' => now()->subMonth(),
    'share_expires_on' => now()->subDays(2)->toDateString(),
]);
$expired->overseers()->create(['name' => 'Bro Expired']);

$open = Department::whereNotNull('share_token')->whereNull('share_passphrase_hash')->first();
$locked = Department::whereNotNull('share_passphrase_hash')->first();
$admin = User::where('email', 'admin@example.com')->first();

return [
    'resetToken' => Password::broker()->createToken($admin),
    'share' => [
        'open' => $open->share_token,
        'locked' => $locked->share_token,
        'lockedDepartmentId' => $locked->id,
        'passphrase' => 'open sesame', // DemoDataSeeder::SHARE_PASSPHRASE
        'expired' => $expired->share_token,
    ],
    'twoFactor' => [
        'id' => $twoFactorUser->id,
        'email' => 'twofa@example.com',
        'password' => 'demo-2fa-password',
        'secret' => $secret,
        'recoveryCodes' => $recoveryCodes,
        'keyId' => $key->id,
    ],
    'setupUsers' => $setupUsers,
    'keyUser' => ['email' => 'key-user@example.com', 'password' => 'demo-key-password'],
    'defaultMethod' => $defaultUsers,
];
