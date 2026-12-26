<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SecurityKeys;
use App\Support\SecurityNotices;
use App\Support\TwoFactor;
use App\Support\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Laravel\Passkeys\Passkey;
use Throwable;

/** Profile → security keys and passkeys (T-011 §2.5): add, rename, remove. */
class SecurityKeyController extends Controller
{
    public function __construct(
        private SecurityKeys $keys,
        private TwoFactor $twoFactor,
        private UserSessions $sessions,
        private SecurityNotices $notices,
    ) {}

    public function create(): View
    {
        return view('profile.two-factor.keys.create');
    }

    /** JSON options for navigator.credentials.create() (fetched by resources/js/security-keys.js). */
    public function creationOptions(Request $request): JsonResponse
    {
        return response()->json($this->keys->creationOptions($request->user()));
    }

    /** JSON options for navigator.credentials.get(), for the signed-in user (used when turning 2FA off). */
    public function assertionOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasSecurityKeys(), 404);

        return response()->json($this->keys->assertionOptions($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['name' => ['nullable', 'string', 'max:'.SecurityKeys::NAME_MAX]], [
            'name.max' => 'Use '.SecurityKeys::NAME_MAX.' characters or fewer.',
        ]);

        // No credential at all: the form was posted without the key step (no JavaScript,
        // or an old tab), which isn't a failed key (T-061).
        if (blank($request->input('credential'))) {
            return back()->withInput()->withErrors(['credential' => 'Use the Add key button and follow your browser\'s steps to add your key.']);
        }

        $credential = SecurityKeys::decode($request->input('credential'));
        if ($credential === null) {
            return back()->withInput()->withErrors(['credential' => 'Something went wrong saving the key. Try again.']);
        }

        if (is_string($credential['rawId'] ?? null) && SecurityKeys::exists($credential['rawId'])) {
            return back()->withInput()->withErrors(['credential' => 'This key is already added to your account.']);
        }

        $name = trim((string) $request->input('name')) ?: SecurityKeys::defaultName($user);
        $wasOn = $user->hasTwoFactorEnabled();

        try {
            $this->keys->register($user, $credential, $name);
        } catch (Throwable $e) { // AttestationException: bad, forged or stale response
            report($e);

            return back()->withInput()->withErrors(['credential' => 'Something went wrong saving the key. Try again.']);
        }

        activity()->performedOn($user)->causedBy($user)->event('updated')->log("added security key \"{$name}\"");

        if ($wasOn) {
            $this->notices->send($user, 'key_added');

            return redirect()->route('profile.edit')->with('status', "Security key '{$name}' added.");
        }

        // First method: two-factor sign-in is on now. Old sessions predate it.
        $this->sessions->endFor($user, exceptSessionId: $request->session()->getId());
        $this->notices->send($user, 'enabled');
        $codes = $user->recoveryCodes()->exists() ? [] : $this->twoFactor->regenerateRecoveryCodes($user);

        if ($codes === []) {
            return redirect()->route('profile.edit')->with('status', 'Two-factor sign-in is on.');
        }

        return redirect()->route('profile.two-factor.recovery-codes')
            ->with('two_factor.new_codes', Crypt::encrypt($codes))
            ->with('status', 'Two-factor sign-in is on.');
    }

    public function edit(Request $request, string $credential): View
    {
        return view('profile.two-factor.keys.edit', ['key' => $this->find($request->user(), $credential)]);
    }

    public function update(Request $request, string $credential): RedirectResponse
    {
        $key = $this->find($request->user(), $credential);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.SecurityKeys::NAME_MAX],
        ], [
            'name.required' => 'Enter a name for this key.',
            'name.max' => 'Use '.SecurityKeys::NAME_MAX.' characters or fewer.',
        ]);

        $oldName = $key->name;
        $key->forceFill(['name' => trim($validated['name'])])->save();
        activity()->performedOn($request->user())->causedBy($request->user())->event('updated')
            ->log("renamed security key \"{$oldName}\" to \"{$key->name}\"");

        return redirect()->route('profile.edit')->with('status', "Security key renamed to '{$key->name}'.");
    }

    public function destroy(Request $request, string $credential): RedirectResponse
    {
        $user = $request->user();
        $key = $this->find($user, $credential);
        $name = $key->name;
        $wasDefault = $user->two_factor_default === 'key';
        $key->delete();

        activity()->performedOn($user)->causedBy($user)->event('updated')->log("removed security key \"{$name}\"");

        if (! $user->hasTwoFactorEnabled()) {
            // That was the last method: two-factor sign-in is off, so its codes go too.
            $this->twoFactor->disable($user);
            $this->sessions->endFor($user, exceptSessionId: $request->session()->getId());
            $this->notices->send($user, 'disabled');

            return redirect()->route('profile.edit')->with('status', 'Security key removed. Two-factor sign-in is now off.');
        }

        $this->notices->send($user, 'key_removed');

        // The last key was the default: fall back to the app (T-117).
        if ($wasDefault && ! $user->hasSecurityKeys()) {
            $user->forceFill(['two_factor_default' => null])->save();

            return redirect()->route('profile.edit')
                ->with('status', "Security key '{$name}' removed. You'll now be asked for your authenticator app when you sign in.");
        }

        return redirect()->route('profile.edit')->with('status', "Security key '{$name}' removed.");
    }

    /** Only the user's own keys: anyone else's id is a plain 404. */
    private function find(User $user, string $id): Passkey
    {
        return $user->passkeys()->whereKey($id)->firstOrFail();
    }
}
