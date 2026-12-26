<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Volunteer approval statuses
    |--------------------------------------------------------------------------
    |
    | Display configuration for each approval status. Ported from the original
    | tool's config-sample.php ($config['approval_states']). These are
    | presentation details (label, icon, colour) and intentionally live in
    | config rather than the database/settings UI.
    |
    */

    'statuses' => [
        'waiting' => [
            'nicename' => 'Awaiting Approval',
            'icon' => '◴',                   // plain-text symbol for emails (Q-011)
            'ui_icon' => 'status-waiting',   // <x-icon> name for the UI (T-031)
            'color_email' => '#373737',     // inline hex, email templates only; dark-mode mapping in app.css
            'badge_variant' => 'warning',    // <x-badge> variant for the UI
        ],
        'denied' => [
            'nicename' => 'Not Approved',
            'icon' => '∅',
            'ui_icon' => 'status-denied',
            'color_email' => '#890000', // dark-mode mapping in app.css
            'badge_variant' => 'danger',
        ],
        'approved' => [
            'nicename' => 'Approved',
            'icon' => '✓', // U+2713: wider font/mail-client support than U+1F5F8 (T-031, PM decision)
            'ui_icon' => 'status-approved',
            'color_email' => '#006b00', // dark-mode mapping in app.css
            'badge_variant' => 'success',
        ],
    ],

    // Order statuses are rendered in lists and generated emails.
    'status_order' => ['waiting', 'denied', 'approved'],

    // {{ volunteer_list }}: volunteers with no congregation are listed before the status
    // groups in their own section (T-052), because approval can't be requested for them.
    // The wording lives only here (Q-018: the human's chosen text).
    'unknown_congregation_section' => [
        'heading' => 'More information needed',
        'paragraph' => "We are unable to request approval for one or more volunteers because we don't know which congregation they attend. Please ask them which congregation they attend and let us know.",
        'icon' => "\u{26A0}\u{FE0E}",   // ⚠︎ text presentation (not emoji), like the status icons
        'color_email' => '#8a6100',     // dark-mode mapping in app.css. Amber heading and list lines: 5.54:1 on white (AA); the paragraph is unstyled. #997700 is 4.21:1 and fails.
    ],

    /*
    |--------------------------------------------------------------------------
    | Product name (D-002, T-062)
    |--------------------------------------------------------------------------
    | The one source for the app's name: navbar, page titles, footer, About, the share
    | page, emails (app.name and the From name, see AppServiceProvider) and the
    | authenticator-app issuer. Hard-coded on purpose; it used to be a setting.
    */
    'tool_name' => 'VS Connect',

    /*
    |--------------------------------------------------------------------------
    | Default settings (seeded into the settings table; admin-editable later)
    |--------------------------------------------------------------------------
    */
    'default_settings' => [
        'timezone' => 'America/Chicago',
        'time_format' => 'm/d/Y g:ia',
        'response_due_date' => '05/15/2026 10:00',
        'response_due_date_format' => 'F j', // "May 15", as before T-058
    ],

    // Curated date/time formats offered on the settings page (admin picks one), grouped
    // for the dropdown (T-057). Value: a hint shown after the live preview, so numeric
    // dates can't be misread (05/06/2026 is May 6 in the US, 5 June in Europe); null when
    // the month is written out. European and ISO times are 24-hour. Keep existing values:
    // a saved format must stay valid. Setting::timeFormats() flattens this list.
    'time_formats' => [
        'United States' => [
            'M j, Y' => null,
            'F j, Y' => null,
            'm/d/Y' => 'month/day/year',
            'm/d/Y g:ia' => 'month/day/year',
            'M j, Y g:ia' => null,
        ],
        'European' => [
            'j M Y' => null,
            'j M Y H:i' => null,
            'j F Y' => null,
            'd/m/Y' => 'day/month/year',
            'd/m/Y H:i' => 'day/month/year',
            'd.m.Y' => 'day.month.year',
            'd.m.Y H:i' => 'day.month.year',
        ],
        'International (ISO)' => [
            'Y-m-d' => 'year-month-day',
            'Y-m-d H:i' => 'year-month-day',
        ],
    ],

    // Extra formats for {{ response_due_date }} only (T-058), offered before the time_formats
    // groups. A due date usually needs no year; "last updated" dates do, so these aren't in
    // the main Date format. Setting::responseDueDateFormats() is the flat list.
    'response_due_date_formats' => [
        'No year' => [
            'F j' => 'month and day, no year',
            'j F' => 'day and month, no year',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default email templates seeded for each user (BOE + overseer)
    |--------------------------------------------------------------------------
    |
    | Tokens replaced at generation time: {{ congregation_name }},
    | {{ department_name }}, {{ overseer_names }}, {{ volunteer_list }}.
    |
    */
    'default_templates' => [
        'boe' => [
            'subject' => 'Volunteer approval request ({{ congregation_name }})',
            'body_html' => "<p>Hello Brothers,</p>\n<p>I am working in the Information and Volunteer Services Department for our Regional Convention. The following brothers and sisters from your congregation have been requested as volunteers. Please confirm by {{ response_due_date }} whether your body of elders approves them for these positions, and feel free to reach out with any questions.</p>\n{{ volunteer_list }}",
        ],
        'overseer' => [
            'subject' => 'Volunteer status ({{ department_name }})',
            'body_html' => "<p>Hello Brother,</p>\n<p>Below is the current list of volunteers requested for {{ department_name }}.</p>\n{{ volunteer_list }}",
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Source code (T-056)
    |--------------------------------------------------------------------------
    |
    | Linked from the About dialog's licence line ("MIT License" → its LICENSE,
    | "Source code on GitHub" → the repo). A fork can point it at its own repo;
    | set APP_REPOSITORY_URL= (empty) to hide both links.
    |
    */
    'repository_url' => rtrim((string) env('APP_REPOSITORY_URL', 'https://github.com/JasonRaveling/volunteer-services-connect'), '/'),

    /*
    |--------------------------------------------------------------------------
    | Share page unlock lifetime (T-112, Q-041)
    |--------------------------------------------------------------------------
    |
    | Minutes a passphrase-protected share page stays unlocked without a visit
    | (each visit starts the time again). Kept apart from the staff session
    | (SESSION_LIFETIME) in its own cookie; see PublicOverseerController.
    |
    */
    'share_unlock_lifetime' => max(1, (int) env('SHARE_UNLOCK_LIFETIME', 20)),

    /*
    |--------------------------------------------------------------------------
    | Two-factor sign-in policy (T-020)
    |--------------------------------------------------------------------------
    |
    | required: who must set up two-factor sign-in before using the app:
    |   'admins' (default: administrators only, Q-006), 'all', or 'off'
    |   (optional for everyone). Read it through App\Support\TwoFactorPolicy:
    |   case-insensitive, and any other value means 'all' (fails closed, T-087).
    | notify: email users when their sign-in security changes.
    | prompt_snooze_days: how long "Not now" hides the admin set-up prompt.
    |
    */
    'two_factor' => [
        'required' => env('TWO_FACTOR_REQUIRED', 'admins'),
        'notify' => (bool) env('TWO_FACTOR_NOTIFY', true),
        'prompt_snooze_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | First administrator (T-090)
    |--------------------------------------------------------------------------
    |
    | Read by AdminUserSeeder (php artisan db:seed / migrate --seed) and
    | DemoDataSeeder. Through config, not env(), so seeding uses .env's values
    | when the configuration is cached too. password null/empty = a random one,
    | printed once. Remove ADMIN_PASSWORD from .env (and re-cache) once the
    | admin exists: a cached config file keeps it.
    |
    */
    'first_admin' => [
        'email' => env('ADMIN_EMAIL', 'admin@example.com'),
        'name' => env('ADMIN_NAME', 'Administrator'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
