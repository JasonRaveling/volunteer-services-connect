<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * The "password OK, second factor still needed" state. The user is NOT signed in
 * while this exists; "remember me" is only applied once the challenge passes.
 */
class PendingTwoFactorLogin
{
    /** T-011 A2: a pending sign-in lasts 15 minutes. */
    public const LIFETIME_SECONDS = 900;

    /** After this many wrong codes in one pending sign-in, start again from the password. */
    public const MAX_FAILURES = 10;

    private const KEY = 'two_factor.pending';

    private function session(): Session
    {
        return app('session.store');
    }

    public function start(User $user, bool $remember): void
    {
        $this->session()->migrate(true);
        $this->session()->put(self::KEY, [
            'id' => $user->getKey(),
            'remember' => $remember,
            'started_at' => now()->getTimestamp(),
            'failures' => 0,
        ]);
    }

    public function exists(): bool
    {
        return $this->session()->has(self::KEY);
    }

    public function expired(): bool
    {
        $startedAt = (int) $this->session()->get(self::KEY.'.started_at', 0);

        return now()->getTimestamp() - $startedAt > self::LIFETIME_SECONDS;
    }

    public function user(): ?User
    {
        $id = $this->session()->get(self::KEY.'.id');

        return $id ? User::find($id) : null;
    }

    public function remember(): bool
    {
        return (bool) $this->session()->get(self::KEY.'.remember', false);
    }

    /** Count a wrong code; returns the total for this pending sign-in. */
    public function recordFailure(): int
    {
        $failures = (int) $this->session()->get(self::KEY.'.failures', 0) + 1;
        $this->session()->put(self::KEY.'.failures', $failures);

        return $failures;
    }

    public function clear(): void
    {
        $this->session()->forget(self::KEY);
    }
}
