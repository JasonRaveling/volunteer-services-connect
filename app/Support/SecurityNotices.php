<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\SignInSecurityChanged;
use Throwable;

/**
 * Sends sign-in security notices (Q-007). A broken mailer must never undo or
 * block the security change itself, so failures are reported, not thrown.
 */
class SecurityNotices
{
    public function send(User $user, string $event): void
    {
        if (! config('ivs.two_factor.notify', true)) {
            return;
        }

        try {
            $user->notify(new SignInSecurityChanged($event));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
