<?php

namespace App\Http\Controllers;

use App\Concerns\InteractsWithEditLocks;
use App\Http\Requests\DepartmentRequest;
use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    use InteractsWithEditLocks;

    public function index(): View
    {
        return view('departments.index', [
            'departments' => Department::with(['overseers', 'latestContact'])
                ->withCount('volunteers')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('departments.create');
    }

    /**
     * The department page: its overseers and contact history (T-086).
     */
    public function show(Department $department): View
    {
        $department->load(['overseers', 'latestContact'])->loadCount('volunteers');

        return view('departments.show', [
            'department' => $department,
            'contacts' => $department->contactHistory()->paginate(25)->fragment('contact-history'),
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $department = DB::transaction(function () use ($request) {
            $department = Department::create(['name' => $request->validated('name')]);
            $department->overseers()->createMany($request->overseerRows());

            return $department;
        });

        return redirect()->route('departments.index')->with('status', "Added department {$department->name}.");
    }

    public function edit(Department $department): View
    {
        $department->load('overseers');
        [$readOnly, $lock] = $this->acquireEditLock($department);

        return view('departments.edit', [
            'department' => $department,
            'readOnly' => $readOnly,
            'lock' => $lock,
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        if ($rejected = $this->rejectIfLockedByOther($department)) {
            return $rejected;
        }

        $applied = $this->applyWithVersionCheck($department, (int) $request->input('version', 0), function (Department $fresh) use ($request) {
            $fresh->fill(['name' => $request->validated('name')]);

            // Short list — replacing the overseers is the simplest correct sync.
            $fresh->overseers()->delete();
            $fresh->overseers()->createMany($request->overseerRows());
        });

        if (! $applied) {
            return back()->withInput()->with('version_conflict', true);
        }

        $this->releaseEditLock($department);

        return redirect()->route('departments.index')->with('status', "Updated {$department->fresh()->name}.");
    }

    public function destroy(Department $department): RedirectResponse
    {
        // A volunteer must keep at least one department, so block deleting a department
        // that still has volunteers — they must be reassigned first.
        if ($department->volunteers()->exists()) {
            return redirect()->route('departments.index')
                ->with('error', "Cannot delete \"{$department->name}\" while volunteers are assigned to it. Reassign them first.");
        }

        $name = $department->name;
        $department->delete(); // cascades overseers

        return redirect()->route('departments.index')->with('status', "Deleted department {$name}.");
    }
}
