<?php

namespace App\Http\Controllers;

use App\Concerns\InteractsWithEditLocks;
use App\Http\Requests\VolunteerRequest;
use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\Volunteer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VolunteerController extends Controller
{
    use InteractsWithEditLocks;

    public function index(Request $request): View
    {
        $volunteers = Volunteer::query()
            ->with(['congregation', 'departments'])
            ->when($request->input('q'), fn ($query, $term) => $query->where(
                fn ($q) => $q->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
            ))
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->input('department'), fn ($query, $id) => $query->whereHas('departments', fn ($d) => $d->whereKey($id)))
            ->when($request->input('congregation'), fn ($query, $id) => $query->where('congregation_id', $id))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        return view('volunteers.index', [
            'volunteers' => $volunteers,
            'departments' => Department::orderBy('name')->get(),
            'congregations' => Congregation::orderBy('name')->get(),
            'statuses' => config('ivs.statuses'),
            'timezone' => Setting::get('timezone', config('ivs.default_settings.timezone')),
            'dateFormat' => Setting::get('time_format', config('ivs.default_settings.time_format')),
        ]);
    }

    public function create(): View
    {
        return view('volunteers.create', $this->formData());
    }

    public function store(VolunteerRequest $request): RedirectResponse
    {
        if (! $request->boolean('allow_duplicate') && $duplicate = $this->findDuplicate($request)) {
            return back()->withInput()->with('duplicate_volunteer_id', $duplicate->id);
        }

        $volunteer = Volunteer::create($request->safe()->except('departments'));
        $volunteer->syncDepartments($request->validated('departments'), $request->user());

        return redirect()->route('volunteers.index')->with('status', "Added {$volunteer->full_name}.");
    }

    public function edit(Volunteer $volunteer): View
    {
        $volunteer->load('departments');
        [$readOnly, $lock] = $this->acquireEditLock($volunteer);

        return view('volunteers.edit', [
            ...$this->formData(),
            'volunteer' => $volunteer,
            'readOnly' => $readOnly,
            'lock' => $lock,
        ]);
    }

    public function update(VolunteerRequest $request, Volunteer $volunteer): RedirectResponse
    {
        if (! $request->boolean('allow_duplicate') && $duplicate = $this->findDuplicate($request, $volunteer->id)) {
            return back()->withInput()->with('duplicate_volunteer_id', $duplicate->id);
        }

        $applied = $this->applyWithVersionCheck($volunteer, (int) $request->input('version', 0), function (Volunteer $fresh) use ($request) {
            $fresh->fill($request->safe()->except('departments'));
            $fresh->syncDepartments($request->validated('departments'), $request->user());
        });

        if (! $applied) {
            return back()->withInput()->with('version_conflict', true);
        }

        $this->releaseEditLock($volunteer);

        return redirect()->route('volunteers.index')->with('status', "Updated {$volunteer->fresh()->full_name}.");
    }

    public function destroy(Volunteer $volunteer): RedirectResponse
    {
        $name = $volunteer->full_name;
        $volunteer->delete();

        return redirect()->route('volunteers.index')->with('status', "Deleted {$name}.");
    }

    /**
     * Find another volunteer with the same first + last name in the same congregation.
     * Used for the soft "are you sure?" duplicate warning (not a hard block).
     */
    private function findDuplicate(VolunteerRequest $request, ?int $ignoreId = null): ?Volunteer
    {
        $congregationId = $request->validated('congregation_id');

        return Volunteer::query()
            ->whereRaw('lower(trim(first_name)) = ?', [strtolower(trim((string) $request->validated('first_name')))])
            ->whereRaw('lower(trim(last_name)) = ?', [strtolower(trim((string) $request->validated('last_name')))])
            ->when(
                is_null($congregationId),
                fn ($query) => $query->whereNull('congregation_id'),
                fn ($query) => $query->where('congregation_id', $congregationId)
            )
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->first();
    }

    /**
     * Shared option data for the create/edit forms.
     *
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'congregations' => Congregation::orderBy('name')->get(),
            'departments' => Department::orderBy('name')->get(),
            'statuses' => config('ivs.statuses'),
        ];
    }
}
