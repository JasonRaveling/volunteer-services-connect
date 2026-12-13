<?php

/*
|--------------------------------------------------------------------------
| UI icons (<x-icon name="…" />), T-031
|--------------------------------------------------------------------------
|
| Views use semantic names ("edit", "delete"…). This map turns them into
| Heroicons v2 solid files (MIT, Tailwind Labs) from the pinned `heroicons`
| npm package. The SVGs are copied into resources/icons/heroicons/ so
| production needs no node_modules: after changing the map, run
| `php artisan icons:sync`.
|
*/

return [

    // semantic name => '<set>/<heroicon>'. Sets: 16/solid (next to text, 16px),
    // 20/solid (icon-only buttons and menu items, 20px), 24/solid (navbar toggle).
    // Mapping from the designer-tester's T-033 Part 1.
    'map' => [
        'edit' => '20/solid/pencil-square', // T-049 (was pencil)
        'delete' => '20/solid/trash',
        'add' => '20/solid/plus',
        'add-inline' => '16/solid/plus',
        'back' => '16/solid/arrow-left',
        'changed-to' => '16/solid/arrow-right',
        'page-previous' => '16/solid/arrow-left', // pagination (T-043)
        'page-next' => '16/solid/arrow-right',
        'on' => '16/solid/check',
        'status-waiting' => '16/solid/clock',
        'status-denied' => '16/solid/x-circle',
        'status-approved' => '16/solid/check-circle',
        'theme-light' => '20/solid/sun',
        'theme-dark' => '20/solid/moon',
        'theme-auto' => '20/solid/computer-desktop',
        'copy' => '20/solid/clipboard-document',
        'copied' => '20/solid/clipboard-document-check',
        // For the planned Tailwind layout (T-033); not used by the Bootstrap layout yet.
        'menu' => '24/solid/bars-3',
        'close' => '20/solid/x-mark',
        'close-menu' => '24/solid/x-mark',
        'expand' => '20/solid/chevron-down',
        'caret' => '16/solid/chevron-down',
        // Set-up chooser options (T-050), next to the option's title: 24px.
        'authenticator-app' => '24/solid/qr-code',
        'security-key' => '24/solid/key',
        'selected' => '20/solid/check', // theme menu: the chosen item (T-041)
    ],

];
