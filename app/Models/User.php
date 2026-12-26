<?php

namespace App\Models;

use App\Support\TwoFactorPolicy;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LogsActivity, Notifiable, PasskeyAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_step' => 'integer',
            'two_factor_prompt_dismissed_at' => 'datetime',
        ];
    }

    /**
     * The email templates (BOE + overseer) owned by this user.
     */
    public function emailTemplates(): HasMany
    {
        return $this->hasMany(EmailTemplate::class);
    }

    /**
     * Single-use recovery codes for two-factor sign-in (hashed).
     */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(TwoFactorRecoveryCode::class);
    }

    /**
     * Two-factor sign-in is on with a confirmed authenticator app or at least one
     * usable security key (T-011 A5).
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->hasAuthenticatorApp() || $this->hasSecurityKeys();
    }

    /**
     * The method the two-factor challenge asks for first (T-116): the stored choice
     * while that method is still set up, otherwise the app, then a key; null without
     * either. Recovery codes are never a default.
     */
    public function defaultTwoFactorMethod(): ?string
    {
        $hasApp = $this->hasAuthenticatorApp();
        $hasKeys = $this->hasSecurityKeys();

        return match (true) {
            $this->two_factor_default === 'app' && $hasApp => 'app',
            $this->two_factor_default === 'key' && $hasKeys => 'key',
            $hasApp => 'app',
            $hasKeys => 'key',
            default => null,
        };
    }

    public function hasAuthenticatorApp(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    public function hasSecurityKeys(): bool
    {
        return $this->passkeys()->exists();
    }

    /** When two-factor sign-in was first turned on (app confirmed or first key added). */
    public function twoFactorEnabledSince(): ?Carbon
    {
        $firstKey = $this->passkeys()->min('created_at');
        $dates = array_filter([
            $this->hasAuthenticatorApp() ? $this->two_factor_confirmed_at : null,
            $firstKey ? Carbon::parse($firstKey) : null,
        ]);

        return $dates ? min($dates) : null;
    }

    /** Whether the configured policy (TwoFactorPolicy, fails closed) makes 2FA mandatory for this user. */
    public function mustUseTwoFactor(): bool
    {
        return match (TwoFactorPolicy::current()) {
            TwoFactorPolicy::ALL => true,
            TwoFactorPolicy::ADMINS => (bool) $this->is_admin,
            TwoFactorPolicy::OFF => false,
        };
    }

    /**
     * Forced set-up: the policy requires 2FA and none is set up yet, so only the set-up
     * pages are reachable (EnsureTwoFactorEnabled). Views hide links that would bounce.
     */
    public function mustSetUpTwoFactor(): bool
    {
        return $this->mustUseTwoFactor() && ! $this->hasTwoFactorEnabled();
    }

    /** Admins without 2FA see a set-up prompt, unless they chose "Not now" recently. */
    public function shouldSeeTwoFactorPrompt(): bool
    {
        if (! $this->is_admin || $this->hasTwoFactorEnabled()) {
            return false;
        }

        $dismissed = $this->two_factor_prompt_dismissed_at;

        return $dismissed === null
            || $dismissed->lt(now()->subDays((int) config('ivs.two_factor.prompt_snooze_days', 30)));
    }

    public function unusedRecoveryCodeCount(): int
    {
        return $this->recoveryCodes()->whereNull('used_at')->count();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'is_admin']) // never the password
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName) => $eventName);
    }

    /** Label shown in the activity log. */
    public function activityLabel(): string
    {
        return $this->name;
    }
}
