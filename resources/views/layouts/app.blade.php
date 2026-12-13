<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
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
                document.documentElement.setAttribute('data-bs-theme', t === 'auto' ? (dark ? 'dark' : 'light') : t);
            } catch (e) {}
        })();
    </script>

    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body>
    {{-- Skip link (A-08): first focusable element, shown on focus. --}}
    <a class="visually-hidden-focusable btn btn-primary position-absolute top-0 start-0 m-2 z-3" href="#main">Skip to main content</a>

    <div id="app" class="d-flex flex-column min-vh-100">
        <header>
            <nav class="navbar navbar-expand-lg bg-body-tertiary" aria-label="Main">
                <div class="container">
                    <a class="navbar-brand" href="{{ url('/') }}">{{ $toolName }}</a>

                    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav" aria-controls="main-nav" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                        <span class="navbar-toggler-icon"></span>
                    </button>

                    <div class="collapse navbar-collapse" id="main-nav">
                        {{-- Primary navigation; management sections are added in later phases. --}}
                        <ul class="navbar-nav me-auto">
                            @auth
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Emails</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('volunteers.*') ? 'active' : '' }}" href="{{ route('volunteers.index') }}">Volunteers</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('departments.*') ? 'active' : '' }}" href="{{ route('departments.index') }}">Departments</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('congregations.*') ? 'active' : '' }}" href="{{ route('congregations.index') }}">Congregations</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('activity.*') ? 'active' : '' }}" href="{{ route('activity.index') }}">Activity</a>
                                </li>
                                @can('admin')
                                    <li class="nav-item">
                                        <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">Users</a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}" href="{{ route('settings.edit') }}">Settings</a>
                                    </li>
                                @endcan
                            @endauth
                        </ul>

                        <ul class="navbar-nav ms-auto align-items-lg-center">
                            <li class="nav-item">
                                <a class="nav-link" role="button" href="#" data-bs-toggle="modal" data-bs-target="#modal-about">About</a>
                            </li>

                            {{-- Theme switcher (light / dark / auto). --}}
                            <li class="nav-item dropdown">
                                <button id="theme-menu" class="btn btn-link nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Toggle theme') }}">
                                    Theme
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="theme-menu">
                                    <li><button type="button" class="dropdown-item" data-bs-theme-value="light"><x-icon name="theme-light" class="me-2" />Light</button></li>
                                    <li><button type="button" class="dropdown-item" data-bs-theme-value="dark"><x-icon name="theme-dark" class="me-2" />Dark</button></li>
                                    <li><button type="button" class="dropdown-item" data-bs-theme-value="auto"><x-icon name="theme-auto" class="me-2" />Auto</button></li>
                                </ul>
                            </li>

                            @auth
                                <li class="nav-item dropdown">
                                    <a id="user-menu" class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        {{ Auth::user()->name }}
                                    </a>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="user-menu">
                                        <li>
                                            <a class="dropdown-item {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.edit') }}">{{ __('Profile') }}</a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item {{ request()->routeIs('templates.*') ? 'active' : '' }}" href="{{ route('templates.edit') }}">Email templates</a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            {{-- A real submit button: the CSP blocks inline onclick handlers. --}}
                                            <button type="submit" form="logout-form" class="dropdown-item">{{ __('Logout') }}</button>
                                        </li>
                                    </ul>
                                </li>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
                            @else
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                                </li>
                            @endauth
                        </ul>
                    </div>
                </div>
            </nav>
        </header>

        <main id="main" class="py-4 flex-grow-1" tabindex="-1">
            @if (session('status'))
                <div class="container">
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                </div>
            @endif
            @if (session('error'))
                <div class="container">
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                </div>
            @endif
            @yield('content')
        </main>

        <footer class="bg-body-tertiary border-top py-3 mt-auto">
            <div class="container small text-body-secondary">
                {{ $toolName }}
            </div>
        </footer>
    </div>

    {{-- About modal --}}
    <div class="modal fade" id="modal-about" tabindex="-1" aria-labelledby="modal-about-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="modal-about-title">About this tool</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0">
                        {{ $toolName }} manages volunteers and
                        generates approval and status emails for departments and congregations.
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- Page-level modals that must live outside any <form> (e.g. volunteer quick-add). --}}
    @stack('modals')
</body>
</html>
