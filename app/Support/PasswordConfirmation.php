<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/**
 * Same rule as Laravel's password.confirm middleware, for POST/DELETE actions that
 * mustn't sit behind it: after confirming, intended() can only replay a GET, so the
 * action would be dropped silently (T-018 review). Those actions redirect to their
 * GET confirmation page instead, which is behind password.confirm.
 */
class PasswordConfirmation
{
    public static function isFresh(Request $request): bool
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        return Date::now()->unix() - $confirmedAt <= (int) config('auth.password_timeout', 10800);
    }
}
