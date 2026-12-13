@extends('layouts.app')

@section('content')
<div class="tw:mx-auto tw:max-w-4xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
    <h1 class="tw:m-0 tw:text-2xl tw:font-bold tw:tracking-tight tw:text-gray-900 tw:dark:text-white">Email templates</h1>
    <p class="tw:mt-1 tw:mb-6 tw:text-base/7 tw:text-gray-600 tw:dark:text-gray-400">Customize your own copy of the two emails. These changes apply only to your account.</p>

    <x-error-summary class="tw:mb-6" :fields="['boe_body' => 'boe-body', 'overseer_body' => 'overseer-body']" />

    <form method="POST" action="{{ route('templates.update') }}" class="tw:m-0">
        @csrf
        @method('PUT')

        <div class="tw:space-y-8">
            @foreach (['boe' => 'Bodies of Elders (approval request)', 'overseer' => 'Overseers (status update)'] as $type => $label)
                @php $template = $templates[$type]; @endphp
                <x-card :title="$label" :id="'template-'.$type" data-template="{{ $type }}">
                    <div class="tw:space-y-6">
                        <x-input :name="$type.'_subject'" label="Subject" :value="$template->subject" required data-editor-subject />

                        <div role="group" aria-labelledby="{{ $type }}-tokens-label" aria-describedby="{{ $type }}-tokens-help">
                            <span id="{{ $type }}-tokens-label" class="tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">Insert variable</span>
                            <div class="tw:mt-1 tw:flex tw:flex-wrap tw:gap-2">
                                @foreach ($tokens as $token => $tokenLabel)
                                    <x-button size="sm" data-insert-token="{{ $token }}">{{ $tokenLabel }}</x-button>
                                @endforeach
                            </div>
                            <p id="{{ $type }}-tokens-help" class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">Drops into the subject or body — whichever you last clicked in.</p>
                        </div>

                        <div>
                            <label class="tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100" id="{{ $type }}-body-label" data-editor-body-label>Body</label>
                            @error($type.'_body')
                                <p id="{{ $type }}-body-error" data-editor-body-error class="tw:mt-0 tw:mb-1 tw:text-sm tw:text-red-700 tw:dark:text-red-400">{{ $message }}</p>
                            @enderror
                            {{-- Quill puts its toolbar before this element; both are themed in resources/css/app.css.
                                 old() holds the raw submitted input after a failed save, so sanitise it here too. --}}
                            <div class="tw:mt-1">
                                <div data-editor-body>{!! \App\Support\TemplateSanitizer::clean(old($type.'_body', $template->body_html)) !!}</div>
                            </div>
                            <input type="hidden" name="{{ $type }}_body" data-editor-body-input>
                            <p class="tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400" id="{{ $type }}-body-hint" data-editor-body-hint>Tab moves to the next field. To nest a list item, use the indent buttons in the toolbar.</p>
                        </div>
                    </div>
                </x-card>
            @endforeach
        </div>

        <div class="tw:mt-8 tw:flex tw:flex-wrap tw:items-center tw:gap-3">
            <x-button variant="primary" type="submit">Save templates</x-button>
            <x-button variant="link" :href="route('dashboard')">Back to dashboard</x-button>
        </div>
    </form>
</div>
@endsection
