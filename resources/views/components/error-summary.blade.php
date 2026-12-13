{{-- Form error summary (T-033 Part 3 #5, T-048 §4.10): "There's a problem" with a link to
     each field. Renders nothing without errors. role="alert" so it's announced after the
     round trip; it doesn't move focus (no new focus jumps).
     <x-error-summary :fields="['departments' => 'dept-1']" />
     Links go to #{id}: the id <x-input> etc. would give the field (first part of the error
     key, dots → dashes), unless `fields` maps the key (or its first part) to another id. --}}
@props(['fields' => [], 'bag' => 'default'])

@php
    $bagErrors = isset($errors) ? $errors->getBag($bag) : null;
@endphp

@if ($bagErrors && $bagErrors->any())
    <div role="alert" {{ $attributes->class('rounded-md bg-red-50 p-4 text-red-800 dark:bg-red-950 dark:text-red-300') }}>
        <h2 class="m-0 text-sm font-semibold text-red-800 dark:text-red-300">There's a problem</h2>
        <ul role="list" class="mt-2 mb-0 list-disc space-y-1 pl-5 text-sm">
            @foreach ($bagErrors->messages() as $key => $messages)
                @php
                    $first = explode('.', $key)[0];
                    $target = $fields[$key] ?? $fields[$first] ?? str_replace('.', '-', $first);
                @endphp
                @foreach ($messages as $message)
                    <li><a href="#{{ $target }}" class="font-medium text-red-800 underline hover:text-red-900 dark:text-red-300 dark:hover:text-red-200">{{ $message }}</a></li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
