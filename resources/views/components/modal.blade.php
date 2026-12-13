{{-- Modal dialog on native <dialog> (T-033 Part 3 #14, T-048 §4.16). Behaviour:
     resources/js/dialog.js. Open it with <button data-dialog-open="{id}" aria-haspopup="dialog">.
     <x-modal id="modal-about" title="About this tool" focus-title> … <x-slot:footer>…</x-slot:footer> </x-modal>
     focus-title: focus goes to the heading on open (content-only dialogs like About);
     otherwise put autofocus on the first field. Esc, the Close button and a backdrop click
     close it (static: no backdrop close); focus returns to the opener. A form inside must
     be the dialog's own (never the page form behind, A-25). --}}
@props(['id', 'title', 'focusTitle' => false, 'static' => false, 'footer' => null])

<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if ($static) data-dialog-static @endif
    {{ $attributes->class('tw:m-auto tw:max-h-[90dvh] tw:w-[min(32rem,calc(100vw-2rem))] tw:max-w-none tw:overflow-y-auto tw:rounded-lg tw:border-0 tw:bg-white tw:p-0 tw:text-gray-900 tw:shadow-xl tw:backdrop:bg-gray-500/75 tw:dark:bg-gray-900 tw:dark:text-gray-100 tw:dark:backdrop:bg-gray-950/80') }}>
    <div class="tw:flex tw:items-start tw:justify-between tw:gap-4 tw:px-4 tw:pt-5 tw:sm:px-6">
        <h2 id="{{ $id }}-title" class="tw:m-0 tw:text-base tw:font-semibold" @if ($focusTitle) tabindex="-1" autofocus @endif>{{ $title }}</h2>
        <x-icon-button icon="close" label="Close dialog" data-dialog-close class="tw:-mr-2 tw:-mt-1" />
    </div>
    <div class="tw:px-4 tw:py-4 tw:sm:px-6">
        {{ $slot }}
    </div>
    @if ($footer)
        <div class="tw:flex tw:flex-col-reverse tw:gap-3 tw:bg-gray-50 tw:px-4 tw:py-3 tw:sm:flex-row tw:sm:justify-end tw:sm:px-6 tw:dark:bg-gray-800">
            {{ $footer }}
        </div>
    @endif
</dialog>
