{{-- The header brand, logo C2 (T-065, approved as is; T-066). The name is real text, so the
     link's accessible name is the tool name and it zooms, wraps and translates like text;
     the person-and-badge mark and the four dots are decorative inline SVGs (aria-hidden).
     Geometry follows the T-065 lockup, all in em of a 20px base: mark 1.8em (36px) square,
     text 1.3em (26px) Nunito 800 with its cap top kept where C had it, dots 0.2em with
     0.3em gaps under the text. Classes only (CSP: no style attributes).
     Colours: indigo-600 mark, indigo-500 dots, gray-900 text; dark mode indigo-400 and
     white. Forced colours: the shapes use currentColor, so they match the text (LinkText
     in the link, CanvasText in the plain span); the
     badge's cut-outs are masks, so they show the page colour rather than white shapes.
     Below 300px wide (e.g. 400% zoom on a narrow window) only the mark shows, and the
     text stays as the link's name (sr-only).
     <x-logo :name="$toolName" :href="url('/')" />   (no href: a plain span) --}}
@props(['name', 'href' => null])

@php
    // Mask ids: fixed ("logo"), so the page HTML is stable; a second logo in the same
    // request gets "logo-2" and so on (a counter on the current request).
    $count = (int) request()->attributes->get('logoCount', 0) + 1;
    request()->attributes->set('logoCount', $count);
    $id = $count === 1 ? 'logo' : "logo-{$count}";
    // Forced colours: the shapes follow the text (LinkText in the link, CanvasText in the
    // set-up-only span), via currentColor.
    $shape = 'fill-indigo-600 dark:fill-indigo-400 forced-colors:fill-current';
    $dot = 'block size-[0.2em] shrink-0 fill-indigo-500 dark:fill-indigo-400 forced-colors:fill-current';
    $tag = $href !== null ? 'a' : 'span';
@endphp

<{{ $tag }} @if ($href !== null) href="{{ $href }}" @endif
    {{ $attributes->class('inline-grid grid-cols-[auto_auto] grid-rows-[auto_auto] items-end gap-x-[0.3em] max-[18.75rem]:gap-x-0 text-[1.25rem] leading-none whitespace-nowrap text-gray-900 no-underline dark:text-white') }}>
    <svg class="row-span-2 block size-[1.8em] shrink-0" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
        <mask id="{{ $id }}-badge" maskUnits="userSpaceOnUse" x="0" y="0" width="32" height="32"><rect width="32" height="32" fill="#fff"/><circle cx="24" cy="24" r="9" fill="#000"/></mask>
        <mask id="{{ $id }}-check" maskUnits="userSpaceOnUse" x="0" y="0" width="32" height="32"><rect width="32" height="32" fill="#fff"/><path d="M20.4 24.3l2.4 2.4 4.6-5.1" stroke="#000" stroke-width="2.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></mask>
        <g class="{{ $shape }}" mask="url(#{{ $id }}-badge)"><circle cx="12" cy="9" r="6"/><path d="M2 32C2 23.6 6.5 19 12 19S22 23.6 22 32Z"/></g>
        <circle class="{{ $shape }}" mask="url(#{{ $id }}-check)" cx="24" cy="24" r="7.25"/>
    </svg>
    <span class="col-start-2 row-start-1 -mt-[0.0286em] -mb-[0.2022em] text-[1.3em] font-extrabold max-[18.75rem]:sr-only">{{ $name }}</span>
    <span class="col-start-2 row-start-2 mt-[0.2em] -ml-[0.0922em] flex h-[0.3em] items-center gap-[0.3em] max-[18.75rem]:hidden" aria-hidden="true">
        @for ($i = 0; $i < 4; $i++)
            <svg class="{{ $dot }}" viewBox="0 0 2 2" focusable="false"><circle cx="1" cy="1" r="1"/></svg>
        @endfor
    </span>
</{{ $tag }}>
