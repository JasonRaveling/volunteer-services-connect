{{-- Body cell for <x-table>. actions: right-aligned, for icon buttons (wrap them in a
     flex div; the cell is `relative` for any sr-only text). nowrap="false" lets long text wrap. --}}
@props(['actions' => false, 'nowrap' => true])

<td {{ $attributes->class([
    'tw:relative tw:px-3 tw:py-4 tw:align-top tw:text-sm tw:text-gray-600 tw:first:pl-4 tw:sm:first:pl-6 tw:last:pr-4 tw:sm:last:pr-6 tw:dark:text-gray-400',
    'tw:whitespace-nowrap' => $nowrap,
    'tw:text-right' => $actions,
]) }}>{{ $slot }}</td>
