@extends('layouts.app')
@section('content')
@include('includes.breadcrumb', ['page_title' => 'New Arrivals'])
@php
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
@endphp
<!-- Category Area -->
<section class="category">
	<div class="container">
		<div class="row">
			<div class="d-none d-sm-block col-md-3">
				@includeIf('includes.tags',['tags' => $producttags])
				@includeIf('includes.banner', ['banners' => $adbanners])
			</div>
			
			<div class="col-md-9">
				<div class="product-box">
					<!-- Tab panes -->
					@if($products->total() == 0)
					<div class="" align="center">No Promotional Products Found!</div>
					@endif	
					<div class="tab-content">
						<div class="tab-pane fade show active" id="grid" role="tabpanel">
							<div class="row" id="productslist">	
									@include('includes.products')
							</div>
						</div>
					</div>
					<div class="pagination-box" style="float:right;">
						@if ($products->hasPages())
							<ul class="list-unstyled list-inline text-center">
								{{-- Previous Page Link --}}
								@if ($products->onFirstPage())
									<li class="disabled list-inline-item"><span><<</span></li>
								@else
									<li class="list-inline-item"><a href="{{ $products->appends($_GET)->previousPageUrl() }}" rel="prev"><<</a></li>
								@endif

								@if($products->currentPage() > 3)
									<li class="hidden-xs list-inline-item"><a href="{{ $products->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($products->currentPage() > 4)
									<li class="list-inline-item"><span>...</span></li>
								@endif
								@foreach(range(1, $products->lastPage()) as $i)
									@if($i >= $products->currentPage() - 2 && $i <= $products->currentPage() + 2)
										@if ($i == $products->currentPage())
											<li class="active list-inline-item"><a href="">{{ $i }}</a></li>
										@else
											<li class="list-inline-item"><a href="{{ $products->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($products->currentPage() < $products->lastPage() - 3)
									<li class="list-inline-item"><span>...</span></li>
								@endif
								@if($products->currentPage() < $products->lastPage() - 2)
									<li class="hidden-xs list-inline-item"><a href="{{ $products->appends($_GET)->url($products->lastPage()) }}">{{ $products->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($products->hasMorePages())
									<li class="list-inline-item"><a href="{{ $products->appends($_GET)->nextPageUrl() }}" rel="next">>></a></li>
								@else
									<li class="disabled  list-inline-item"><span>>></span></li>
								@endif
							</ul>
						@endif
						<input type="hidden" id="pagenum" value="1">
					</div>
				</div>
			</div>
		</div>
	</div>
</section>
<!-- End Category Area -->
@endsection
@push('child-scripts')
<script type="text/javascript">




</script>
@endpush