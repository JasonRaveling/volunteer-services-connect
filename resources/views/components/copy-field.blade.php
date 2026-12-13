{{-- Read-only value with an attached copy button (T-033 Part 3 #17, T-048 §4.20).
     <x-copy-field label="Subject" :value="$subject" /> (copy="…" to copy other text than shown;
     button-label="Copy …" for a fuller name; disabled for an empty value).
     resources/js/copy-buttons.js copies data-copy-text, sets data-state="copied|failed" for
     2s, adds visible "Copied" text and announces "{Thing} copied" in its live region (which
     exists before the first copy). The icon swaps to clipboard-document-check meanwhile. --}}
@props(['label', 'value', 'copy' => null, 'id' => null, 'buttonLabel' => null, 'disabled' => false])

@php
    $id ??= 'copy-'.\Illuminate\Support\Str::slug((string) $label);
    $copy ??= $value;
@endphp

<div {{ $attributes }}>
    <label for="{{ $id }}" class="tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">{{ $label }}</label>
    <div class="tw:mt-1 tw:flex tw:max-w-full tw:rounded-md">
        <input type="text" id="{{ $id }}" value="{{ $value }}" readonly
            size="{{ min(max(mb_strlen((string) $value) + 2, 6), 60) }}"
            class="tw:block tw:min-w-0 tw:flex-1 tw:rounded-l-md tw:rounded-r-none tw:border tw:border-gray-500 tw:bg-gray-50 tw:px-3 tw:py-1.5 tw:text-base tw:text-gray-900 tw:sm:flex-none tw:sm:text-sm/6 tw:dark:bg-gray-800 tw:dark:text-gray-100">
        <button type="button" data-copy-text="{{ $copy }}" aria-label="{{ $buttonLabel ?? 'Copy '.\Illuminate\Support\Str::lower((string) $label) }}" @disabled($disabled)
            class="tw:group tw:-ml-px tw:inline-flex tw:min-h-9 tw:min-w-9 tw:shrink-0 tw:cursor-pointer tw:items-center tw:justify-center tw:gap-x-1 tw:rounded-r-md tw:border tw:border-gray-500 tw:bg-white tw:px-2 tw:text-sm tw:font-medium tw:text-gray-600 tw:hover:bg-gray-50 tw:hover:text-gray-900 tw:disabled:cursor-not-allowed tw:disabled:opacity-50 tw:dark:bg-gray-900 tw:dark:text-gray-400 tw:dark:hover:bg-gray-800 tw:dark:hover:text-white tw:data-[state=copied]:text-green-800 tw:dark:data-[state=copied]:text-green-300 tw:data-[state=failed]:text-red-700 tw:dark:data-[state=failed]:text-red-400">
            <x-icon name="copy" class="tw:size-5 tw:group-data-[state=copied]:hidden" />
            <x-icon name="copied" class="tw:hidden tw:size-5 tw:group-data-[state=copied]:block" />
        </button>
    </div>
</div>
