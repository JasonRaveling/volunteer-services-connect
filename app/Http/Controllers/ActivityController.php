<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Support\ActivityPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class ActivityController extends Controller
{
    /**
     * A read-only change log for every signed-in user. Entries about user accounts
     * (any event whose subject is a User, e.g. profile, role or 2FA changes) are
     * shown to admins only (D-005).
     */
    public function index(Request $request): View
    {
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $dateFormat = Setting::get('time_format', config('ivs.default_settings.time_format'));

        $activities = Activity::with(['causer', 'subject'])
            ->when(! $request->user()->can('admin'), fn (Builder $query) => $this->withoutUserSubjects($query))
            ->latest()
            ->latest('id') // tiebreaker: entries made in the same second keep their order
            ->paginate(30)
            ->through(fn (Activity $activity) => [
                'when' => $activity->created_at?->timezone($timezone)?->format($dateFormat),
                // Name only: the causer's email is never shown in the log.
                'who' => $activity->causer?->name ?? 'System',
                'action' => ucfirst((string) $activity->description),
                'type' => ActivityPresenter::subjectType($activity),
                'label' => ActivityPresenter::label($activity),
                'changes' => ActivityPresenter::changes($activity),
            ]);

        return view('activity.index', ['activities' => $activities]);
    }

    /** Drop entries whose subject is a user account. Entries with no subject stay. */
    private function withoutUserSubjects(Builder $query): Builder
    {
        $userType = (new User)->getMorphClass();

        // SQL "!=" never matches NULL, so subject-less entries need their own branch.
        return $query->where(fn (Builder $q) => $q
            ->whereNull('subject_type')
            ->orWhere('subject_type', '!=', $userType));
    }
}
