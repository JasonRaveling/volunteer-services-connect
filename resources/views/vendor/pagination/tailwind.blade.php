{{-- Pagination (T-033 Part 3 #18, T-048 §4.19). Overrides Laravel's pagination::tailwind.
     Laravel's default pagination view, so $paginator->links() renders it.
     A named <nav>, visible "Previous"/"Next" text, the current page marked with
     aria-current plus a filled box (not colour alone), targets ≥ 36px. Page numbers are
     hidden below sm, where "Page x of y" stands in, so the bar never overflows at 320px.
     Forced colours drop the ring shadows and the filled box, so items get a real border
     there and the current page a Highlight one (T-047). --}}
@if ($paginator->hasPages())
    @php
        $item = 'relative inline-flex min-h-9 min-w-9 items-center justify-center gap-x-1 px-3 py-2 text-sm font-semibold no-underline ring-1 ring-inset ring-gray-300 dark:ring-gray-700 forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText]';
        $link = $item.' bg-white text-gray-900 hover:bg-gray-50 hover:text-gray-900 dark:bg-gray-900 dark:text-gray-100 dark:hover:bg-gray-800 dark:hover:text-gray-100';
        $disabled = $item.' cursor-default bg-white text-gray-500 dark:bg-gray-900 dark:text-gray-500';
        $current = $item.' z-10 bg-indigo-600 text-white ring-indigo-600 dark:ring-indigo-600 forced-colors:border-2 forced-colors:border-[Highlight] forced-colors:text-[Highlight]';
    @endphp
    <nav aria-label="Pagination" class="flex flex-wrap items-center justify-between gap-3">
        <p class="m-0 text-sm text-gray-600 dark:text-gray-400">
            @if ($paginator->firstItem())
                Showing <span class="font-medium text-gray-900 dark:text-gray-100">{{ $paginator->firstItem() }}</span>
                to <span class="font-medium text-gray-900 dark:text-gray-100">{{ $paginator->lastItem() }}</span>
                of <span class="font-medium text-gray-900 dark:text-gray-100">{{ $paginator->total() }}</span> results
            @else
                Showing {{ $paginator->count() }} of {{ $paginator->total() }} results
            @endif
        </p>

        <ul role="list" class="m-0 flex list-none -space-x-px rounded-md p-0 shadow-xs">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="{{ $disabled }} rounded-l-md" aria-disabled="true"><x-icon name="page-previous" class="size-4" />Previous</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} rounded-l-md"><x-icon name="page-previous" class="size-4" />Previous</a>
                @endif
            </li>

            <li class="sm:hidden">
                <span class="{{ $disabled }} text-gray-600 dark:text-gray-400">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="hidden sm:block"><span class="{{ $disabled }}">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="hidden sm:block">
                            @if ($page == $paginator->currentPage())
                                <span class="{{ $current }}" aria-current="page"><span class="sr-only">Page </span>{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $link }}"><span class="sr-only">Page </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} rounded-r-md">Next<x-icon name="page-next" class="size-4" /></a>
                @else
                    <span class="{{ $disabled }} rounded-r-md" aria-disabled="true">Next<x-icon name="page-next" class="size-4" /></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
