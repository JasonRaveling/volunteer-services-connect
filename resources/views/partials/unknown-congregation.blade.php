{{-- Dashboard "Unknown congregation" group: volunteers with no congregation, each with an
     edit link, in place of an email. Var: $volunteers (list of name, departments, edit_url).
     The edit link returns to /?open=unknown, which reopens and focuses this group (T-028/T-036). --}}
<p class="tw:mt-0 tw:mb-3 tw:text-base/7">These volunteers have no congregation. Add one so they're included in the emails.</p>

<ul role="list" class="tw:m-0 tw:list-none tw:divide-y tw:divide-gray-200 tw:rounded-md tw:p-0 tw:ring-1 tw:ring-gray-200 tw:dark:divide-gray-800 tw:dark:ring-gray-800">
    @foreach ($volunteers as $volunteer)
        <li class="tw:flex tw:items-center tw:gap-2 tw:px-3 tw:py-2">
            <x-icon-button icon="edit" :href="$volunteer['edit_url']" :label="'Edit '.$volunteer['name']" />
            <span class="tw:text-gray-900 tw:dark:text-gray-100">
                {{ $volunteer['name'] }}
                @if ($volunteer['departments'] !== '')
                    <span class="tw:text-gray-600 tw:dark:text-gray-400">({{ $volunteer['departments'] }})</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
