{{-- Framed email body (T-048 §4.20): a card whose header holds the label + a button that
     copies the body as rich text (copy-buttons.js: .copy-button → .email-section .email-text).
     Vars: $body (rendered HTML), $for (optional group name, so each copy button's name is
     unique: "Copy email text for Ely").
     The body uses fixed, email-safe colours (dark text), so only the BODY is a light island
     (data-theme="light" + its own bg/text colours): readable in dark mode and an accurate
     preview. The card and header still follow the app theme. --}}
@php $for = isset($for) && $for !== '' ? ' for '.$for : ''; @endphp

<div class="email-section overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
    <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-4 py-2 dark:border-gray-800">
        <span class="text-sm font-medium text-gray-600 dark:text-gray-400">Email text</span>
        <button type="button" class="copy-button group inline-flex min-h-8 min-w-8 shrink-0 cursor-pointer items-center justify-center gap-x-1 rounded-md border-0 bg-transparent px-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white data-[state=copied]:text-green-800 dark:data-[state=copied]:text-green-300 data-[state=failed]:text-red-700 dark:data-[state=failed]:text-red-400 transition-colors motion-reduce:transition-none"
            aria-label="Copy email text{{ $for }}">
            <x-icon name="copy" class="size-5 group-data-[state=copied]:hidden" />
            <x-icon name="copied" class="hidden size-5 group-data-[state=copied]:block" />
        </button>
    </div>
    <div class="email-text bg-white p-4 text-gray-900" data-theme="light">{!! $body !!}</div>
</div>
