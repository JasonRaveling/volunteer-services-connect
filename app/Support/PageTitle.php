<?php

namespace App\Support;

/**
 * Distinct <title> per page (A-07): "Page – Section – VS Connect" (config ivs.tool_name).
 *
 * Titles are keyed by route name so every page gets one without each view having
 * to set it. A view can still override the page part with @section('title', '…'),
 * e.g. the public share page uses the department name.
 */
class PageTitle
{
    public const SEPARATOR = ' – ';

    /** Route name => [page, section]. A null section means the page is a top-level section. */
    public const ROUTES = [
        'dashboard' => ['Emails', null],
        'login' => ['Log in', null],
        'password.request' => ['Forgot password', null],
        'password.reset' => ['Choose a new password', null],
        'password.confirm' => ['Confirm your password', null],
        'two-factor.challenge' => ['Two-factor sign-in', null],

        'volunteers.index' => ['Volunteers', null],
        'volunteers.create' => ['Add volunteer', 'Volunteers'],
        'volunteers.edit' => ['Edit volunteer', 'Volunteers'],
        'departments.index' => ['Departments', null],
        'departments.create' => ['Add department', 'Departments'],
        'departments.edit' => ['Edit department', 'Departments'],
        'departments.show' => ['Department', 'Departments'], // the view sets the department name
        'congregations.index' => ['Congregations', null],
        'congregations.create' => ['Add congregation', 'Congregations'],
        'congregations.edit' => ['Edit congregation', 'Congregations'],
        'congregations.show' => ['Congregation', 'Congregations'], // the view sets the congregation name

        'activity.index' => ['Activity log', null],
        'templates.edit' => ['Email templates', null],
        'settings.edit' => ['Settings', null],

        'users.index' => ['Users', null],
        'users.create' => ['Add user', 'Users'],
        'users.edit' => ['Edit user', 'Users'],
        'users.two-factor.reset' => ['Reset two-factor sign-in', 'Users'],

        'profile.edit' => ['Profile', null],
        'profile.two-factor.start' => ['Set up two-factor sign-in', 'Profile'],
        'profile.two-factor.setup' => ['Set up an authenticator app', 'Profile'],
        'profile.two-factor.recovery-codes' => ['Recovery codes', 'Profile'],
        'profile.two-factor.regenerate.confirm' => ['Create new recovery codes', 'Profile'],
        'profile.two-factor.disable' => ['Turn off two-factor sign-in', 'Profile'],
        'profile.two-factor.keys.create' => ['Add a security key', 'Profile'],
        'profile.two-factor.keys.edit' => ['Rename security key', 'Profile'],

        'share.show' => ['Volunteer status', null],
        'share.unlock' => ['Enter passphrase', null],
    ];

    /**
     * @param  string|null  $override  page part set by the view (@section('title')), if any
     */
    public static function for(?string $routeName, string $toolName, ?string $override = null): string
    {
        [$page, $section] = self::ROUTES[$routeName] ?? [null, null];

        if (filled($override)) {
            [$page, $section] = [$override, $section];
        }

        return implode(self::SEPARATOR, array_filter([$page, $section, $toolName], 'filled'));
    }
}
