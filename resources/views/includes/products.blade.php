{{--
	Product cards of the storefront listings (category, brand, promotions, new arrivals, search) and of
	their "Load More" (ProductController::getproductslist).
	$products: the products; $withOptions (optional): Product::idsWithActiveOptions() of them, so a
	card needs no query to know whether it has options; $favproducts: the customer's favourite ids.
--}}
@php
	$roundObj ??= app(\App\Services\OrderServices::class);
	$price = new \App\Models\Price();
@endphp
@foreach($products as $product)
@php
	$name = $product->EnName;
	$url = url('prod/'.$product->UniqueKey);
	$image = \App\Support\WebpImages::url('product', $product->Image, \App\Support\Media::url('product', $product->Image, config('shop.fallback_img')));
	$enquiry = (int) $product->enquiryProduct === 1;
	$hasOptions = isset($withOptions) ? isset($withOptions[$product->Id]) : $product->variants()->where('Status', 1)->exists();
@endphp
<div class="col-lg-3 col-md-6 col-6">
	<div class="tab-item">
		<div class="tab-img">
			@if($product->Quantity <= 0)
				<div class="box-no-product"><span class="boxAdjest">Out of Stock</span></div>
			@endif
			<div class="img-box">
				<a href="{{ $url }}">
					<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="main-img img-fluid" src="{{ $image }}" {!! \App\Support\ImageSize::attributes($image, 660, 660) !!} alt="{{ $name }}" title="{{ $name }}">
					@if(trim((string) $product->Image) !== '')
						<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="sec-img img-fluid" src="{{ $image }}" {!! \App\Support\ImageSize::attributes($image, 660, 660) !!} alt="{{ $name }}" title="{{ $name }}">
					@endif
				</a>
			</div>
			@include('includes.fav-heart', ['productId' => $product->Id])
		</div>
		<div class="tab-heading">
			<p><a href="{{ $url }}" title="{{ $name }}">{{ \Illuminate\Support\Str::limit($name, 30, '...') }}</a></p>
		</div>
		<div class="img-content d-flex justify-content-between">
			<div class="wid_full">
				@if($product->Price > 0 && !$enquiry)
					@php
						$actualprice = $roundObj->roundDecimal($price->getGSTPrice($price->getGroupPrice($product->Id), 'SG'));
						$displayprice = $roundObj->roundDecimal($price->getGSTPrice($price->getDiscountPrice($product->Id), 'SG'));
					@endphp
					<ul class="list-unstyled list-inline price">
						<li class="list-inline-item {{ $displayprice < $actualprice ? '' : 'text-center' }}">S${{ number_format($displayprice, 2) }}</li>
						@if($displayprice < $actualprice)
							<li class="list-inline-item strikeoutprice">S${{ number_format($actualprice, 2) }}</li>
						@endif
					</ul>
				@else
					<div class="text-center mt-3">
						<div class="prod-price-col-red">{{ $enquiry ? 'CALL FOR ENQUIRY' : 'COMING SOON' }}</div>
					</div>
					<div class="text-center mt-3" style="margin-top:2.8rem!important;">Stay Tuned</div>
				@endif
				<div class="text-center mt-3">
					@if($product->Quantity > 0 && !$enquiry && (int) $product->onlineExclusive === 0)
						@if($hasOptions || $product->Price == 0)
							<a href="{{ $url }}" class="site-btn bg-dark mx-auto textyellow">More Details</a>
						@else
							<a href="javascript:void(0);" onclick="addtocart('{{ $product->Id }}', this);" class="site-btn bg-dark mx-auto textyellow">Add to Cart</a>
						@endif
					@elseif($enquiry || (int) $product->onlineExclusive === 1)
						<a href="{{ $url }}" class="site-btn bg-dark mx-auto textyellow">More Details</a>
					@else
						<a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow">Out of Stock</a>
					@endif
				</div>
			</div>
		</div>
	</div>
</div>
@endforeach
