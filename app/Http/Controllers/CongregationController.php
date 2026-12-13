<?php

namespace App\Http\Controllers;

use App\Concerns\InteractsWithEditLocks;
use App\Http\Requests\CongregationRequest;
use App\Models\Congregation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CongregationController extends Controller
{
    use InteractsWithEditLocks;

    public function index(): View
    {
        return view('congregations.index', [
            'congregations' => Congregation::withCount('volunteers')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('congregations.create');
    }

    public function store(CongregationRequest $request): JsonResponse|RedirectResponse
    {
        $congregation = Congregation::create($request->validated());

        // The volunteer form's inline quick-add posts JSON and wants the new record back.
        if ($request->wantsJson()) {
            return response()->json($congregation, 201);
        }

        return redirect()->route('congregations.index')
            ->with('status', "Added congregation {$congregation->name}.");
    }

    public function edit(Congregation $congregation): View
    {
        [$readOnly, $lock] = $this->acquireEditLock($congregation);

        return view('congregations.edit', [
            'congregation' => $congregation,
            'readOnly' => $readOnly,
            'lock' => $lock,
        ]);
    }

    public function update(CongregationRequest $request, Congregation $congregation): RedirectResponse
    {
        if ($rejected = $this->rejectIfLockedByOther($congregation)) {
            return $rejected;
        }

        $applied = $this->applyWithVersionCheck($congregation, (int) $request->input('version', 0), function (Congregation $fresh) use ($request) {
            $fresh->fill($request->validated());
        });

        if (! $applied) {
            return back()->withInput()->with('version_conflict', true);
        }

        $this->releaseEditLock($congregation);

        return redirect()->route('congregations.index')->with('status', "Updated {$congregation->fresh()->name}.");
    }

    public function destroy(Congregation $congregation): RedirectResponse
    {
        $name = $congregation->name;
        $congregation->delete(); // volunteers.congregation_id is nulled (becomes "unknown")

        return redirect()->route('congregations.index')
            ->with('status', "Deleted congregation {$name}. Any affected volunteers are now without a congregation.");
    }
}
