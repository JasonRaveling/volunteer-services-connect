{{-- Idle sign-out warning (T-112): resources/js/idle-logout.js opens it shortly before
     the session's idle lifetime (config session.lifetime) runs out, and at the end signs
     out and goes to the login page. Activity in any tab of the app counts. Any way of
     closing it (the button, Esc, the Close icon) counts as "stay signed in"; "Sign out now"
     signs out at once (plain login page, no idle notice). --}}
@php
    $idleLifetime = max(60, (int) config('session.lifetime') * 60);
    $idleWarn = min(120, intdiv($idleLifetime, 2));
    $idleWarnText = $idleWarn % 60 === 0
        ? trans_choice('{1} 1 minute|[2,*] :count minutes', intdiv($idleWarn, 60))
        : $idleWarn.' seconds';
@endphp
<x-modal id="idle-timeout" title="Are you still there?" static role="alertdialog" aria-describedby="idle-timeout-message"
    data-idle-timeout data-lifetime="{{ $idleLifetime }}" data-warn="{{ $idleWarn }}"
    data-keep-alive-url="{{ route('session.keep-alive') }}" data-logout-url="{{ route('logout') }}"
    data-login-url="{{ route('login', ['signed_out' => 'idle']) }}" data-signed-out-url="{{ route('login') }}">
    {{-- The JS replaces "in 2 minutes" with the clock time ("at 3:42 PM") when it opens. --}}
    <p id="idle-timeout-message" class="m-0 text-sm/6">For your security, you'll be signed out <span data-idle-deadline>in {{ $idleWarnText }}</span> because there's been no activity. Anything you haven't saved will be lost.</p>
    <x-slot:footer>
        {{-- Sign out now (the human, T-112): POSTs /logout from the JS and signs out every tab. --}}
        <x-button variant="secondary" data-idle-signout>Sign out now</x-button>
        <x-button variant="primary" data-idle-stay autofocus>Stay signed in</x-button>
    </x-slot:footer>
</x-modal>
