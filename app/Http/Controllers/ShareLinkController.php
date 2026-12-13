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
    public function store(Department $department): RedirectResponse
    {
        $department->update([
            'share_token' => Str::random(48),
            'share_token_created_at' => now(),
        ]);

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

        $department->update([
            'share_passphrase_hash' => filled($passphrase) ? Hash::make($passphrase) : null,
        ]);

        return back()->with('status', filled($passphrase) ? 'Passphrase set.' : 'Passphrase removed.');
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

        $department->update(['share_expires_on' => $expiresOn]);

        return back()->with('status', $expiresOn
            ? 'Expiry date set. The link works until the end of '.$department->share_expires_on->format('F j, Y').'.'
            : 'Expiry date removed. The link does not expire.');
    }

    /** Revoke the share link (token, passphrase and expiry). */
    public function destroy(Department $department): RedirectResponse
    {
        $department->update([
            'share_token' => null,
            'share_passphrase_hash' => null,
            'share_token_created_at' => null,
            'share_expires_on' => null,
        ]);

        return back()->with('status', 'Share link revoked.');
    }
}
