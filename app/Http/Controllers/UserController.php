<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('users.create');
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'email', 'is_admin']);
        $data['password'] = $request->validated('password');

        $user = User::create($data);

        return redirect()->route('users.index')->with('status', "Added user {$user->name}.");
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['user' => $user]);
    }

    public function update(UserRequest $request, User $user, UserSessions $sessions): RedirectResponse
    {
        // Don't let the only administrator demote themselves and lock everyone out.
        if ($user->is_admin && ! $request->boolean('is_admin') && $this->adminCount() === 1) {
            return back()->withInput()->with('error', "You can't remove admin from the last administrator.");
        }

        $user->fill($request->safe()->only(['name', 'email', 'is_admin']));

        $passwordChanged = $request->filled('password');
        if ($passwordChanged) {
            $user->password = $request->validated('password');
        }

        $user->save();

        if ($passwordChanged) {
            // An admin reset must lock out whoever was using the old password,
            // but not the admin's own session if they reset their own password here.
            $sessions->endFor($user, exceptSessionId: $user->is($request->user()) ? $request->session()->getId() : null);
        }

        return redirect()->route('users.index')->with('status', "Updated {$user->name}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', "You can't delete your own account.");
        }

        if ($user->is_admin && $this->adminCount() === 1) {
            return back()->with('error', "You can't delete the last administrator.");
        }

        $name = $user->name;
        $user->delete(); // email templates + edit locks cascade

        return redirect()->route('users.index')->with('status', "Deleted user {$name}.");
    }

    private function adminCount(): int
    {
        return User::where('is_admin', true)->count();
    }
}
