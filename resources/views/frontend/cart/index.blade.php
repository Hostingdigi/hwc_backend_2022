@extends('layouts.app')
@section('content')
<!-- Shopping Cart -->
<section class="shopping-cart">
	<div class="container">
		@includeIf('frontend.messages')
		<div class="alert dancer" id="notavailable" style="display:nones;"></div>
		@if(!empty($cartdata))
		<div class="row" id="cartContainer">
			<div class="col-md-8">
				<div class="cart-table table-responsive">	
					<form action="{{ url('updatecart') }}" method="post" name="updatecartfrm" id="updatecartfrm">
						@csrf
						<table class="table">
							<thead>
								<tr>
									<th class="t-pro">Product</th>
									<th class="t-price">Price</th>
									<th class="t-qty">Quantity</th>
									<th class="t-total">Total</th>
									<th class="t-rem"></th>
								</tr>
							</thead>
							<tbody>
								@php 
									$productqty = $productid = '';
								@endphp
								@foreach($cartdata as $ck => $cart)
									@php
										$cartRowId = $cart['row_key'];
										$productName = $cart['productName'];
										$productqty = $cart['qty'];
										$productid = $cart['productId'];
										$variantId = $cart['option_id'];
										$product = \App\Models\Product::where('Id', '=', $productid)->select('UniqueKey', 'Quantity', 'cust_qty_per_day')->first();
										$maxqty = $product->Quantity;
										if(($product->cust_qty_per_day < $product->Quantity) && $product->cust_qty_per_day > 0) {
											$maxqty = $product->cust_qty_per_day;
										}
									@endphp	
								<tr>
									<td class="t-pro d-flex">
										<div class="t-img">
											<a href="{{ url('prod/'.$product->UniqueKey) }}">
												<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" 
													width="100" src="{{ trim($cart['image']) != '' ? url('uploads/product/'.$cart['image']) : config('shop.fallback_img')}}" alt="{{ $productName }}">
											</a>
										</div>
										<div class="t-content">
											<p class="t-heading"><a href="{{ url('/prod/'.$product->UniqueKey) }}">{{ $productName }}</a></p>
											@if($cart['productoption'])
											<p>Option: {{ $cart['productoption'] }}</p>
											@endif
										</div>
									</td>
									<td class="t-price" style="width:15%;">S${{ number_format($cart['price'], 2) }}</td>
									<td class="t-qty" style="width:14%;">
										<div class="qty-box">
											<div class="quantity buttons_added">
												<input type="button" value="-" class="minus" onclick="updateQty('minus', '{{ $productid }}', '{{ $maxqty }}', '{{ $productName }}', '{{ $variantId }}',this);" data-rowId="{{  $cartRowId }}">
												<input type="number" step="1" min="1" max="10" value="{{ $cart['qty'] }}" class="qty text" id="qty{{ $cart['productId'] }}_{{ $variantId }}" size="4" readonly name="qty{{ $cart['productId'] }}">
												<input type="button" value="+" class="plus" onclick="updateQty('plus', '{{ $productid }}', '{{ $maxqty }}', '{{ $productName }}', '{{ $variantId }}',this);" data-rowId="{{  $cartRowId }}">
												<input type="hidden" name="cartitems[]" value="{{ $cart['productId'] }}">
											</div>
										</div>
									</td>
									<td class="t-total" style="width:15%;" id="t-total{{ $cart['productId'] }}_{{ $variantId }}">S${{ number_format($cart['total'], 2) }}</td>
									<td class="t-rem" style="width:5%;">
										<a href="{{ url('removecartitem/'.$cartRowId.'/'.$cart['productId']) }}">
											<i class="fa fa-trash-o"></i>
										</a>
									</td>
								</tr>
								@endforeach						
							</tbody>
						</table>
					</form>
				</div>
			</div>
			<div class="col-md-4">
				<div class="crt-sumry">
					<h5>Cart Summary</h5>
					<ul class="list-unstyled">
						<li>Subtotal
							<span id="subtotal">S${{ $subtotal }}</span>
							@if(!empty($taxLabelOnly))
							<small style="word-break: break-word;"><br>[w/o - {{$taxLabelOnly}}]</small>
							@endif
						</li>						
						<li>{{ $taxtitle }} <span id="gst">S${{ $gst }}</span></li>						
						<li id="dis" @style(['display:none' => $discount <= 0])>Discount (<span id="discounttext">{{ $discounttext }}</span>) <span id="discountamt">- S${{ $discount }}</span></li>
						<li class="mt-3" style="font-size: 18px;color:#000;font-weight: 900 !important;">Grand Total <span id="grandtotal" style="color:#000 !important;">S${{ $grandtotal }}</span></li>
					</ul>
					<div class="cart-btns text-right">
						<button type="button" class="chq-out">Checkout</button>
						<!-- <a href="{{ session()->has('punchout') ? url('punchout/checkout') : url('checkout') }}" class="chq-out btn">Checkout</a> -->
					</div>
				</div>
				
				<div class="crt-sumry" style="background:none; padding:23px 10px 30px;">
					<div class="cart-btns text-right">
						<button class="up-cart" id="clearCart" style="margin-right:10px;">{{__('labels.clear_cart')}}</button>
						<!-- <button type="button" class="up-cart" id="updatecart">Update Cart</button -->
					</div>
				</div>
				
			</div>
			<div class="col-md-4">
				<div class="coupon">
					<h6>Discount Coupon</h6>
					<p>Enter your coupon code if you have one</p>
					<div class="alert alert-danger" id="couponerror" @style(['display:none' => ! $couponNotice])>{{ $couponNotice }}</div>
					<div class="alert alert-success" id="applied" @style(['display:none' => $couponcode === ''])>@if($couponcode !== '')Coupon "{{ $couponcode }}" applied.@endif</div>
					@auth
					<form id="couponform" action="#" onsubmit="return false;">
						<input type="text" name="couponcode" id="couponcode" value="{{ $couponcode }}" placeholder="Your Coupon" maxlength="50" autocomplete="off" @if($couponcode !== '') readonly @endif>
						<a href="javascript:void(0)" role="button" class="redbtn" id="applycoupon" @style(['display:none' => $couponcode !== ''])>Apply Code</a>
						<a href="{{ url('/cancelcoupon') }}" class="btn btn-warning" id="cancelcoupon" @style(['display:none' => $couponcode === '', 'float:right'])>Cancel Coupon</a>
					</form>
					@else
					<p><a href="{{ url('login') }}">Login</a> to use a coupon code.</p>
					@endauth
				</div>
			</div>
		</div>
		@endif
		<div class="row" id="emptyCart" style="display: {{ empty($cartdata) ? 'block' : 'none' }};">
			<div class="col-md-12">
				<div align="center">
					<p>You have no items in your shopping cart.</p>
					<p style="margin-top:15px;"><a href="{{ url('/') }}">Click here</a> to continue shopping.</p>
				</div>
			</div>
		</div>
	</div>
</section>
@endsection
@push('child-scripts')
<script type="text/javascript">
	
	document.getElementById('clearCart').addEventListener('click', function() {
		this.textContent = "{{__('labels.clearing_cart')}}";
		document.querySelector('button.chq-out').style.display = 'none';
		window.location.href = "{{url('clearcart')}}";
	});
	
	
	$(document).ready(function() {

	$('#updatecart').click(function() {
		$('#updatecartfrm').submit();
	});
	
	// Discount coupon: the server checks the code against the signed-in customer's own cart and returns the new totals.
	function applyCoupon() {
		var couponcode = $.trim($('#couponcode').val());
		if (couponcode === '') {
			$('#couponerror').text('Please enter a coupon code.').show();
			return;
		}

		var btn = $('#applycoupon');
		btn.css('pointer-events', 'none').text('Applying...');
		$('#couponerror').hide();

		$.ajax({
			type: 'POST',
			url: @json(url('applycouponcode')),
			data: {couponcode: couponcode},
			headers: {'X-CSRF-TOKEN': @json(csrf_token())},
			dataType: 'json'
		}).done(function (res) {
			showCartTotals(res);
			$('#applied').text(res.message).show();
			$('#couponcode').val(res.couponcode).prop('readonly', true);
			$('#cancelcoupon').show();
			btn.hide();
		}).fail(function (xhr) {
			var res = xhr.responseJSON || {};
			if (res.subtotal !== undefined) showCartTotals(res);
			$('#couponerror').text(res.message || 'Could not apply the coupon. Please try again.').show();
			$('#applied').hide();
		}).always(function () {
			btn.css('pointer-events', '').text('Apply Code');
		});
	}

	$('#applycoupon').on('click', applyCoupon);
	$('#couponcode').on('keydown', function (e) {
		if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); }
	});
});

// Cart summary from the server: {subtotal, gst, discount, discountText, grandtotal}.
function showCartTotals(t) {
	$('#subtotal').text('S$' + t.subtotal);
	$('#gst').text('S$' + t.gst);
	if (parseFloat(t.discount) > 0) {
		$('#discounttext').text(t.discountText);
		$('#discountamt').text('- S$' + t.discount);
		$('#dis').show();
	} else {
		$('#dis').hide();
	}
	$('#grandtotal').text('S$' + t.grandtotal);
}

function updateQty(action, productid, maxqty, prodname, optionid, thisObj)
{
	let rowId = thisObj.dataset.rowid;
	let qty = $('#qty'+productid+"_"+optionid).val();
	if(action == 'minus') {
		if(qty > 1) {
			qty = parseInt(qty) - 1;
			$('#qty'+productid+"_"+optionid).val(qty);
		}
	} else {
		qty = parseInt(qty) + 1;
		$('#qty'+productid+"_"+optionid).val(qty);
	}
	if(qty >= 1) {
		if(qty > maxqty) {
			$('#notavailable').html('Required quantity not available for "'+prodname+'"');
			$('#notavailable').show();
		} else {
			$('#notavailable').html('');
			$('#notavailable').hide();
			
			webApi.post('{{ url("updatecartqty") }}', {prodid: productid, qty : qty, optionid : optionid, rowid : rowId}, function() {
				// btnObj.disabled = true;
			}).done(response => {
				let returnValue = response.status;
				if(response.status) {
					let result = response.data.values.split('|');
					if(result.length > 0) {
						document.getElementById('t-total'+productid+"_"+optionid).innerHTML = 'S$'+result[0];
						showCartTotals(response.data); // same totals as the page and the coupon box
					}
				} else {
					let alertDivS = document.getElementById('notavailable');
					alertDivS.style.display = 'block';
					alertDivS.innerHTML = response.message;
					setTimeout(() => {
						window.location.href = "{{url('cart')}}";
					},2000);
				}
			}).fail(error => {
				console.log("Error : " + JSON.stringify(error));
			}).always(() => {
				// btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
				// btnObj.disabled = false;
			});
		}
	}
}

document.querySelectorAll('button.chq-out').forEach(function(btn) {
	btn.addEventListener('click', function() {
		window.location.href = @json(session()->has('punchout') ? url('punchout/checkout') : url('checkout'));
	});
});

</script>
@endpush