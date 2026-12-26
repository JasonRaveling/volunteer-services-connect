<?php

namespace App\Http\Controllers;

use App\Concerns\InteractsWithEditLocks;
use App\Http\Requests\CongregationRequest;
use App\Models\Congregation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CongregationController extends Controller
{
    use InteractsWithEditLocks;

    public function index(): View
    {
        return view('congregations.index', [
            'congregations' => Congregation::with(['assignedUser', 'latestContact'])->withCount('volunteers')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('congregations.create', ['assignableUsers' => $this->assignableUsers()]);
    }

    /**
     * The congregation page: its details and contact history (T-086).
     */
    public function show(Congregation $congregation): View
    {
        $congregation->load(['assignedUser', 'latestContact'])->loadCount('volunteers');

        return view('congregations.show', [
            'congregation' => $congregation,
            'contacts' => $congregation->contactHistory()->paginate(25)->fragment('contact-history'),
        ]);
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
            'assignableUsers' => $this->assignableUsers(),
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

    /**
     * Options for "Assigned to": id => label, sorted by name (case-insensitive). A name
     * shared by two users gets the email in brackets, so the options can be told apart.
     *
     * @return array<int, string>
     */
    private function assignableUsers(): array
    {
        $users = User::query()->get(['id', 'name', 'email'])
            ->sortBy(fn (User $user) => [mb_strtolower($user->name), $user->id])
            ->values();
        $counts = $users->countBy(fn (User $user) => mb_strtolower($user->name));

        return $users->mapWithKeys(fn (User $user) => [
            $user->id => $counts[mb_strtolower($user->name)] > 1 ? "{$user->name} ({$user->email})" : $user->name,
        ])->all();
    }
}
