@extends('layouts.app')
@section('content')
@include('includes.breadcrumb', ['page_title' => 'Promotional Products'])
@php
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
@endphp
<!-- Category Area -->
<section class="category">
	<div class="container">
		<div class="row">
			<div class="col-md-3">
				@includeIf('includes.brands',['brands' => $brands, 'bid' => $bid])
				@includeIf('includes.categories', ['categories' => $categories, 'catid' => $catid])
				<div class="view-all sidelist"><a href="{{ url('promotions') }}">Clear Filter</a></div>
				@includeIf('includes.tags',['tags' => $producttags])
				@includeIf('includes.banner', ['banners' => $adbanners])
			</div>
			
			<div class="col-md-9">
				<div class="product-box">
					<div class="cat-box d-flex justify-content-between">
						<div class="sortby">
							<span>Sort By</span>
							<select class="sort-box" id="sortby" name="sortby">
								<option value="DisplayOrder" @if($sortby == 'DisplayOrder') selected @endif>Position</option>
								<option value="EnName" @if($sortby == 'EnName') selected @endif>Name</option>
								<option value="StandardPrice" @if($sortby == 'StandardPrice') selected @endif>Price</option>
								
							</select>
						</div>
						<div class="show-item">
							<span>Show</span>
							<select class="show-box" id="showrecord" name="showrecord">
								<option value="20" @if($show == 20) selected @endif>20</option>
								<option value="28" @if($show == 28) selected @endif>28</option>
								<option value="36" @if($show == 36) selected @endif>36</option>
							</select>
						</div>
						
						<div class="page" style="display:none;">
							@if($products->total() == 0)
								<p>Page 0 of 0</p>
							@else
								<p>Page {{ $page }} of {{ $products->lastPage() }}</p>
							@endif
						</div>
					</div>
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
						@include('includes.loadmore', ['paginator' => $products, 'list' => '#productslist', 'endpoint' => 'getproductslist', 'filters' => ['IsPromotion' => 1, 'cid' => $catid, 'bid' => $bid, 'sortby' => $sortby, 'searchkey' => '']])
					</div>
				</div>
			</div>
		</div>
	</div>
</section>
<!-- End Category Area -->
@endsection
