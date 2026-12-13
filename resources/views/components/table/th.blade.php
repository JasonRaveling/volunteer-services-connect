{{-- Header cell for <x-table>. scope="col" (default, in the head slot) or scope="row"
     (the name cell of a body row). --}}
@props(['scope' => 'col'])

<th scope="{{ $scope }}" {{ $attributes->class($scope === 'row'
    ? 'tw:relative tw:px-3 tw:py-4 tw:text-left tw:align-top tw:text-sm tw:font-medium tw:text-gray-900 tw:first:pl-4 tw:sm:first:pl-6 tw:dark:text-gray-100'
    : 'tw:px-3 tw:py-3.5 tw:text-left tw:align-bottom tw:text-sm tw:font-semibold tw:text-gray-900 tw:first:pl-4 tw:sm:first:pl-6 tw:dark:text-gray-100') }}>{{ $slot }}</th>
