<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends a user's other sign-ins after a password change. The `auth.session`
 * middleware already rejects sessions whose stored password hash is stale; this
 * also kills "remember me" cookies and, with the database session driver,
 * deletes the session rows outright so nothing lingers.
 */
class UserSessions
{
    public function endFor(User $user, ?string $exceptSessionId = null): void
    {
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();

        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
