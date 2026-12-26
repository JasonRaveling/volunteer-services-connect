{{-- Contact history table for a congregation or department page (T-085 §5, T-086).
     @include('partials.contact-history', ['contactable' => $congregation, 'contacts' => $paginator])
     Newest first; "Recorded at" uses the Settings date format and timezone, like the
     activity log. A saver who was deleted since keeps their name, marked "(former user)". --}}
@php
    $timezone = \App\Models\Setting::timezone();
    $timeFormat = \App\Models\Setting::get('time_format', config('ivs.default_settings.time_format'));
    $openKey = $contactable->contactKey();
@endphp

<section aria-labelledby="contact-history" class="mt-10">
    <h2 id="contact-history" class="m-0 mb-4 text-lg font-semibold text-gray-900 dark:text-white">Contact history</h2>

    @if ($contacts->isEmpty())
        <p class="m-0 text-gray-600 dark:text-gray-400">No contacts recorded yet. Record one from the <x-link :href="route('dashboard', ['open' => $openKey])">Emails page</x-link>.</p>
    @else
        <x-table :caption="'Contact history for '.$contactable->name" id="contact-history-table">
            <x-slot:head>
                <x-table.th>Date contacted</x-table.th>
                <x-table.th>Contacted by</x-table.th>
                <x-table.th>Recorded at</x-table.th>
            </x-slot:head>

            @foreach ($contacts as $contact)
                <x-table.row>
                    <x-table.th scope="row"><time datetime="{{ $contact->contacted_on->toDateString() }}">{{ $contact->dateLabel() }}</time></x-table.th>
                    <x-table.td>
                        {{ $contact->byName() }}@if ($contact->byFormerUser())<span class="text-gray-600 dark:text-gray-400"> (former user)</span>@endif
                    </x-table.td>
                    <x-table.td>{{ $contact->created_at?->timezone($timezone)->format($timeFormat) }}</x-table.td>
                </x-table.row>
            @endforeach
        </x-table>

        <div class="mt-6">
            {{ $contacts->links() }}
        </div>
    @endif
</section>
