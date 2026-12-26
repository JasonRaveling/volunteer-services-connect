{{-- Modal dialog on native <dialog> (T-033 Part 3 #14, T-048 §4.16). Behaviour:
     resources/js/dialog.js. Open it with <button data-dialog-open="{id}" aria-haspopup="dialog">.
     <x-modal id="modal-about" title="About this tool" focus-title> … <x-slot:footer>…</x-slot:footer> </x-modal>
     focus-title: focus goes to the heading on open (content-only dialogs like About);
     otherwise put autofocus on the first field. Esc, the Close button and a backdrop click
     close it (static: no backdrop close); focus returns to the opener. A form inside must
     be the dialog's own (never the page form behind, A-25). Forced colours drop the
     backgrounds, so the dialog and its footer get a CanvasText edge there (T-112 review). --}}
@props(['id', 'title', 'focusTitle' => false, 'static' => false, 'footer' => null])

<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if ($static) data-dialog-static @endif
    {{ $attributes->class('m-auto max-h-[90dvh] w-[min(32rem,calc(100vw-2rem))] max-w-none overflow-y-auto rounded-lg border-0 forced-colors:border forced-colors:border-[CanvasText] bg-white p-0 text-gray-900 shadow-xl backdrop:bg-gray-500/75 dark:bg-gray-900 dark:text-gray-100 dark:backdrop:bg-gray-950/80') }}>
    <div class="flex items-start justify-between gap-4 px-4 pt-5 sm:px-6">
        <h2 id="{{ $id }}-title" class="m-0 text-base font-semibold" @if ($focusTitle) tabindex="-1" autofocus @endif>{{ $title }}</h2>
        <x-icon-button icon="close" label="Close dialog" data-dialog-close class="-mr-2 -mt-1" />
    </div>
    <div class="px-4 py-4 sm:px-6">
        {{ $slot }}
    </div>
    @if ($footer)
        <div class="flex flex-col-reverse gap-3 bg-gray-50 forced-colors:border-t forced-colors:border-[CanvasText] px-4 py-3 sm:flex-row sm:justify-end sm:px-6 dark:bg-gray-800">
            {{ $footer }}
        </div>
    @endif
</dialog>
