<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- A distinct title per page (A-07). A view may set the page part with @section('title', '…'). --}}
    <title>{{ \App\Support\PageTitle::for(request()->route()?->getName(), $toolName ?? '', html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)) }}</title>
    {{-- Favicons (T-067): logo C's mark; rebuild with `node scripts/build-favicons.mjs`. --}}
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    {{-- Set the colour theme before paint to avoid a flash of the wrong theme.
         Inline scripts need the CSP nonce (App\Http\Middleware\SecurityHeaders). --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            try {
                var t = localStorage.getItem('theme') || 'auto';
                var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var resolved = t === 'auto' ? (dark ? 'dark' : 'light') : t;
                // data-theme drives Tailwind's dark: variant (resources/css/app.css).
                document.documentElement.setAttribute('data-theme', resolved);
                // The choice itself picks the Theme button's icon (T-051).
                document.documentElement.setAttribute('data-theme-choice', t);
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-gray-50 font-sans text-base text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
    {{-- Skip link (A-08): first focusable element, shown on focus (T-048 §4.2). --}}
    <a class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-indigo-600 focus:px-3 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:no-underline" href="#main">Skip to main content</a>

    @php
        // Desktop: underline bar for the current page; stacked (< lg): left bar. Not colour alone.
        // Forced colours paint transparent borders in the text colour, so there the bar is
        // Canvas (invisible) on other links and Highlight on the current one (T-047).
        $navLink = 'flex items-center border-0 border-solid border-l-4 py-2 pl-3 pr-4 text-base font-medium no-underline transition-colors motion-reduce:transition-none '
            .'lg:border-l-0 lg:border-b-2 lg:px-1 lg:pt-1 lg:pb-0 lg:text-sm '
            .'border-transparent text-gray-600 hover:border-gray-300 hover:bg-gray-50 hover:text-gray-900 lg:hover:bg-transparent dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800 dark:hover:text-white lg:dark:hover:bg-transparent '
            .'aria-[current=page]:border-indigo-600 aria-[current=page]:bg-indigo-50 aria-[current=page]:text-indigo-700 lg:aria-[current=page]:bg-transparent lg:aria-[current=page]:text-gray-900 '
            .'dark:aria-[current=page]:border-indigo-400 dark:aria-[current=page]:bg-indigo-950 dark:aria-[current=page]:text-indigo-300 lg:dark:aria-[current=page]:bg-transparent lg:dark:aria-[current=page]:text-white '
            .'forced-colors:border-[Canvas] forced-colors:aria-[current=page]:border-[Highlight]';
        $navItems = [];
        // Forced two-factor set-up: every other page would bounce to the chooser, so don't
        // offer them (T-038/T-042). Only About, Theme and Log out stay.
        $setupOnly = auth()->user()?->mustSetUpTwoFactor() ?? false;
        if (auth()->check() && ! $setupOnly) {
            $navItems = [
                ['Emails', route('dashboard'), request()->routeIs('dashboard')],
                ['Volunteers', route('volunteers.index'), request()->routeIs('volunteers.*')],
                ['Departments', route('departments.index'), request()->routeIs('departments.*')],
                ['Congregations', route('congregations.index'), request()->routeIs('congregations.*')],
                ['Activity', route('activity.index'), request()->routeIs('activity.*')],
            ];
            if (Gate::allows('admin')) {
                $navItems[] = ['Users', route('users.index'), request()->routeIs('users.*')];
                $navItems[] = ['Settings', route('settings.edit'), request()->routeIs('settings.*')];
            }
        }
    @endphp

    <div id="app" class="flex min-h-screen flex-col">
        <header class="border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <nav aria-label="Main" class="mx-auto max-w-7xl px-4 sm:px-6 lg:flex lg:h-16 lg:gap-x-8 lg:px-8">
                <div class="flex h-16 items-center justify-between gap-4 lg:h-auto">
                    {{-- Logo C2 (T-066); the link's name is the tool name, as text. --}}
                    @if ($setupOnly)
                        <x-logo :name="$toolName" />
                    @else
                        <x-logo :name="$toolName" :href="url('/')" />
                    @endif

                    <button type="button" class="group inline-flex items-center justify-center rounded-md border-0 bg-transparent p-2 text-gray-600 cursor-pointer hover:bg-gray-100 hover:text-gray-900 lg:hidden dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white"
                        aria-controls="main-nav" aria-expanded="false" data-disclosure="nav">
                        <span class="sr-only">{{ __('Toggle navigation') }}</span>
                        <x-icon name="menu" class="size-6 group-aria-expanded:hidden" />
                        <x-icon name="close-menu" class="hidden size-6 group-aria-expanded:block" />
                    </button>
                </div>

                {{-- One set of links for every width (no duplicate menus). Below lg it's the
                     toggle's panel: display:none while closed, so its links leave the Tab
                     order (T-040 review). disclosure.js never sets `hidden` on nav panels. --}}
                <div id="main-nav" data-state="closed"
                    class="hidden max-lg:data-[state=open]:block border-t border-gray-200 pb-3 dark:border-gray-800 lg:flex lg:flex-1 lg:items-stretch lg:justify-between lg:border-t-0 lg:pb-0">
                    {{-- Only with links: signed out and forced 2FA set-up have none, and an empty
                         list is announced as "list, 0 items" (T-075). --}}
                    @if ($navItems)
                        <ul role="list" class="m-0 list-none space-y-1 p-0 pt-2 lg:flex lg:gap-x-8 lg:space-y-0 lg:pt-0">
                            @foreach ($navItems as [$text, $url, $current])
                                <li class="lg:flex">
                                    <a href="{{ $url }}" class="{{ $navLink }}" @if ($current) aria-current="page" @endif>{{ $text }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    {{-- The divider above the tools only when nav links sit above it; otherwise the panel's own
                         top border is the only line (T-075 review). --}}
                    <ul role="list" class="relative m-0 {{ $navItems ? 'mt-3 border-t border-gray-200 dark:border-gray-800' : '' }} flex list-none flex-wrap items-center gap-2 p-0 pt-3 lg:mt-0 lg:ml-auto lg:flex-nowrap lg:gap-x-4 lg:border-t-0 lg:pt-0">
                        {{-- Theme switcher (light / dark / auto), resources/js/theme.js (T-051): an
                             icon-only menu button showing the current choice. The icon follows
                             <html data-theme-choice> (set before paint, so it never flashes); the
                             name is the sr-only text, "Theme: Dark", kept current by theme.js. --}}
                        <li>
                            <x-dropdown id="theme-menu" align="nav" :caret="false"
                                trigger-class="inline-flex size-9 items-center justify-center rounded-md border-0 bg-transparent text-gray-600 hover:bg-gray-100 hover:text-gray-900 aria-expanded:bg-gray-100 aria-expanded:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white dark:aria-expanded:bg-gray-800 dark:aria-expanded:text-white forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText]">
                                <x-slot:trigger>
                                    <x-icon name="theme-light" class="hidden size-5 in-data-[theme-choice=light]:block" data-theme-icon="light" />
                                    <x-icon name="theme-dark" class="hidden size-5 in-data-[theme-choice=dark]:block" data-theme-icon="dark" />
                                    <x-icon name="theme-auto" class="block size-5 in-data-[theme-choice=dark]:hidden in-data-[theme-choice=light]:hidden" data-theme-icon="auto" />
                                    <span class="sr-only" data-theme-current>Theme: Auto</span>
                                </x-slot:trigger>
                                <x-dropdown.item icon="theme-light" data-theme-value="light" aria-pressed="false" data-disclosure-close>Light</x-dropdown.item>
                                <x-dropdown.item icon="theme-dark" data-theme-value="dark" aria-pressed="false" data-disclosure-close>Dark</x-dropdown.item>
                                <x-dropdown.item icon="theme-auto" data-theme-value="auto" aria-pressed="false" data-disclosure-close>Auto</x-dropdown.item>
                            </x-dropdown>
                        </li>

                        <li>
                            <button type="button" data-dialog-open="modal-about" aria-haspopup="dialog"
                                class="inline-flex min-h-9 items-center rounded-md border-0 bg-transparent px-2 py-1 text-sm font-medium text-gray-700 cursor-pointer hover:text-gray-900 dark:text-gray-300 dark:hover:text-white">About</button>
                        </li>

                        @auth
                            <li>
                                <x-dropdown id="user-menu" align="nav">
                                    <x-slot:trigger>{{ Auth::user()->name }}</x-slot:trigger>
                                    @unless ($setupOnly)
                                        <x-dropdown.item :href="route('profile.edit')" :current="request()->routeIs('profile.*')">{{ __('Profile') }}</x-dropdown.item>
                                        <x-dropdown.item :href="route('templates.edit')" :current="request()->routeIs('templates.*')">Email templates</x-dropdown.item>
                                        <x-dropdown.divider />
                                    @endunless
                                    {{-- A real submit button: the CSP blocks inline onclick handlers. --}}
                                    <x-dropdown.item type="submit" form="logout-form">Log out</x-dropdown.item>
                                </x-dropdown>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" hidden>@csrf</form>
                            </li>
                        @else
                            <li>
                                <a class="inline-flex min-h-9 items-center px-2 text-sm font-medium text-gray-700 no-underline hover:text-gray-900 dark:text-gray-300 dark:hover:text-white" href="{{ route('login') }}">Log in</a>
                            </li>
                        @endauth
                    </ul>
                </div>
            </nav>
        </header>

        <main id="main" class="flex-1 py-8 focus:outline-none" tabindex="-1">
            @foreach (['status' => 'success', 'error' => 'danger'] as $key => $type)
                @if (session($key))
                    <div class="mx-auto mb-6 max-w-7xl px-4 sm:px-6 lg:px-8">
                        <x-alert :type="$type" live dismissible>{{ session($key) }}</x-alert>
                    </div>
                @endif
            @endforeach
            @yield('content')
        </main>

        <footer class="mt-auto border-t border-gray-200 bg-white py-4 dark:border-gray-800 dark:bg-gray-900">
            <div class="mx-auto max-w-7xl px-4 text-sm text-gray-600 sm:px-6 lg:px-8 dark:text-gray-400">
                {{ $toolName }}
            </div>
        </footer>
    </div>

    <x-modal id="modal-about" title="About this tool" focus-title>
        {{-- T-055: what the app does (checked against the code; it prepares email text to copy,
             it doesn't send email), then this app's licence and the Font Awesome credit
             (CC BY 4.0, Q-019), which must stay last. --}}
        <div class="space-y-3 text-sm/6">
            <p>{{ $toolName }} helps the convention's volunteer desk keep track of volunteers, the congregations they come from and the departments they serve in.</p>
            <p>You can:</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Prepare an email for each congregation's body of elders, asking them to approve its volunteers.</li>
                <li>Prepare an email for each department's overseers, listing their volunteers and where each one stands.</li>
                <li>Share a read-only link to a department's volunteer list, so an overseer can check it without signing in.</li>
            </ul>
            <p>The emails aren't sent from here: copy the text into your own email program.</p>
        </div>
        <div class="mt-5 space-y-1 border-t border-gray-200 pt-4 text-xs/5 text-gray-600 dark:border-gray-700 dark:text-gray-400">
            {{-- T-056: the links follow config('ivs.repository_url'); empty hides them. --}}
            @php($repo = config('ivs.repository_url'))
            @if ($repo)
                <p>© 2025 Jason Raveling. <x-link :href="$repo">Source code</x-link> on GitHub, released under the <x-link :href="$repo.'/blob/main/LICENSE'">MIT License</x-link>.</p>
            @else
                <p>© 2025 Jason Raveling. Released under the MIT License.</p>
            @endif
            <p>Icons by <x-link href="https://fontawesome.com">Font Awesome Free</x-link>, licensed under <x-link href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</x-link>.</p>
        </div>
    </x-modal>

    {{-- Page-level modals that must live outside any <form> (e.g. volunteer quick-add). --}}
    @stack('modals')
</body>
</html>
