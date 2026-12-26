{{-- One share-page volunteer table, Option C (T-101, T-105): the main table and the
     unknown-congregation one have the same four columns (the congregation sits under the
     name, T-108) and the same fixed column widths,
     so they line up. Striped, tight rows; status as an icon plus a coloured word (800 shades:
     ≥ 4.5:1 on white and on the gray-50 stripe; the word and icon carry the meaning, not the
     colour). From lg (1024px) the page is wider and the columns too; below that the table
     keeps a minimum width and scrolls inside its focusable region, named by the caption
     (1.4.10), like <x-table>. Raw markup rather than <x-table>: it needs a fixed layout,
     a colgroup, no row dividers and other padding.
     Forced colours drop the stripes and the ring, so rows get CanvasText dividers and the
     region a real border there.
     Vars: $caption (the table's name, sr-only), $id, $rows (from EmailGenerator::volunteerRows). --}}
@php
    // Dark mode (T-107): the 300 shades, ≥ 4.5:1 on gray-900 rows and the gray-800 stripes.
    $statusText = [
        'success' => 'text-green-800 dark:text-green-300',
        'danger' => 'text-red-800 dark:text-red-300',
        'warning' => 'text-amber-800 dark:text-amber-300',
    ];
    // Layout only; each cell adds its own colour (one text colour per element, T-107).
    $cell = 'px-3 align-top text-sm break-words first:pl-4 sm:first:pl-6 last:pr-4 sm:last:pr-6';
    $td = $cell.' text-gray-600 dark:text-gray-400';
@endphp
<div role="region" aria-labelledby="{{ $id }}-caption" tabindex="0"
    class="relative overflow-x-auto rounded-lg bg-white ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800 forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText]">
    <table id="{{ $id }}" class="m-0 w-full min-w-[44rem] table-fixed border-collapse divide-y divide-gray-200 lg:min-w-0 dark:divide-gray-800">
        <caption id="{{ $id }}-caption" class="sr-only">{{ $caption }}</caption>
        <colgroup>
            {{-- Name with the congregation under it (T-108); the freed width goes to Notes. --}}
            <col class="w-52 lg:w-64">
            <col class="w-44">
            {{-- w-32 keeps a numeric date whole under 1.4.12 text spacing; lg:w-40 fits
                 long-month formats ("26 September 2026") on one line (T-105 review). --}}
            <col class="w-32 lg:w-40">
            <col>
        </colgroup>
        <thead class="bg-gray-50 dark:bg-gray-800">
            <tr>
                @foreach (['Name', 'Status', 'Updated', 'Notes'] as $heading)
                    <th scope="col" class="px-3 py-2 text-left align-bottom text-sm font-semibold text-gray-900 first:pl-4 sm:first:pl-6 dark:text-gray-100">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="bg-white dark:bg-gray-900 forced-colors:divide-y forced-colors:divide-[CanvasText]">
            @foreach ($rows as $row)
                @php $tone = $statusText[$row['status']['badge_variant']] ?? 'text-gray-700 dark:text-gray-300'; @endphp
                <tr class="even:bg-gray-50 hover:bg-gray-100 dark:even:bg-gray-800/60 dark:hover:bg-gray-800">
                    {{-- The row header reads "Sandy Grant, Ciudad Jardín Congregación (Spanish)": a
                         visually clipped comma joins the name, then the congregation on its own
                         line in small grey text (gray-600 / dark gray-400: ≥ 4.5:1 on rows and
                         stripes), or the icon and "Unknown" (read as "Unknown congregation"). --}}
                    <th scope="row" class="{{ $cell }} relative py-1.5 text-left font-medium text-gray-900 dark:text-gray-100">
                        {{ $row['name'] }}<span class="whitespace-nowrap [clip-path:inset(50%)]">,</span>
                        @if ($row['congregation'] !== null)
                            <span class="block text-xs/5 font-normal text-gray-600 dark:text-gray-400">{{ $row['congregation'] }}</span>
                        @else
                            <span class="flex items-center gap-x-1.5 text-xs/5 font-medium text-amber-800 dark:text-amber-300"><x-icon name="congregation-unknown" class="size-3 shrink-0" />Unknown<span class="sr-only"> congregation</span></span>
                        @endif
                    </th>
                    <td class="{{ $td }} py-1.5">
                        <span class="inline-flex items-center gap-x-1.5 font-medium {{ $tone }}">@if ($row['status']['ui_icon'])<x-icon :name="$row['status']['ui_icon']" class="size-3.5 shrink-0" />@endif{{ $row['status']['nicename'] }}</span>
                    </td>
                    <td class="{{ $td }} py-1.5">
                        @if ($row['updated'] !== null)
                            <time datetime="{{ $row['updated_iso'] }}">{{ $row['updated'] }}</time>
                        @else
                            <span aria-hidden="true">—</span><span class="sr-only">Not recorded</span>
                        @endif
                    </td>
                    <td class="{{ $td }} py-1.5">{{ $row['notes'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
