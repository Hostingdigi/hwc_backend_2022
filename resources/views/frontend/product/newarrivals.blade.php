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
						@include('includes.loadmore', ['paginator' => $products, 'list' => '#productslist', 'endpoint' => 'getproductslist', 'filters' => ['IsPromotion' => 0, 'cid' => $catid, 'bid' => $bid, 'sortby' => $sortby, 'searchkey' => '']])
					</div>
				</div>
			</div>
		</div>
	</div>
</section>
<!-- End Category Area -->
@endsection
