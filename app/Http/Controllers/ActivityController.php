<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\ActivityPresenter;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class ActivityController extends Controller
{
    /**
     * A read-only change log, visible to every signed-in user.
     */
    public function index(): View
    {
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $dateFormat = Setting::get('time_format', config('ivs.default_settings.time_format'));

        $activities = Activity::with(['causer', 'subject'])
            ->latest()
            ->paginate(30)
            ->through(fn (Activity $activity) => [
                'when' => $activity->created_at?->timezone($timezone)?->format($dateFormat),
                'who' => $activity->causer?->name ?? 'System',
                'action' => ucfirst((string) $activity->description),
                'type' => ActivityPresenter::subjectType($activity),
                'label' => ActivityPresenter::label($activity),
                'changes' => ActivityPresenter::changes($activity),
            ]);

        return view('activity.index', ['activities' => $activities]);
    }
}
