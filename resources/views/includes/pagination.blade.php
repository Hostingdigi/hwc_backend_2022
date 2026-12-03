{{--
    Page links for account lists (favourites, orders): « Previous, page numbers with "…" gaps, Next ».
    Needs: $paginator (a LengthAwarePaginator from ->paginate()). Shows nothing when there is only one page.
    Styles: .page-nav in public/frontend/css/custom.css.
--}}
@if($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $from = max(1, $current - 2);
        $to = min($last, $current + 2);
    @endphp
    <nav class="page-nav" aria-label="Pagination">
        <ul>
            @if($paginator->onFirstPage())
                <li class="disabled" aria-disabled="true"><span>&laquo; Previous</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">&laquo; Previous</a></li>
            @endif

            @if($from > 1)
                <li><a href="{{ $paginator->url(1) }}">1</a></li>
                @if($from > 2)
                    <li class="gap" aria-hidden="true"><span>&hellip;</span></li>
                @endif
            @endif

            @for($page = $from; $page <= $to; $page++)
                @if($page == $current)
                    <li class="active"><span aria-current="page">{{ $page }}</span></li>
                @else
                    <li><a href="{{ $paginator->url($page) }}">{{ $page }}</a></li>
                @endif
            @endfor

            @if($to < $last)
                @if($to < $last - 1)
                    <li class="gap" aria-hidden="true"><span>&hellip;</span></li>
                @endif
                <li><a href="{{ $paginator->url($last) }}">{{ $last }}</a></li>
            @endif

            @if($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Next &raquo;</a></li>
            @else
                <li class="disabled" aria-disabled="true"><span>Next &raquo;</span></li>
            @endif
        </ul>
    </nav>
@endif
