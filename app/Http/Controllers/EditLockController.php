<?php

namespace App\Http\Controllers;

use App\Support\EditLockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Generic lock endpoints (status / heartbeat / release) for any route that binds a
 * lockable model (volunteers, congregations, departments). Reused via the
 * `{resource}.lock.*` routes; see routes/web.php and partials/edit-lock.blade.php.
 */
class EditLockController extends Controller
{
    public function __construct(private EditLockService $locks) {}

    public function show(Request $request): JsonResponse
    {
        $lockable = $this->lockable($request);
        $lock = $this->locks->current($lockable);
        $active = $lock && $lock->expires_at->isFuture();
        $mine = $active && $lock->user_id === $request->user()->id;

        return response()->json([
            'locked' => $active && ! $mine,
            'mine' => $mine,
            'holder' => $active ? $lock->loadMissing('user')->user?->name : null,
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        return response()->json(['ok' => $this->locks->renew($this->lockable($request), $request->user())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        // F-10: only the explicit "Force unlock" button (force=1) removes someone
        // else's lock, and only for admins. The pagehide beacon releases only our own.
        $force = $request->boolean('force') && $request->user()->is_admin;

        $this->locks->release($this->lockable($request), $request->user(), force: $force);

        return response()->json(['ok' => true]);
    }

    /**
     * The route-model-bound record being locked.
     */
    private function lockable(Request $request): Model
    {
        foreach ($request->route()->parameters() as $parameter) {
            if ($parameter instanceof Model) {
                return $parameter;
            }
        }

        abort(404);
    }
}
