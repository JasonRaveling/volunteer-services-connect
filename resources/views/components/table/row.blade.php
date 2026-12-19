{{-- Body row for <x-table> with the hover tint (no zebra stripes, T-048 §4.13). --}}
<tr {{ $attributes->class('hover:bg-gray-50 dark:hover:bg-gray-800') }}>{{ $slot }}</tr>
