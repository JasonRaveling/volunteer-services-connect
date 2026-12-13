<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- A distinct title per page (A-07). A view may set the page part with @section('title', '…'). --}}
    <title>{{ \App\Support\PageTitle::for(request()->route()?->getName(), $toolName ?? '', html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)) }}</title>

    {{-- Set the colour theme before paint to avoid a flash of the wrong theme.
         Inline scripts need the CSP nonce (App\Http\Middleware\SecurityHeaders). --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            try {
                var t = localStorage.getItem('theme') || 'auto';
                var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var resolved = t === 'auto' ? (dark ? 'dark' : 'light') : t;
                // data-theme drives Tailwind's dark: variant; data-bs-theme Bootstrap's (until phase 5).
                document.documentElement.setAttribute('data-theme', resolved);
                document.documentElement.setAttribute('data-bs-theme', resolved);
            } catch (e) {}
        })();
    </script>

    @vite(['resources/sass/app.scss', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="tw:min-h-full tw:bg-gray-50 tw:font-sans tw:text-base tw:text-gray-900 tw:antialiased tw:dark:bg-gray-950 tw:dark:text-gray-100">
    {{-- Skip link (A-08): first focusable element, shown on focus (T-048 §4.2). --}}
    <a class="tw:sr-only tw:focus:not-sr-only tw:focus:absolute tw:focus:left-2 tw:focus:top-2 tw:focus:z-50 tw:focus:rounded-md tw:focus:bg-indigo-600 tw:focus:px-3 tw:focus:py-2 tw:focus:text-sm tw:focus:font-semibold tw:focus:text-white tw:focus:no-underline" href="#main">Skip to main content</a>

    @php
        // Desktop: underline bar for the current page; stacked (< lg): left bar. Not colour alone.
        $navLink = 'tw:flex tw:items-center tw:border-0 tw:border-solid tw:border-l-4 tw:py-2 tw:pl-3 tw:pr-4 tw:text-base tw:font-medium tw:no-underline tw:transition-colors tw:motion-reduce:transition-none '
            .'tw:lg:border-l-0 tw:lg:border-b-2 tw:lg:px-1 tw:lg:pt-1 tw:lg:pb-0 tw:lg:text-sm '
            .'tw:border-transparent tw:text-gray-600 tw:hover:border-gray-300 tw:hover:bg-gray-50 tw:hover:text-gray-900 tw:lg:hover:bg-transparent tw:dark:text-gray-400 tw:dark:hover:border-gray-600 tw:dark:hover:bg-gray-800 tw:dark:hover:text-white tw:lg:dark:hover:bg-transparent '
            .'tw:aria-[current=page]:border-indigo-600 tw:aria-[current=page]:bg-indigo-50 tw:aria-[current=page]:text-indigo-700 tw:lg:aria-[current=page]:bg-transparent tw:lg:aria-[current=page]:text-gray-900 '
            .'tw:dark:aria-[current=page]:border-indigo-400 tw:dark:aria-[current=page]:bg-indigo-950 tw:dark:aria-[current=page]:text-indigo-300 tw:lg:dark:aria-[current=page]:bg-transparent tw:lg:dark:aria-[current=page]:text-white';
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

    <div id="app" class="tw:flex tw:min-h-screen tw:flex-col">
        <header class="tw:border-b tw:border-gray-200 tw:bg-white tw:dark:border-gray-800 tw:dark:bg-gray-900">
            <nav aria-label="Main" class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:flex tw:lg:h-16 tw:lg:gap-x-8 tw:lg:px-8">
                <div class="tw:flex tw:h-16 tw:items-center tw:justify-between tw:gap-4 tw:lg:h-auto">
                    @if ($setupOnly)
                        <span class="tw:text-base tw:font-semibold tw:text-gray-900 tw:dark:text-white">{{ $toolName }}</span>
                    @else
                        <a class="tw:text-base tw:font-semibold tw:text-gray-900 tw:no-underline tw:dark:text-white" href="{{ url('/') }}">{{ $toolName }}</a>
                    @endif

                    <button type="button" class="tw:group tw:inline-flex tw:items-center tw:justify-center tw:rounded-md tw:border-0 tw:bg-transparent tw:p-2 tw:text-gray-600 tw:cursor-pointer tw:hover:bg-gray-100 tw:hover:text-gray-900 tw:lg:hidden tw:dark:text-gray-400 tw:dark:hover:bg-gray-800 tw:dark:hover:text-white"
                        aria-controls="main-nav" aria-expanded="false" data-disclosure="nav">
                        <span class="tw:sr-only">{{ __('Toggle navigation') }}</span>
                        <x-icon name="menu" class="tw:size-6 tw:group-aria-expanded:hidden" />
                        <x-icon name="close-menu" class="tw:hidden tw:size-6 tw:group-aria-expanded:block" />
                    </button>
                </div>

                {{-- One set of links for every width (no duplicate menus). Below lg it's the
                     toggle's panel: display:none while closed, so its links leave the Tab
                     order (T-040 review). disclosure.js never sets `hidden` on nav panels. --}}
                <div id="main-nav" data-state="closed"
                    class="tw:hidden tw:max-lg:data-[state=open]:block tw:border-t tw:border-gray-200 tw:pb-3 tw:dark:border-gray-800 tw:lg:flex tw:lg:flex-1 tw:lg:items-stretch tw:lg:justify-between tw:lg:border-t-0 tw:lg:pb-0">
                    <ul role="list" class="tw:m-0 tw:list-none tw:space-y-1 tw:p-0 tw:pt-2 tw:lg:flex tw:lg:gap-x-8 tw:lg:space-y-0 tw:lg:pt-0">
                        @foreach ($navItems as [$text, $url, $current])
                            <li class="tw:lg:flex">
                                <a href="{{ $url }}" class="{{ $navLink }}" @if ($current) aria-current="page" @endif>{{ $text }}</a>
                            </li>
                        @endforeach
                    </ul>

                    <ul role="list" class="tw:relative tw:m-0 tw:mt-3 tw:flex tw:list-none tw:flex-wrap tw:items-center tw:gap-2 tw:border-t tw:border-gray-200 tw:p-0 tw:pt-3 tw:dark:border-gray-800 tw:lg:mt-0 tw:lg:flex-nowrap tw:lg:gap-x-4 tw:lg:border-t-0 tw:lg:pt-0">
                        <li>
                            <button type="button" data-dialog-open="modal-about" aria-haspopup="dialog"
                                class="tw:inline-flex tw:min-h-9 tw:items-center tw:rounded-md tw:border-0 tw:bg-transparent tw:px-2 tw:py-1 tw:text-sm tw:font-medium tw:text-gray-700 tw:cursor-pointer tw:hover:text-gray-900 tw:dark:text-gray-300 tw:dark:hover:text-white">About</button>
                        </li>

                        {{-- Theme switcher (light / dark / auto), resources/js/theme.js. --}}
                        <li>
                            <x-dropdown id="theme-menu" align="nav">
                                <x-slot:trigger>Theme<span class="tw:sr-only" data-theme-current>: Auto</span></x-slot:trigger>
                                <x-dropdown.item icon="theme-light" data-theme-value="light" aria-pressed="false" data-disclosure-close>Light</x-dropdown.item>
                                <x-dropdown.item icon="theme-dark" data-theme-value="dark" aria-pressed="false" data-disclosure-close>Dark</x-dropdown.item>
                                <x-dropdown.item icon="theme-auto" data-theme-value="auto" aria-pressed="false" data-disclosure-close>Auto</x-dropdown.item>
                            </x-dropdown>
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
                                <a class="tw:inline-flex tw:min-h-9 tw:items-center tw:px-2 tw:text-sm tw:font-medium tw:text-gray-700 tw:no-underline tw:hover:text-gray-900 tw:dark:text-gray-300 tw:dark:hover:text-white" href="{{ route('login') }}">Log in</a>
                            </li>
                        @endauth
                    </ul>
                </div>
            </nav>
        </header>

        <main id="main" class="tw:flex-1 tw:py-8 tw:focus:outline-none" tabindex="-1">
            @foreach (['status' => 'success', 'error' => 'danger'] as $key => $type)
                @if (session($key))
                    <div class="tw:mx-auto tw:mb-6 tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
                        <x-alert :type="$type" live dismissible>{{ session($key) }}</x-alert>
                    </div>
                @endif
            @endforeach
            @yield('content')
        </main>

        <footer class="tw:mt-auto tw:border-t tw:border-gray-200 tw:bg-white tw:py-4 tw:dark:border-gray-800 tw:dark:bg-gray-900">
            <div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:text-sm tw:text-gray-600 tw:sm:px-6 tw:lg:px-8 tw:dark:text-gray-400">
                {{ $toolName }}
            </div>
        </footer>
    </div>

    <x-modal id="modal-about" title="About this tool" focus-title>
        <p class="tw:m-0 tw:text-sm/6">
            {{ $toolName }} manages volunteers and
            generates approval and status emails for departments and congregations.
        </p>
    </x-modal>

    {{-- Page-level modals that must live outside any <form> (e.g. volunteer quick-add). --}}
    @stack('modals')
</body>
</html>
