@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-1">Email templates</h1>
    <p class="text-body-secondary">Customize your own copy of the two emails. These changes apply only to your account.</p>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('templates.update') }}">
        @csrf
        @method('PUT')

        @foreach (['boe' => 'Bodies of Elders (approval request)', 'overseer' => 'Overseers (status update)'] as $type => $label)
            @php $template = $templates[$type]; @endphp
            <div class="card mb-4" data-template="{{ $type }}">
                <div class="card-header"><strong>{{ $label }}</strong></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="{{ $type }}_subject">Subject</label>
                        <input type="text" id="{{ $type }}_subject" name="{{ $type }}_subject" class="form-control"
                            value="{{ old($type.'_subject', $template->subject) }}" required data-editor-subject>
                    </div>

                    <div class="mb-2">
                        <span class="form-label me-2">Insert variable:</span>
                        @foreach ($tokens as $token => $tokenLabel)
                            <button type="button" class="btn btn-sm btn-outline-secondary mb-1" data-insert-token="{{ $token }}">{{ $tokenLabel }}</button>
                        @endforeach
                        <div class="form-text">Drops into the subject or body — whichever you last clicked in.</div>
                    </div>

                    <div>
                        <label class="form-label" id="{{ $type }}-body-label" data-editor-body-label>Body</label>
                        {{-- old() holds the raw submitted input after a failed save, so sanitise it here too. --}}
                        <div data-editor-body>{!! \App\Support\TemplateSanitizer::clean(old($type.'_body', $template->body_html)) !!}</div>
                        <input type="hidden" name="{{ $type }}_body" data-editor-body-input>
                        <div class="form-text" id="{{ $type }}-body-hint" data-editor-body-hint>Tab moves to the next field. To nest a list item, use the indent buttons in the toolbar.</div>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Save templates</button>
            <a href="{{ route('dashboard') }}" class="btn btn-link">Back to dashboard</a>
        </div>
    </form>
</div>
@endsection
