<?php

/*
|--------------------------------------------------------------------------
| UI icons (<x-icon name="…" />), T-031, T-053
|--------------------------------------------------------------------------
|
| Views use semantic names ("edit", "delete"…). This map turns them into
| Font Awesome Free 7 icons (CC BY 4.0, Fonticons, Inc.) from the pinned
| `@fortawesome/fontawesome-free` npm package (its fixed-width "svgs-full"
| files). The SVGs are copied into resources/icons/fontawesome/ so
| production needs no node_modules: after changing the map, run
| `php artisan icons:sync`. Size comes from the view (size-4/5/6 or 1em).
|
*/

return [

    // semantic name => '<solid|regular>/<icon>'. Solid throughout, like the previous
    // Heroicons set. Names from the designer-tester's T-033 Part 1; FA icons from T-053.
    'map' => [
        'edit' => 'solid/pen-to-square', // T-049
        'delete' => 'solid/trash',
        'add' => 'solid/plus',
        'add-inline' => 'solid/plus',
        'back' => 'solid/arrow-left',
        'changed-to' => 'solid/arrow-right',
        'page-previous' => 'solid/arrow-left', // pagination (T-043)
        'page-next' => 'solid/arrow-right',
        'on' => 'solid/check',
        'status-waiting' => 'solid/clock',
        'status-denied' => 'solid/circle-xmark',
        'status-approved' => 'solid/circle-check',
        'view-table' => 'solid/table', // share page list/table toggle (T-095)
        'view-list' => 'solid/list',
        'congregation-unknown' => 'solid/circle-exclamation', // share table, Option C (T-105)
        'theme-light' => 'solid/sun',
        'theme-dark' => 'solid/moon',
        'theme-auto' => 'solid/circle-half-stroke', // T-053: the human's choice
        'copy' => 'solid/copy',
        'copied' => 'solid/clipboard-check',
        'menu' => 'solid/bars',
        'close' => 'solid/xmark',
        'close-menu' => 'solid/xmark',
        'expand' => 'solid/chevron-down',
        'caret' => 'solid/chevron-down',
        // Set-up chooser options (T-050), next to the option's title.
        'authenticator-app' => 'solid/qrcode',
        'security-key' => 'solid/key',
        'selected' => 'solid/check', // theme menu: the chosen item (T-041)
        // Emails page (T-086): the assigned user, and "Contacted on" save results.
        'assignee' => 'solid/user',
        'saved' => 'solid/circle-check',
        'save-failed' => 'solid/circle-exclamation',
    ],

];
