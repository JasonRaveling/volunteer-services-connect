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

{{-- The button has a real 1px border (not a ring), so it keeps its boundary in forced colours (T-047). --}}
<div {{ $attributes }}>
    <label for="{{ $id }}" class="block text-sm/6 font-medium text-gray-900 dark:text-gray-100">{{ $label }}</label>
    <div class="mt-1 flex max-w-full rounded-md">
        <input type="text" id="{{ $id }}" value="{{ $value }}" readonly
            size="{{ min(max(mb_strlen((string) $value) + 2, 6), 60) }}"
            class="block min-w-0 flex-1 rounded-l-md rounded-r-none border border-gray-500 bg-gray-50 px-3 py-1.5 text-base text-gray-900 sm:flex-none sm:text-sm/6 dark:bg-gray-800 dark:text-gray-100">
        <button type="button" data-copy-text="{{ $copy }}" aria-label="{{ $buttonLabel ?? 'Copy '.\Illuminate\Support\Str::lower((string) $label) }}" @disabled($disabled)
            class="group -ml-px inline-flex min-h-9 min-w-9 shrink-0 cursor-pointer items-center justify-center gap-x-1 rounded-r-md border border-solid border-gray-500 bg-white px-2 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white data-[state=copied]:text-green-800 dark:data-[state=copied]:text-green-300 data-[state=failed]:text-red-700 dark:data-[state=failed]:text-red-400">
            <x-icon name="copy" class="size-5 group-data-[state=copied]:hidden" />
            <x-icon name="copied" class="hidden size-5 group-data-[state=copied]:block" />
        </button>
    </div>
</div>
