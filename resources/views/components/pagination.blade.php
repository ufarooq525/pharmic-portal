{{-- Skyline pagination, used for every paginated list (set in AppServiceProvider). --}}
{{-- The "Showing 1–10 of 42" line shows whenever the list has rows; the page buttons only when there is more than one page. --}}
{{-- "Rows per page" shows once the list has more rows than the smallest size; picking one goes back to page 1. --}}
@php
    $hasTotal = method_exists($paginator, 'total');
    $sizeParam = \App\Support\PerPage::param($paginator->getPageName());
    $sizes = $hasTotal && $paginator->total() > min(\App\Support\PerPage::OPTIONS) ? \App\Support\PerPage::OPTIONS : [];
    $fragment = $paginator->fragment();
@endphp
@if ($paginator->hasPages() || ($hasTotal && $paginator->total() > 0))
    <nav data-pager="{{ $paginator->getPageName() }}" class="flex flex-wrap items-center justify-between gap-3 pt-1" aria-label="Pages">
        <span class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[13px] text-muted">
            <span>Showing <b class="num text-ink">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</b> of <b class="num text-ink">{{ $paginator->total() }}</b></span>
            @if ($sizes)
                <span class="flex items-center gap-1" role="group" aria-label="Rows per page">
                    <span>Rows per page</span>
                    @foreach ($sizes as $size)
                        @if ($size === $paginator->perPage())
                            <span aria-current="true" class="btn btn-sm min-w-9 border-accent bg-accent text-white">{{ $size }}</span>
                        @else
                            <a href="{{ request()->fullUrlWithQuery([$sizeParam => $size, $paginator->getPageName() => null]) }}{{ $fragment ? '#'.$fragment : '' }}" class="btn btn-sm min-w-9" aria-label="Show {{ $size }} rows per page">{{ $size }}</a>
                        @endif
                    @endforeach
                </span>
            @endif
        </span>
        @if ($paginator->hasPages())
        <ul class="m-0 flex list-none flex-wrap items-center gap-1 p-0">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="btn btn-sm pointer-events-none opacity-45" aria-disabled="true">‹ Previous</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn btn-sm">‹ Previous</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="px-2 text-muted">…</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="btn btn-sm min-w-9 border-accent bg-accent text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="btn btn-sm min-w-9" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn btn-sm">Next ›</a>
                @else
                    <span class="btn btn-sm pointer-events-none opacity-45" aria-disabled="true">Next ›</span>
                @endif
            </li>
        </ul>
        @endif
    </nav>
@endif
