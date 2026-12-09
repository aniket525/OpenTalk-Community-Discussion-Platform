@if ($paginator->hasPages())
    <nav class="adda-pagination" role="navigation" aria-label="Pagination">
        <p class="adda-hint">
            Showing {{ $paginator->firstItem() }} to {{ $paginator->lastItem() }} of {{ $paginator->total() }}
        </p>

        <ul class="adda-pagination-list">
            @if ($paginator->onFirstPage())
                <li><span class="adda-page-link adda-page-link--disabled" aria-disabled="true">Previous</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="adda-page-link">Previous</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="adda-page-link adda-page-link--disabled" aria-disabled="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li><span class="adda-page-link adda-page-link--active" aria-current="page">{{ $page }}</span></li>
                        @else
                            <li><a href="{{ $url }}" class="adda-page-link">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next" class="adda-page-link">Next</a></li>
            @else
                <li><span class="adda-page-link adda-page-link--disabled" aria-disabled="true">Next</span></li>
            @endif
        </ul>
    </nav>
@endif
