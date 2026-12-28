@extends('layouts.app')
@section('content')
<section id="breadcrumbs" class="breadcrumbs">
  <div class="container">
	<ol>
		<li><a href="{{ url('/') }}">Home</a></li>		
		<li><div class="pageheading">Search</div></li>
	</ol>
  </div>
</section>
@php 
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());	
@endphp
<!-- Category Area -->
<section class="category">
	<div class="container">
		<div class="row">
			<div class="col-md-3">
				@includeIf('includes.brands',['brands' => $brands, 'bid' => $bid])
				@includeIf('includes.categories',['categories' => $categories, 'catid' => $catid])
				<div class="view-all sidelist"><a href="{{ url('search').'?searchkey='.urlencode($searchkey) }}">Clear Filter</a></div>
				
				<div class="pro-tag">
					<div class="sec-title">
						<h6>Product Tag</h6>
					</div>
					<div class="tag-box">
						@foreach($producttags as $producttag)
						<a href="javascript:void(0);">{{ $producttag->ProdTags }}</a>
						@endforeach
						@if($producttags->isEmpty())
						<p>Nothing found...</p>
						@endif                              
					</div>
				</div>
			</div>
			
			<div class="col-md-9">
				<div class="product-box">
					<div class="cat-box d-flex justify-content-between">
						<!-- Nav tabs -->
						<!--div class="view">
							<ul class="nav nav-tabs" role="tablist">
								<li class="nav-item">
									<a class="nav-link active" data-toggle="tab" href="#grid"><i class="fa fa-th-large"></i></a>
								</li>
								<li class="nav-item">
									<a class="nav-link" data-toggle="tab" href="#list"><i class="fa fa-th-list"></i></a>
								</li>
							</ul>
						</div-->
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
						
						<div class="page"  style="display:none;">
							@if($promoproducts->total() == 0)
								<p>Page 0 of 0</p>
							@else
								<p>Page {{ $page }} of {{ $promoproducts->lastPage() }}</p>
							@endif
						</div>
					</div>
					<!-- Tab panes -->
					@if($promoproducts->total() == 0)
						<div class="" align="center">No Records Found!</div>
					@endif	
					<div class="tab-content">
						<div class="tab-pane fade show active" id="grid" role="tabpanel">
							<div class="row" id="productslist">	
									@include('includes.products', ['products' => $promoproducts])
							</div>
						</div>
						
					</div>
					
					<div class="pagination-box" style="float:right;">
						@include('includes.loadmore', ['paginator' => $promoproducts, 'list' => '#productslist', 'endpoint' => 'getproductslist', 'filters' => ['IsPromotion' => 0, 'cid' => $catid, 'bid' => $bid, 'sortby' => $sortby, 'searchkey' => $searchkey]])
					</div>
				</div>
			</div>
		</div>
	</div>
</section>
<!-- End Category Area -->
@endsection
