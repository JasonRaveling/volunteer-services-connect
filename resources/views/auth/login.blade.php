@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-md px-4 sm:px-6">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Log in</h1>

    {{-- After the idle sign-out (T-112, resources/js/idle-logout.js). The email field (focused
         on load) is described by it, so screen readers read it out with the field. --}}
    @php($signedOutIdle = request()->query('signed_out') === 'idle')
    @if ($signedOutIdle)
        @php($idleMinutes = max(1, (int) config('session.lifetime')))
        <x-alert id="signed-out-notice" class="mt-6" live>You were signed out after {{ trans_choice('{1} 1 minute|[2,*] :count minutes', $idleMinutes) }} of no activity.</x-alert>
    @endif

    @include('partials.stale-form-notice')

    <x-card class="mt-6">
        <form method="POST" action="{{ route('login') }}" class="space-y-6">
            @csrf

            <x-input name="email" type="email" label="Email address" required autocomplete="email" autofocus
                :aria-describedby="trim(($signedOutIdle ? 'signed-out-notice ' : '').(session(\App\Support\StaleFormRedirect::SESSION_KEY) ? 'stale-form-notice' : '')) ?: null" />
            <x-input name="password" type="password" label="Password" required autocomplete="current-password" />

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <x-button type="submit" variant="primary">Log in</x-button>
                @if (Route::has('password.request'))
                    <x-link :href="route('password.request')" class="text-sm">Forgot your password?</x-link>
                @endif
            </div>
        </form>
    </x-card>
</div>
@endsection
