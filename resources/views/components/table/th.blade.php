{{-- Header cell for <x-table>. scope="col" (default, in the head slot) or scope="row"
     (the name cell of a body row). --}}
@props(['scope' => 'col'])

<th scope="{{ $scope }}" {{ $attributes->class($scope === 'row'
    ? 'relative px-3 py-4 text-left align-top text-sm font-medium text-gray-900 first:pl-4 sm:first:pl-6 dark:text-gray-100'
    : 'px-3 py-3.5 text-left align-bottom text-sm font-semibold text-gray-900 first:pl-4 sm:first:pl-6 dark:text-gray-100') }}>{{ $slot }}</th>
