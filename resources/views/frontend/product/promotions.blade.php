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
								@foreach($products as $product)
									@php
										$name = $product->EnName;
									@endphp
								<div class="col-lg-3 col-md-6 col-6">
									<div class="tab-item">
										<div class="tab-img">
											@if($product->Quantity <= 0)
												<div class="box-no-product"><span class="boxAdjest">Out of Stock</span></div>
											@endif
											<div class="box-Added-product" id="success{{ $product->Id }}" style="display:none;"><span class="boxAdjest">Item has been Added into Your Cart</span></div>
											<div class="box-Added-product" id="setfav{{ $product->Id }}" style="display:none;"><span class="boxAdjest">Item has been Added into Your Favourite List</span></div>
											<div class="box-no-product" id="setfaverror{{ $product->Id }}" style="display:none;"><span class="boxAdjest">Please Login to Add Favourite</span></div>
											<div class="img-box">
											<a href="{{ url('prod/'.$product->UniqueKey) }}">
											@if(trim($product->Image) != '')
												<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="main-img img-fluid" src="{{ url('uploads/product/'.$product->Image) }}" alt="{{ $name }}" title="{{ $name }}">
												<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="sec-img img-fluid" src="{{ url('uploads/product/'.$product->Image) }}" alt="{{ $name }}" title="{{ $name }}">
											@else
												<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="main-img img-fluid" src="{{ config('shop.fallback_img') }}" style="height:286px; width:100%;" alt="{{ $name }}" title="{{ $name }}">
											@endif
											</a>
											</div>
											@if(in_array($product->Id, $favproducts))
												<div class="heartIcon"><i class="fa fa-heart-o" aria-hidden="true" style="padding: 10px 15px; color: #999; font-size: 21px;"></i></div>
											@else
												<div class="layer-box" id="heart{{ $product->Id }}">
												<a href="javascript:void(0);" class="it-fav" data-toggle="tooltip" data-placement="left" title="Favourite" onclick="setfavorite('{{ $product->Id }}')"><img src="{{ url('/images/it-fav.png') }}" alt=""></a>
												</div>
											@endif
										</div>
										<div class="tab-heading">
											<p><a href="{{ url('prod/'.$product->UniqueKey) }}" title="{{ $name }}" alt="{{ $name }}">
											@if(strlen($name) > 30){{ substr($name, 0, 30) }}...@else {{ $name }} @endif</a></p>
										</div>
										
										<div class="img-content d-flex justify-content-between">
											<div class="wid_full">
											@if($product->Price >0 && $product->enquiryProduct ==0)
												<ul class="list-unstyled list-inline price">
													@php	
														$displayprice = $product->Price;
														$price = new \App\Models\Price();
														$actualprice = $price->getGroupPrice($product->Id);
														$displayprice = $price->getDiscountPrice($product->Id);
														$installmentPrice = $price->getInstallmentPrice($displayprice);
														
														$actualprice = $roundObj->roundDecimal($price->getGSTPrice($actualprice, 'SG'));
														$displayprice = $roundObj->roundDecimal($price->getGSTPrice($displayprice, 'SG'));
														$installmentPrice = $roundObj->roundDecimal($price->getInstallmentPrice($displayprice));
													@endphp
													
													@if($displayprice < $actualprice)		
													<li class="list-inline-item">
														S${{ number_format($displayprice, 2) }}
													</li>																	
													<li class="list-inline-item strikeoutprice">S${{ number_format($actualprice, 2) }}</li>
													@else
														<li class="list-inline-item text-center">
															S${{ number_format($displayprice, 2) }}
														</li>
													@endif
												</ul>
												<div class="text-center mt-3">
													or installments of S${{ number_format($installmentPrice, 2) }} with 
												</div>
												<div class="text-center">
													<img src="{{ url('/images/8dc4dab.png') }}" style="width:80px; vertical-align: middle;">
												</div>
											@elseif($product->enquiryProduct ==1)
													<div class="text-center mt-3">
														<div class="prod-price-col-red">CALL FOR ENQUIRY</div>	
													</div>
													<div class="text-center mt-3" style="margin-top:2.8rem!important;">
														Stay Tuned
													</div>
											@else
													<div class="text-center mt-3">
														<div class="prod-price-col-red">COMING SOON</div>	
													</div>
													<div class="text-center mt-3" style="margin-top:2.8rem!important;">
														Stay Tuned
													</div>
											@endif
													<div class="text-center mt-3">
													@if($product->Quantity > 0 && $product->enquiryProduct ==0 && $product->onlineExclusive ==0)
													@if($product->variants()->where('Status',1)->exists() || $product->Price ==0)
														<a href="{{ url('/prod/'.$product->UniqueKey) }}" class="site-btn bg-dark mx-auto textyellow">More Details</a>
													@else
														<a href="javascript:void(0);" data-product-id="{{ $product->Id }}" class="site-btn bg-dark mx-auto textyellow addToCartBtn">Add to Cart</a>
													@endif
												@elseif($product->onlineExclusive == 1 || $product->enquiryProduct ==1)
													<a href="{{ url('/prod/'.$product->UniqueKey) }}" class="site-btn bg-dark mx-auto textyellow">More Details</a>
												@else
													<a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow">Out of Stock</a>
												@endif
													</div>
											</div>
										</div>
									</div>
								</div>
								@endforeach
							</div>
						</div>
						
					</div>
					<div class="pagination-box" style="float:right;">
						@if ($products->hasPages() && 1==2)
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
						
						@if($products->total() > 20)
						<a href="javascript:void(0);" id="loadmore" class="loadmorebtn mx-auto">Load More</a>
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
$(document).ready(function() {
	$('#sortby').change(function() {
		var sortby = $('#sortby').val();
		var showrecord = $('#showrecord').val();
		var cid = "{{ $catid }}";
		var bid = "{{ $bid }}";
		if(sortby != '' && showrecord != '') {
			window.location = "{{ url('/promotions/') }}"+"?sortby="+sortby+"&show="+showrecord+"&cid="+cid+"&bid="+bid;
		}
	});
	$('#showrecord').change(function() {
		var sortby = $('#sortby').val();
		var showrecord = $('#showrecord').val();
		var cid = "{{ $catid }}";
		var bid = "{{ $bid }}";
		if(sortby != '' && showrecord != '') {
			window.location = "{{ url('/promotions/') }}"+"?sortby="+sortby+"&show="+showrecord+"&cid="+cid+"&bid="+bid;
		}
	});

	$('#loadmore').click(function() {
		var sortby = $('#sortby').val();
		var showrecord = $('#showrecord').val();
		var cid = "{{ $catid }}";
		var bid = "{{ $bid }}";
		var pagenum = $('#pagenum').val();
		pagenum = parseInt(pagenum) + 1;
		$('#pagenum').val(pagenum);
		var token = "{!! csrf_token() !!}";
		$.ajax({
			type: "POST",
			url: '{{ url("/") }}/getproductslist',				
			data: {'page': pagenum, 'IsPromotion': '1', 'cid': cid, 'bid': bid, 'sortby': sortby, 'show': showrecord, 'searchkey': ''},
			headers: {'X-CSRF-TOKEN': token},		
			success: function(response) {
				
				if(response != '') {
					$('#productslist').append(response);
				} else {
					$('#loadmore').hide();
				}
			},error: function(ts) {				
				console.log("Error:"+ts.responseText);  
			}
		});
	});		
});

function setbrand(brandid) {	
	var cid = "{{ $catid }}";
	var bid = "{{ $bid }}";
	var isChecked = $("#brand"+brandid).is(":checked");
	if(isChecked) {
		if(bid != '') {
			bid = bid + "," + brandid;
		} else {
			bid = brandid;
		}
	} else {
		var bids = bid.split(',');
		bids = $.grep(bids, function(value) {
		  return value != brandid;
		});
		bid = bids.join(',');
	}
	var sortby = $('#sortby').val();
	var showrecord = $('#showrecord').val();
	window.location = "{{ url('/promotions/') }}"+"?sortby="+sortby+"&show="+showrecord+"&cid="+cid+"&bid="+bid;
}

function setcategory(catagoryid) {
	var sortby = $('#sortby').val();
	var showrecord = $('#showrecord').val();	
	var bid = "{{ $bid }}";
	var catid = "{{ $catid }}";
		
	var isChecked = $("#category"+catagoryid).is(":checked");
	if(isChecked) {
		if(catid != '') {
			catid = catid + "," + catagoryid;
		} else {
			catid = catagoryid;
		}
	} else {
		var cids = catid.split(',');
		cids = $.grep(cids, function(value) {
		  return value != catagoryid;
		});
		catid = cids.join(',');
	}
	
	//if(sortby != '' && showrecord != '') {
		window.location = "{{ url('/promotions/') }}"+"?sortby="+sortby+"&show="+showrecord+"&cid="+catid+"&bid="+bid;
	//}
}

// add to cart button click event
document.querySelectorAll('.addToCartBtn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
		let btnObj = this;
		btnObj.innerHTML = "{{__('labels.adding_to_cart')}}";
		let productId = this.dataset.productId;
		btnObj.disabled = true;
		let results = await addToCartProduct({ productId: productId, qty: 1, variantId: null}).always(() => {
			btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
			btnObj.disabled = false;
		});
		if(results.status)
		{
			console.log(results.data.cart_items);
			document.getElementById('cartcount').innerText = results.data.cart_items;
			document.getElementById('mcartcount').innerText = results.data.cart_items;
			$('#success'+productId).show();
			$('.box-Added-product').delay(5000).fadeOut('fast');
		}
		btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
		btnObj.disabled = false;
    });
});

function setfavorite(ProdId) {
	var token = "{!! csrf_token() !!}";
	$.ajax({
		type: "POST",
		url: '{{ url("/") }}/addtofavorite',				
		data: {'prodid': ProdId},
		headers: {'X-CSRF-TOKEN': token},		
		success: function(response) {
			console.log(response);
			if(response == 'Success') {				
				$('#setfav'+ProdId).show();
				$('.box-Added-product').delay(5000).fadeOut('fast');
				$('#heart'+ProdId).html('<div class="heartIcon"><i class="fa fa-heart-o" aria-hidden="true" style="padding: 10px 15px; color: #999; font-size: 21px;"></i></div>');
			} else {
				$('#setfaverror'+ProdId).show();
				$('#setfaverror'+ProdId).delay(5000).fadeOut('fast');	
			}
		},error: function(ts) {				
			console.log("Error:"+ts.responseText);  
		}
	});
}
</script>
@endpush