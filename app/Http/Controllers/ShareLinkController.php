<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ShareLinkController extends Controller
{
    /**
     * Generate (or rotate) the department's public share token. Rotating keeps the
     * expiry date: rotation answers "the link leaked", not "the event dates changed",
     * and silently dropping an expiry would make a link live forever.
     */
    public function store(Request $request, Department $department): RedirectResponse
    {
        $rotating = filled($department->share_token);

        $department->update([
            'share_token' => Str::random(48),
            'share_token_created_at' => now(),
        ]);

        $this->logShareEvent($request, $department, $rotating ? 'rotated the share link' : 'generated a share link');

        return back()->with('status', 'Share link generated. The previous link (if any) no longer works.');
    }

    /** Set or remove the optional passphrase (blank removes it). */
    public function update(Request $request, Department $department): RedirectResponse
    {
        $validated = $request->validate([
            'passphrase' => ['nullable', 'string', 'min:8', 'max:255'],
        ], [
            'passphrase.min' => 'The passphrase must be at least 8 characters.',
        ]);

        $passphrase = $validated['passphrase'] ?? null;
        $hadPassphrase = filled($department->share_passphrase_hash);

        $department->update([
            'share_passphrase_hash' => filled($passphrase) ? Hash::make($passphrase) : null,
        ]);

        // Removing a passphrase that was never set changes nothing, so nothing is logged.
        $description = match (true) {
            filled($passphrase) && $hadPassphrase => 'changed the share-link passphrase',
            filled($passphrase) => 'set a share-link passphrase',
            $hadPassphrase => 'removed the share-link passphrase',
            default => null,
        };
        if ($description !== null) {
            $this->logShareEvent($request, $department, $description);
        }

        return back()->with('status', match (true) {
            // Earlier unlocks stop working (T-112): say so.
            filled($passphrase) && $hadPassphrase => 'Passphrase changed. Anyone viewing the page will need the new one.',
            filled($passphrase) => 'Passphrase set.',
            default => 'Passphrase removed.',
        });
    }

    /** Set, change or clear (blank) the optional expiry date. */
    public function updateExpiry(Request $request, Department $department): RedirectResponse
    {
        $validated = $request->validate([
            'share_expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Department::shareToday()],
        ], [
            'share_expires_on.after_or_equal' => 'The expiry date must be today or later.',
            'share_expires_on.date_format' => 'Enter the expiry date as a valid date.',
        ]);

        $expiresOn = $validated['share_expires_on'] ?? null;
        $previous = $department->share_expires_on?->toDateString();

        $department->update(['share_expires_on' => $expiresOn]);

        if ($previous !== $expiresOn) {
            $description = match (true) {
                $expiresOn === null => 'removed the share-link expiry date',
                $previous === null => 'set a share-link expiry date',
                default => 'changed the share-link expiry date',
            };
            // The date isn't secret, so it is shown as a field change in the log.
            $this->logShareEvent($request, $department, $description, [
                'attributes' => ['share_expires_on' => $expiresOn],
                'old' => ['share_expires_on' => $previous],
            ]);
        }

        return back()->with('status', $expiresOn
            ? 'Expiry date set. The link works until the end of '.$department->share_expires_on->format('F j, Y').'.'
            : 'Expiry date removed. The link does not expire.');
    }

    /** Revoke the share link (token, passphrase and expiry). */
    public function destroy(Request $request, Department $department): RedirectResponse
    {
        $hadLink = filled($department->share_token);

        $department->update([
            'share_token' => null,
            'share_passphrase_hash' => null,
            'share_token_created_at' => null,
            'share_expires_on' => null,
        ]);

        if ($hadLink) {
            $this->logShareEvent($request, $department, 'revoked the share link');
        }

        return back()->with('status', 'Share link revoked.');
    }

    /**
     * Record a share-link change in the activity log. The Department model only logs
     * its name, so these entries are written by hand. Never pass the token or the
     * passphrase: the log is readable by every signed-in user.
     *
     * @param  array{attributes?: array<string, mixed>, old?: array<string, mixed>}  $changes
     */
    private function logShareEvent(Request $request, Department $department, string $description, array $changes = []): void
    {
        $logger = activity()->performedOn($department)->causedBy($request->user())->event('updated');

        if ($changes !== []) {
            $logger->withChanges($changes);
        }

        $logger->log($description);
    }
}
