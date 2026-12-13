<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ShareLinkController extends Controller
{
    /** Generate (or rotate) the department's public share token. */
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
            'passphrase' => ['nullable', 'string', 'min:4', 'max:255'],
        ]);

        $passphrase = $validated['passphrase'] ?? null;

        $department->update([
            'share_passphrase_hash' => filled($passphrase) ? Hash::make($passphrase) : null,
        ]);

        return back()->with('status', filled($passphrase) ? 'Passphrase set.' : 'Passphrase removed.');
    }

    /** Revoke the share link (token + passphrase). */
    public function destroy(Department $department): RedirectResponse
    {
        $department->update([
            'share_token' => null,
            'share_passphrase_hash' => null,
            'share_token_created_at' => null,
        ]);

        return back()->with('status', 'Share link revoked.');
    }
}
