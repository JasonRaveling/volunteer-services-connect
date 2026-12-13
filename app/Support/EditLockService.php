<?php

namespace App\Support;

use App\Models\EditLock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pessimistic, time-leased edit locks (see PLAN §6a). A lock is held by one user
 * for a short TTL and kept alive by a heartbeat while their edit form is open.
 */
class EditLockService
{
    public function __construct(private int $ttlSeconds = 120) {}

    /**
     * Acquire or renew the lock for $user, taking over only if it is free,
     * expired, or already theirs. Returns whichever lock is now in effect
     * (compare its user_id to know whether $user holds it).
     */
    public function acquire(Model $lockable, User $user): EditLock
    {
        try {
            return $this->acquireOnce($lockable, $user);
        } catch (UniqueConstraintViolationException) {
            // F-10: two people opened the form at the same moment. SQLite ignores
            // lockForUpdate, so the second insert hits the unique index: the first
            // one won, so return whichever lock is now in effect.
            return $this->acquireOnce($lockable, $user);
        }
    }

    protected function acquireOnce(Model $lockable, User $user): EditLock
    {
        return DB::transaction(function () use ($lockable, $user) {
            $lock = $this->current($lockable, lockForUpdate: true);
            $now = now();
            $expires = $now->copy()->addSeconds($this->ttlSeconds);

            // Renew our own lock (keep created_at = when we started editing).
            if ($lock && $lock->user_id === $user->id) {
                $lock->update(['expires_at' => $expires]);

                return $lock->loadMissing('user');
            }

            // Free or expired: (re)create fresh so created_at reflects this session.
            if (! $lock || $lock->expires_at->lt($now)) {
                $lock?->delete();

                return EditLock::create([
                    'lockable_type' => $lockable->getMorphClass(),
                    'lockable_id' => $lockable->getKey(),
                    'user_id' => $user->id,
                    'expires_at' => $expires,
                ])->loadMissing('user');
            }

            // Held by someone else and still active: return their lock unchanged.
            return $lock->loadMissing('user');
        });
    }

    /**
     * Renew the lease if $user still holds it. Returns false if they have lost it.
     */
    public function renew(Model $lockable, User $user): bool
    {
        return EditLock::query()
            ->whereMorphedTo('lockable', $lockable)
            ->where('user_id', $user->id)
            ->update(['expires_at' => now()->addSeconds($this->ttlSeconds)]) > 0;
    }

    /**
     * Release the lock. Only the holder may release it unless $force (admin).
     */
    public function release(Model $lockable, User $user, bool $force = false): void
    {
        EditLock::query()
            ->whereMorphedTo('lockable', $lockable)
            ->when(! $force, fn ($query) => $query->where('user_id', $user->id))
            ->delete();
    }

    /**
     * The lock row for $lockable, if any (may be expired).
     */
    public function current(Model $lockable, bool $lockForUpdate = false): ?EditLock
    {
        return EditLock::query()
            ->whereMorphedTo('lockable', $lockable)
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * Return the active lock only if someone *other* than $user holds it.
     */
    public function heldByOther(Model $lockable, User $user): ?EditLock
    {
        $lock = $this->current($lockable);

        return $lock && $lock->expires_at->isFuture() && $lock->user_id !== $user->id
            ? $lock->loadMissing('user')
            : null;
    }
}
