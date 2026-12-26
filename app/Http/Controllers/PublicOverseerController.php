<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Support\EmailGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class PublicOverseerController extends Controller
{
    /** The public, read-only volunteer status page for a department. */
    public function show(Request $request, EmailGenerator $generator, string $token): Response
    {
        $department = Department::where('share_token', $token)->firstOrFail();

        if ($department->shareLinkExpired()) {
            return $this->expired();
        }

        if ($this->isLocked($request, $department)) {
            return $this->noindex(response()->view('share.unlock', ['token' => $token]));
        }

        // Only this department's volunteers, and never their other departments (D-003).
        $department->load(['overseers', 'volunteers.congregation']);

        // Two views of the same volunteers (T-095): a table (default) and the grouped list,
        // whose status headings sit under the page's "Volunteers" h2.
        return $this->noindex(response()->view('share.show', [
            'department' => $department,
            'volunteerRows' => $generator->volunteerRows($department->volunteers),
            'volunteerList' => $generator->volunteerListHtml($department->volunteers, withDepartments: false, groupHeadingLevel: 3),
            'overseerNames' => $department->overseers->pluck('name')->implode(', '),
        ]));
    }

    /** Verify a passphrase and unlock the page for this session. */
    public function unlock(Request $request, string $token): RedirectResponse|Response
    {
        $department = Department::where('share_token', $token)->firstOrFail();

        if ($department->shareLinkExpired()) {
            return $this->expired();
        }

        if ($department->share_passphrase_hash
            && is_string($passphrase = $request->input('passphrase'))
            && Hash::check($passphrase, $department->share_passphrase_hash)) {
            $request->session()->put($this->sessionKey($token), true);

            return redirect()->route('share.show', $token);
        }

        return back()->withErrors(['passphrase' => 'Incorrect passphrase.']);
    }

    /** 410 Gone: the link existed but has expired. Shows no department data. */
    private function expired(): Response
    {
        return $this->noindex(response()->view('share.expired', [], 410));
    }

    private function isLocked(Request $request, Department $department): bool
    {
        return $department->share_passphrase_hash
            && ! $request->session()->get($this->sessionKey($department->share_token), false);
    }

    private function sessionKey(string $token): string
    {
        return 'share_unlocked_'.sha1($token);
    }

    private function noindex(Response $response): Response
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
