{{-- Plain text: not HTML, so no escaping (which would show &#039; for apostrophes). --}}
{!! $greeting !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
— {!! $tool !!}
