<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PasswordConfirmation;
use App\Support\SecurityNotices;
use App\Support\TwoFactor;
use App\Support\UserSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin reset of another user's two-factor sign-in (T-011 §6.3), for locked-out users. */
class UserTwoFactorController extends Controller
{
    /** "Reset two-factor sign-in for …?" page, behind password.confirm. */
    public function confirm(Request $request, User $user): View|RedirectResponse
    {
        abort_if($user->is($request->user()), 403);

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('users.edit', $user);
        }

        return view('users.two-factor-reset', ['user' => $user]);
    }

    public function destroy(Request $request, User $user, TwoFactor $twoFactor, UserSessions $sessions, SecurityNotices $notices): RedirectResponse
    {
        // Admins manage their own 2FA from the profile (which asks for a code).
        abort_if($user->is($request->user()), 403);

        if (! $user->hasTwoFactorEnabled() && $user->two_factor_secret === null) {
            return redirect()->route('users.edit', $user);
        }

        if (! PasswordConfirmation::isFresh($request)) {
            return redirect()->route('users.two-factor.reset', $user);
        }

        $twoFactor->disable($user);
        $sessions->endFor($user);

        activity()->performedOn($user)->causedBy($request->user())->event('updated')
            ->log('reset two-factor sign-in');
        $notices->send($user, 'reset');

        return redirect()->route('users.edit', $user)
            ->with('status', "Two-factor sign-in reset for {$user->name}. Ask them to set it up again from their profile.");
    }
}
