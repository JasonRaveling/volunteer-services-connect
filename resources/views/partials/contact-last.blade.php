{{-- "Last contacted" value for a details list (congregation and department pages, T-086). --}}
@if ($latest = $contactable->latestContact)
    <time datetime="{{ $latest->contacted_on->toDateString() }}">{{ $latest->dateLabel() }}</time> by {{ $latest->byName() }}
@else
    Not contacted yet
@endif
