@if($paginator->hasPages())
	<ul class="pagination">
		@if($paginator->onFirstPage())
			<li class="disabled"><span>«</span></li>
		@else
			<li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">«</a></li>
		@endif
		@if($paginator->currentPage() > 3)
			<li class="hidden-xs"><a href="{{ $paginator->url(1) }}">1</a></li>
		@endif
		@if($paginator->currentPage() > 4)
			<li><span>...</span></li>
		@endif
		@foreach(range(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $i)
			@if($i == $paginator->currentPage())
				<li class="active"><span>{{ $i }}</span></li>
			@else
				<li><a href="{{ $paginator->url($i) }}">{{ $i }}</a></li>
			@endif
		@endforeach
		@if($paginator->currentPage() < $paginator->lastPage() - 3)
			<li><span>...</span></li>
		@endif
		@if($paginator->currentPage() < $paginator->lastPage() - 2)
			<li class="hidden-xs"><a href="{{ $paginator->url($paginator->lastPage()) }}">{{ $paginator->lastPage() }}</a></li>
		@endif
		@if($paginator->hasMorePages())
			<li><a href="{{ $paginator->nextPageUrl() }}" rel="next">»</a></li>
		@else
			<li class="disabled"><span>»</span></li>
		@endif
	</ul>
@endif
