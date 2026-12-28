@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => ucwords(strtolower($branddata->EnName))])
@php
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
@endphp
<!-- Category Area -->
<section class="category">
	<div class="container">
		<div class="row">
			<div class="col-md-3">
				@includeIf('includes.categories', ['categories' => $categories, 'catid' => $catid])
				@includeIf('includes.tags', ['tags' => $producttags])
				@includeIf('includes.banner', ['banners' => $adbanners])
			</div>
			<div class="col-md-9">
				<div class="product-box">
					@if($products->isNotEmpty())
					<div class="cat-box d-flex justify-content-between">
						<!-- Nav tabs -->
						<div class="sortby">
							<span>Sort By</span>
							<select class="sort-box" id="sortby" name="sortby">
								<option value="DisplayOrder" @if($sortby == 'DisplayOrder') selected @endif>Position</option>
								<option value="EnName" @if($sortby == 'EnName') selected @endif>Name</option>
								<option value="Price" @if($sortby == 'Price') selected @endif>Price</option>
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
						<div class="page"  style="display:none;">
							<p>Page {{ $products->total() == 0 ? '0' : $page }} of {{ $products->total() == 0 ? 0 : $products->lastPage() }}</p>
						</div>
					</div>
					
					@endif
					@if($products->total() == 0)
						<div class="" align="center">No Products Found!</div>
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
