{{-- Dashboard "Unknown congregation" group: volunteers with no congregation, each with an
     edit link, in place of an email. Var: $volunteers (list of name, departments, edit_url).
     The edit link returns to /?open=unknown, which reopens and focuses this group (T-028/T-036). --}}
<p class="mt-0 mb-3 text-base/7">These volunteers have no congregation. Add one so they're included in the emails.</p>

<ul role="list" class="m-0 list-none divide-y divide-gray-200 rounded-md p-0 ring-1 ring-gray-200 dark:divide-gray-800 dark:ring-gray-800">
    @foreach ($volunteers as $volunteer)
        <li class="flex items-center gap-2 px-3 py-2">
            <x-icon-button icon="edit" :href="$volunteer['edit_url']" :label="'Edit '.$volunteer['name']" />
            <span class="text-gray-900 dark:text-gray-100">
                {{ $volunteer['name'] }}
                @if ($volunteer['departments'] !== '')
                    <span class="text-gray-600 dark:text-gray-400">({{ $volunteer['departments'] }})</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
