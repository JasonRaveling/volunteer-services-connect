{{-- Pagination (T-033 Part 3 #18, T-048 §4.19). Overrides Laravel's pagination::tailwind.
     Use it with $paginator->links('pagination::tailwind') until phase 5 makes it the default
     (AppServiceProvider still calls useBootstrapFive() for the unconverted pages).
     A named <nav>, visible "Previous"/"Next" text, the current page marked with
     aria-current plus a filled box (not colour alone), targets ≥ 36px. Page numbers are
     hidden below sm, where "Page x of y" stands in, so the bar never overflows at 320px. --}}
@if ($paginator->hasPages())
    @php
        $item = 'tw:relative tw:inline-flex tw:min-h-9 tw:min-w-9 tw:items-center tw:justify-center tw:gap-x-1 tw:px-3 tw:py-2 tw:text-sm tw:font-semibold tw:no-underline tw:ring-1 tw:ring-inset tw:ring-gray-300 tw:dark:ring-gray-700';
        $link = $item.' tw:bg-white tw:text-gray-900 tw:hover:bg-gray-50 tw:hover:text-gray-900 tw:dark:bg-gray-900 tw:dark:text-gray-100 tw:dark:hover:bg-gray-800 tw:dark:hover:text-gray-100';
        $disabled = $item.' tw:cursor-default tw:bg-white tw:text-gray-500 tw:dark:bg-gray-900 tw:dark:text-gray-500';
        $current = $item.' tw:z-10 tw:bg-indigo-600 tw:text-white tw:ring-indigo-600 tw:dark:ring-indigo-600';
    @endphp
    <nav aria-label="Pagination" class="tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
        <p class="tw:m-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400">
            @if ($paginator->firstItem())
                Showing <span class="tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">{{ $paginator->firstItem() }}</span>
                to <span class="tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">{{ $paginator->lastItem() }}</span>
                of <span class="tw:font-medium tw:text-gray-900 tw:dark:text-gray-100">{{ $paginator->total() }}</span> results
            @else
                Showing {{ $paginator->count() }} of {{ $paginator->total() }} results
            @endif
        </p>

        <ul role="list" class="tw:m-0 tw:flex tw:list-none tw:-space-x-px tw:rounded-md tw:p-0 tw:shadow-xs">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $disabled }} tw:rounded-l-md" aria-disabled="true"><x-icon name="page-previous" class="tw:size-4" />Previous</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} tw:rounded-l-md"><x-icon name="page-previous" class="tw:size-4" />Previous</a>
                @endif
            </li>

            <li class="tw:sm:hidden">
                <span class="{{ $disabled }} tw:text-gray-600 tw:dark:text-gray-400">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="tw:hidden tw:sm:block"><span class="{{ $disabled }}">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="tw:hidden tw:sm:block">
                            @if ($page == $paginator->currentPage())
                                <span class="{{ $current }}" aria-current="page"><span class="tw:sr-only">Page </span>{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $link }}"><span class="tw:sr-only">Page </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} tw:rounded-r-md">Next<x-icon name="page-next" class="tw:size-4" /></a>
                @else
                    <span class="{{ $disabled }} tw:rounded-r-md" aria-disabled="true">Next<x-icon name="page-next" class="tw:size-4" /></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
