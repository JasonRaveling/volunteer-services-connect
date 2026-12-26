{{-- "Last contacted" cell for the congregation and department lists (T-089 §1): the latest
     contact by date (T-085 D2), eager-loaded as latestContact by the index query.
     @include('partials.contact-last-cell', ['contactable' => $congregation]) --}}
<x-table.td>
    @if ($latest = $contactable->latestContact)
        <time datetime="{{ $latest->contacted_on->toDateString() }}">{{ $latest->dateLabel() }}</time>
        <span class="block">by {{ $latest->byName() }}</span>
    @else
        Not contacted yet
    @endif
</x-table.td>
