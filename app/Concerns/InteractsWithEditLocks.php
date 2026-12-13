<?php

namespace App\Concerns;

use App\Models\EditLock;
use App\Support\EditLockService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Controller helper for the shared concurrent-edit locking + optimistic-version
 * flow (PLAN §6a). Works with any model that has a `version` column.
 */
trait InteractsWithEditLocks
{
    protected function editLockService(): EditLockService
    {
        return app(EditLockService::class);
    }

    /**
     * Acquire/renew the lock for the current user when opening an edit form.
     *
     * @return array{0: bool, 1: ?EditLock} [$readOnly, $otherHoldersLock]
     */
    protected function acquireEditLock(Model $lockable): array
    {
        $user = request()->user();
        $lock = $this->editLockService()->acquire($lockable, $user);
        $readOnly = $lock->user_id !== $user->id;

        return [$readOnly, $readOnly ? $lock : null];
    }

    protected function releaseEditLock(Model $lockable): void
    {
        $this->editLockService()->release($lockable, request()->user());
    }

    /**
     * Apply $mutate to a fresh, row-locked copy of $model only if its version still
     * matches $submittedVersion; then bump the version and save. Returns false on conflict.
     */
    protected function applyWithVersionCheck(Model $model, int $submittedVersion, Closure $mutate): bool
    {
        $applied = true;

        DB::transaction(function () use ($model, $submittedVersion, $mutate, &$applied) {
            $fresh = $model->newQuery()->lockForUpdate()->find($model->getKey());

            if ((int) $fresh->version !== $submittedVersion) {
                $applied = false;

                return;
            }

            $mutate($fresh);
            $fresh->version = $submittedVersion + 1;
            $fresh->save();
        });

        return $applied;
    }
}
