{{-- Framed email body (T-048 §4.20): a card whose header holds the label + a button that
     copies the body as rich text (copy-buttons.js: .copy-button → .email-section .email-text).
     Vars: $body (rendered HTML), $for (optional group name, so each copy button's name is
     unique: "Copy email text for Ely").
     The body uses fixed, email-safe colours (dark text), so only the BODY is a light island
     (data-theme="light" + its own bg/text colours): readable in dark mode and an accurate
     preview. The card and header still follow the app theme. --}}
@php $for = isset($for) && $for !== '' ? ' for '.$for : ''; @endphp

<div class="email-section tw:overflow-hidden tw:rounded-lg tw:bg-white tw:shadow-sm tw:ring-1 tw:ring-gray-200 tw:dark:bg-gray-900 tw:dark:ring-gray-800">
    <div class="tw:flex tw:items-center tw:justify-between tw:gap-2 tw:border-b tw:border-gray-200 tw:px-4 tw:py-2 tw:dark:border-gray-800">
        <span class="tw:text-sm tw:font-medium tw:text-gray-600 tw:dark:text-gray-400">Email text</span>
        <button type="button" class="copy-button tw:group tw:inline-flex tw:min-h-8 tw:min-w-8 tw:shrink-0 tw:cursor-pointer tw:items-center tw:justify-center tw:gap-x-1 tw:rounded-md tw:border-0 tw:bg-transparent tw:px-1.5 tw:text-sm tw:font-medium tw:text-gray-600 tw:hover:bg-gray-100 tw:hover:text-gray-900 tw:dark:text-gray-400 tw:dark:hover:bg-gray-800 tw:dark:hover:text-white tw:data-[state=copied]:text-green-800 tw:dark:data-[state=copied]:text-green-300 tw:data-[state=failed]:text-red-700 tw:dark:data-[state=failed]:text-red-400 tw:transition-colors tw:motion-reduce:transition-none"
            aria-label="Copy email text{{ $for }}">
            <x-icon name="copy" class="tw:size-5 tw:group-data-[state=copied]:hidden" />
            <x-icon name="copied" class="tw:hidden tw:size-5 tw:group-data-[state=copied]:block" />
        </button>
    </div>
    <div class="email-text tw:bg-white tw:p-4 tw:text-gray-900" data-theme="light" data-bs-theme="light">{!! $body !!}</div>
</div>
