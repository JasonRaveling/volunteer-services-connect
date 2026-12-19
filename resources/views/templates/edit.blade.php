@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
    <h1 class="m-0 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">Email templates</h1>
    <p class="mt-1 mb-6 text-base/7 text-gray-600 dark:text-gray-400">Customize your own copy of the two emails. These changes apply only to your account.</p>

    <x-error-summary class="mb-6" :fields="['boe_body' => 'boe-body', 'overseer_body' => 'overseer-body']" />

    <form method="POST" action="{{ route('templates.update') }}" class="m-0">
        @csrf
        @method('PUT')

        <div class="space-y-8">
            @foreach (['boe' => 'Bodies of Elders (approval request)', 'overseer' => 'Overseers (status update)'] as $type => $label)
                @php $template = $templates[$type]; @endphp
                <x-card :title="$label" :id="'template-'.$type" data-template="{{ $type }}">
                    <div class="space-y-6">
                        <x-input :name="$type.'_subject'" label="Subject" :value="$template->subject" required data-editor-subject />

                        <div role="group" aria-labelledby="{{ $type }}-tokens-label" aria-describedby="{{ $type }}-tokens-help">
                            <span id="{{ $type }}-tokens-label" class="block text-sm/6 font-medium text-gray-900 dark:text-gray-100">Insert variable</span>
                            <div class="mt-1 flex flex-wrap gap-2">
                                @foreach ($tokens as $token => $tokenLabel)
                                    <x-button size="sm" data-insert-token="{{ $token }}">{{ $tokenLabel }}</x-button>
                                @endforeach
                            </div>
                            <p id="{{ $type }}-tokens-help" class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400">Drops into the subject or body — whichever you last clicked in.</p>
                        </div>

                        <div>
                            <label class="block text-sm/6 font-medium text-gray-900 dark:text-gray-100" id="{{ $type }}-body-label" data-editor-body-label>Body</label>
                            @error($type.'_body')
                                <p id="{{ $type }}-body-error" data-editor-body-error class="mt-0 mb-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                            @enderror
                            {{-- Quill puts its toolbar before this element; both are themed in resources/css/app.css.
                                 old() holds the raw submitted input after a failed save, so sanitise it here too. --}}
                            <div class="mt-1">
                                <div data-editor-body>{!! \App\Support\TemplateSanitizer::clean(old($type.'_body', $template->body_html)) !!}</div>
                            </div>
                            <input type="hidden" name="{{ $type }}_body" data-editor-body-input>
                            <p class="mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400" id="{{ $type }}-body-hint" data-editor-body-hint>Tab moves to the next field. To nest a list item, use the indent buttons in the toolbar.</p>
                        </div>
                    </div>
                </x-card>
            @endforeach
        </div>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            <x-button variant="primary" type="submit">Save templates</x-button>
            <x-button variant="link" :href="route('dashboard')">Back to dashboard</x-button>
        </div>
    </form>
</div>
@endsection
