<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(ProfileRequest $request, UserSessions $sessions): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->only(['name', 'email']));

        $passwordChanged = $request->filled('password');
        if ($passwordChanged) {
            $user->password = $request->validated('password');
        }

        $user->save();

        if ($passwordChanged) {
            // Keep this session (auth.session re-stores the new hash after the
            // request); sign out every other device.
            $sessions->endFor($user, exceptSessionId: $request->session()->getId());
        }

        return redirect()->route('profile.edit')->with('status', 'Your profile was updated.');
    }
}
