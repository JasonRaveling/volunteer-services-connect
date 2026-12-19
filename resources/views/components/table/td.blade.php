{{-- Body cell for <x-table>. actions: right-aligned, for icon buttons (wrap them in a
     flex div; the cell is `relative` for any sr-only text). nowrap="false" lets long text wrap.
     Actions cells have less vertical padding so the 32px buttons centre on the first text
     line of the row: 10px + 32px/2 = 16px + 20px/2 (T-047). --}}
@props(['actions' => false, 'nowrap' => true])

<td {{ $attributes->class([
    'relative px-3 align-top text-sm text-gray-600 first:pl-4 sm:first:pl-6 last:pr-4 sm:last:pr-6 dark:text-gray-400',
    'py-4' => ! $actions,
    'py-2.5' => $actions,
    'whitespace-nowrap' => $nowrap,
    'text-right' => $actions,
]) }}>{{ $slot }}</td>
