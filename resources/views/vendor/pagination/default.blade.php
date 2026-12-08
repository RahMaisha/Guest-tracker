{{-- The app's own pagination control.

     Registered as Laravel's default paginator view in AppServiceProvider, so
     `{{ $items->links() }}` renders the same thing everywhere. Previously the
     stock Tailwind view was used on Regulars, Watchlist and Staff List while
     the app ships no Tailwind — so those pages showed unstyled markup, and
     since nothing defines `.hidden`, the "mobile only" and "desktop only"
     blocks both rendered at once. --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="pagination-nav">
        @if ($paginator->onFirstPage())
            <span class="pag-btn is-disabled" aria-disabled="true">
                <i class="ti ti-chevron-left"></i>
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="pag-btn" aria-label="Previous page">
                <i class="ti ti-chevron-left"></i>
            </a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="pag-gap">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="pag-btn active" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="pag-btn">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="pag-btn" aria-label="Next page">
                <i class="ti ti-chevron-right"></i>
            </a>
        @else
            <span class="pag-btn is-disabled" aria-disabled="true">
                <i class="ti ti-chevron-right"></i>
            </span>
        @endif

        <span class="pag-info">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    </nav>
@endif
