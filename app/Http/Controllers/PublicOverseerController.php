<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Support\EmailGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class PublicOverseerController extends Controller
{
    private const UNLOCK_COOKIE = 'share_unlock';

    /** The public, read-only volunteer status page for a department. */
    public function show(Request $request, EmailGenerator $generator, string $token): Response
    {
        $department = Department::where('share_token', $token)->firstOrFail();

        if ($department->shareLinkExpired()) {
            return $this->expired();
        }

        if ($department->share_passphrase_hash && ! $this->isUnlocked($request, $department)) {
            return $this->noindex(response()->view('share.unlock', [
                'token' => $token,
                'passphraseChanged' => $this->passphraseChanged($request, $department),
            ]))
                ->withCookie(Cookie::forget(self::UNLOCK_COOKIE, $this->cookiePath($token), config('session.domain')));
        }

        // Only this department's volunteers, and never their other departments (D-003).
        $department->load('volunteers.congregation');

        // Two views of the same volunteers (T-095): a table (default) and the grouped list,
        // whose status headings sit under the page's "Volunteers" h2.
        $response = $this->noindex(response()->view('share.show', [
            'department' => $department,
            'volunteerRows' => $generator->volunteerRows($department->volunteers),
            'volunteerList' => $generator->volunteerListHtml($department->volunteers, withDepartments: false, groupHeadingLevel: 3),
        ]));

        // Names and statuses: never kept in the browser cache, so Back on a shared
        // computer doesn't show them again after the unlock ends (T-112, T-109 L-3).
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        // Sliding expiry: every visit starts the unlock time again.
        return $department->share_passphrase_hash
            ? $response->withCookie($this->unlockCookie($department))
            : $response;
    }

    /** Verify a passphrase and unlock the page in this browser. */
    public function unlock(Request $request, string $token): RedirectResponse|Response
    {
        $department = Department::where('share_token', $token)->firstOrFail();

        if ($department->shareLinkExpired()) {
            return $this->expired();
        }

        if ($department->share_passphrase_hash
            && is_string($passphrase = $request->input('passphrase'))
            && Hash::check($passphrase, $department->share_passphrase_hash)) {
            return redirect()->route('share.show', $token)->withCookie($this->unlockCookie($department));
        }

        return back()->withErrors(['passphrase' => 'Incorrect passphrase.']);
    }

    /** 410 Gone: the link existed but has expired. Shows no department data. */
    private function expired(): Response
    {
        return $this->noindex(response()->view('share.expired', [], 410));
    }

    /**
     * The unlock lives in its own encrypted cookie (EncryptCookies), apart from the
     * staff session (T-112, Q-041): it lasts ivs.share_unlock_lifetime minutes idle,
     * and it names the passphrase version it was made for, so changing the
     * passphrase or rotating the link locks everyone out again (T-109 L-4).
     */
    private function isUnlocked(Request $request, Department $department): bool
    {
        $data = $this->unlockCookieData($request);

        return $data !== null && hash_equals($this->passphraseVersion($department), $data['v']);
    }

    /**
     * A still-fresh unlock cookie made for another passphrase version: the passphrase
     * (or the link) was changed since this browser unlocked the page. An expired cookie
     * isn't counted: the page then just says it locks after a while.
     */
    private function passphraseChanged(Request $request, Department $department): bool
    {
        $data = $this->unlockCookieData($request);

        return $data !== null && ! hash_equals($this->passphraseVersion($department), $data['v']);
    }

    /** @return array{v: string, at: int}|null the unlock cookie, if valid and not idle too long */
    private function unlockCookieData(Request $request): ?array
    {
        $value = $request->cookie(self::UNLOCK_COOKIE);
        $data = is_string($value) ? json_decode($value, true) : null;

        $valid = is_array($data)
            && is_string($data['v'] ?? null)
            && is_int($data['at'] ?? null)
            && now()->getTimestamp() - $data['at'] <= $this->unlockLifetimeMinutes() * 60;

        return $valid ? $data : null;
    }

    private function unlockCookie(Department $department): SymfonyCookie
    {
        $value = json_encode(['v' => $this->passphraseVersion($department), 'at' => now()->getTimestamp()]);

        return Cookie::make(
            self::UNLOCK_COOKIE,
            $value,
            $this->unlockLifetimeMinutes(),
            $this->cookiePath($department->share_token),
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            config('session.same_site', 'lax'),
        );
    }

    /** Changes whenever the passphrase is set again (new salt) or the link is rotated. */
    private function passphraseVersion(Department $department): string
    {
        return hash('sha256', $department->share_token."\n".$department->share_passphrase_hash);
    }

    /** Only this share link's pages get the cookie. */
    private function cookiePath(string $token): string
    {
        return '/o/'.rawurlencode($token);
    }

    private function unlockLifetimeMinutes(): int
    {
        return max(1, (int) config('ivs.share_unlock_lifetime', 20));
    }

    private function noindex(Response $response): Response
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
