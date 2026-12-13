{{-- Dashboard "Unknown congregation" group: volunteers with no congregation, each with an
     edit link, in place of an email. Var: $volunteers (list of name, departments, edit_url). --}}
<p>These volunteers have no congregation. Add one so they're included in the emails.</p>

<ul class="list-group">
    @foreach ($volunteers as $volunteer)
        <li class="list-group-item d-flex align-items-center gap-2">
            <a href="{{ $volunteer['edit_url'] }}" class="btn btn-sm btn-outline-secondary btn-icon flex-shrink-0">
                <x-icon name="edit" />
                <span class="visually-hidden">Edit {{ $volunteer['name'] }}</span>
            </a>
            <span>
                {{ $volunteer['name'] }}
                @if ($volunteer['departments'] !== '')
                    <span class="text-body-secondary">({{ $volunteer['departments'] }})</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
