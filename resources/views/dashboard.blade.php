@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3 mb-3">Emails</h1>

    @include('partials.two-factor-prompt')

    @if (session()->has('recovery_codes_left'))
        @php $left = (int) session('recovery_codes_left'); @endphp
        <div class="alert alert-warning">
            You signed in with a recovery code. You have {{ $left }} left.
            If you've lost your phone or key, set up two-factor sign-in again from your
            <a href="{{ route('profile.edit') }}#tfa-heading" class="alert-link">profile</a>.
        </div>
    @endif

    <ul class="nav nav-pills mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#boe-pane" type="button" role="tab">Bodies of Elders</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#overseer-pane" type="button" role="tab">Departments</button>
        </li>
    </ul>

    <div class="tab-content">
        {{-- Bodies of Elders: approval request per congregation --}}
        <div class="tab-pane fade show active" id="boe-pane" role="tabpanel">
            <p class="text-body-secondary">
                Expand a congregation to view the email requesting approval of its volunteers, then copy the text into an email.
            </p>

            <div class="accordion" id="boe-accordion">
                @forelse ($boeGroups as $i => $group)
                    @php $open = $group['unknown'] && $openUnknown; @endphp
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button @unless ($open) collapsed @endunless" type="button" data-bs-toggle="collapse" data-bs-target="#boe-{{ $i }}"
                                aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="boe-{{ $i }}" @if ($open) autofocus @endif>
                                {{ $group['name'] }}
                                @if ($group['unknown'])
                                    <span class="badge rounded-pill text-bg-warning ms-2">Assign congregations ({{ count($group['volunteers']) }})</span>
                                @endif
                            </button>
                        </h2>
                        <div id="boe-{{ $i }}" class="accordion-collapse collapse @if ($open) show @endif" data-bs-parent="#boe-accordion">
                            <div class="accordion-body">
                                @if ($group['unknown'])
                                    @include('partials.unknown-congregation', ['volunteers' => $group['volunteers']])
                                @else
                                    @if ($group['email'])
                                        @include('partials.copy-field', ['label' => 'To', 'value' => $group['email'], 'ariaLabel' => 'Copy email address'])
                                    @else
                                        @include('partials.copy-field', ['label' => 'To', 'value' => 'No email on file for this congregation.', 'disabled' => true, 'ariaLabel' => 'No email to copy'])
                                    @endif

                                    @include('partials.copy-field', ['label' => 'Subject', 'value' => $group['subject'], 'ariaLabel' => 'Copy subject'])

                                    @include('partials.email-body', ['body' => $group['body']])
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-body-secondary">No volunteers yet — add some under Volunteers.</p>
                @endforelse
            </div>
        </div>

        {{-- Overseers: status email per department --}}
        <div class="tab-pane fade" id="overseer-pane" role="tabpanel">
            <p class="text-body-secondary">
                Expand a department to view the status email for its overseer(s).
            </p>

            <div class="accordion" id="overseer-accordion">
                @forelse ($overseerGroups as $i => $group)
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ov-{{ $i }}">
                                {{ $group['name'] }}
                            </button>
                        </h2>
                        <div id="ov-{{ $i }}" class="accordion-collapse collapse" data-bs-parent="#overseer-accordion">
                            <div class="accordion-body">
                                @if ($group['recipients'])
                                    @include('partials.copy-field', ['label' => 'To', 'value' => $group['recipients'], 'ariaLabel' => 'Copy recipients'])
                                @else
                                    @include('partials.copy-field', ['label' => 'To', 'value' => 'No overseer emails on file.', 'disabled' => true, 'ariaLabel' => 'No recipients to copy'])
                                @endif

                                @include('partials.copy-field', ['label' => 'Subject', 'value' => $group['subject'], 'ariaLabel' => 'Copy subject'])

                                @include('partials.email-body', ['body' => $group['body']])
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-body-secondary">No departments with volunteers yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
