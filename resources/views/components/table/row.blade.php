{{-- Body row for <x-table> with the hover tint (no zebra stripes, T-048 §4.13). --}}
<tr {{ $attributes->class('tw:hover:bg-gray-50 tw:dark:hover:bg-gray-800') }}>{{ $slot }}</tr>
