{{-- One share-page volunteer table (T-095, T-099): the main table and the
     unknown-congregation one have the same five columns. Vars: $caption (the table's name,
     sr-only), $id, $rows (from EmailGenerator::volunteerRows). --}}
<x-table :caption="$caption" :id="$id">
    <x-slot:head>
        <x-table.th>Name</x-table.th>
        <x-table.th>Congregation</x-table.th>
        <x-table.th>Status</x-table.th>
        <x-table.th>Status Updated</x-table.th>
        <x-table.th>Notes</x-table.th>
    </x-slot:head>
    @foreach ($rows as $row)
        <x-table.row>
            <x-table.th scope="row">{{ $row['name'] }}</x-table.th>
            {{-- Congregation wraps too (like Name and Notes): with it nowrap, long names
                 push the table past the 720px content width on desktop. --}}
            <x-table.td :nowrap="false">
                @if ($row['congregation'] !== null)
                    {{ $row['congregation'] }}
                @else
                    <x-badge variant="warning">Unknown</x-badge>
                @endif
            </x-table.td>
            <x-table.td><x-badge :variant="$row['status']['badge_variant']" :icon="$row['status']['ui_icon']">{{ $row['status']['nicename'] }}</x-badge></x-table.td>
            <x-table.td>
                @if ($row['updated'] !== null)
                    <time datetime="{{ $row['updated_iso'] }}">{{ $row['updated'] }}</time>
                @else
                    <span aria-hidden="true">—</span><span class="sr-only">Not recorded</span>
                @endif
            </x-table.td>
            <x-table.td :nowrap="false" class="min-w-48 max-w-sm">{{ $row['notes'] }}</x-table.td>
        </x-table.row>
    @endforeach
</x-table>
