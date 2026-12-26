<?php

namespace App\Http\Controllers;

use App\Concerns\InteractsWithEditLocks;
use App\Http\Requests\VolunteerRequest;
use App\Models\Congregation;
use App\Models\Department;
use App\Models\Setting;
use App\Models\Volunteer;
use App\Support\SafeReturnPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VolunteerController extends Controller
{
    use InteractsWithEditLocks;

    public function index(Request $request): View
    {
        // F-09: put clean scalar filters back on the request, so the query, the
        // pagination links and the view's request('q') etc. never see an array.
        $request->merge($this->filters($request));

        $volunteers = Volunteer::query()
            ->with(['congregation', 'departments'])
            ->when($request->input('q'), fn ($query, $term) => $query->where(
                fn ($q) => $q->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
            ))
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->input('department'), fn ($query, $id) => $query->whereHas('departments', fn ($d) => $d->whereKey($id)))
            ->when($request->input('congregation'), fn ($query, $id) => $query->where('congregation_id', $id))
            ->orderByName() // last name, first name, id; case and accents ignored (T-097)
            ->paginate(25)
            ->withQueryString();

        return view('volunteers.index', [
            'volunteers' => $volunteers,
            'departments' => Department::orderBy('name')->get(),
            'congregations' => Congregation::orderBy('name')->get(),
            'statuses' => config('ivs.statuses'),
            'timezone' => Setting::get('timezone', config('ivs.default_settings.timezone')),
            'dateFormat' => Setting::dateOnlyFormat(), // "Status updated" is a date, no time (T-098)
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

    public function edit(Request $request, Volunteer $volunteer): View
    {
        $volunteer->load('departments');
        [$readOnly, $lock] = $this->acquireEditLock($volunteer);

        return view('volunteers.edit', [
            ...$this->formData(),
            'volunteer' => $volunteer,
            'readOnly' => $readOnly,
            'lock' => $lock,
            // e.g. the dashboard's "Unknown congregation" list sends people back there.
            'returnTo' => SafeReturnPath::from($request->query('return')),
        ]);
    }

    public function update(VolunteerRequest $request, Volunteer $volunteer): RedirectResponse
    {
        if ($rejected = $this->rejectIfLockedByOther($volunteer)) {
            return $rejected;
        }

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

        $status = "Updated {$volunteer->fresh()->full_name}.";
        $returnTo = SafeReturnPath::from($request->input('return'));

        return ($returnTo ? redirect()->to($returnTo) : redirect()->route('volunteers.index'))
            ->with('status', $status);
    }

    public function destroy(Volunteer $volunteer): RedirectResponse
    {
        $name = $volunteer->full_name;
        $volunteer->delete();

        return redirect()->route('volunteers.index')->with('status', "Deleted {$name}.");
    }

    /**
     * The list filters, type-checked (F-09): anything that isn't a plain value of the
     * expected kind (e.g. ?q[]=x or ?department=abc) is dropped instead of reaching
     * the query or the view, where an array would cause a 500.
     *
     * @return array{q: ?string, status: ?string, department: ?string, congregation: ?string}
     */
    private function filters(Request $request): array
    {
        $string = fn (string $key): ?string => is_string($value = $request->query($key)) && trim($value) !== ''
            ? mb_substr(trim($value), 0, 100)
            : null;
        $id = fn (string $key): ?string => ctype_digit((string) $string($key)) ? $string($key) : null;
        $status = $string('status');

        return [
            'q' => $string('q'),
            'status' => array_key_exists((string) $status, config('ivs.statuses')) ? $status : null,
            'department' => $id('department'),
            'congregation' => $id('congregation'),
        ];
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
