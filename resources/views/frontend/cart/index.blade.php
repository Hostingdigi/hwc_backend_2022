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
												@if($cart['image'] != '')															
												<img src="{{ url('uploads/product/'.$cart['image']) }}" alt="{{ $productName }}" width="100" title="{{ $productName }}">
												@else
												<img src="{{ url('images/noimage.png') }}" alt="{{ $productName }}" title="{{ $productName }}" width="100">
												@endif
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
												<input type="button" value="-" class="minus" onclick="updateqty('minus', '{{ $productid }}', '{{ $maxqty }}', '{{ $productName }}', '{{ $variantId }}',this);" data-rowId="{{  $cartRowId }}">
												<input type="number" step="1" min="1" max="10" value="{{ $cart['qty'] }}" class="qty text" id="qty{{ $cart['productId'] }}_{{ $variantId }}" size="4" readonly name="qty{{ $cart['productId'] }}">
												<input type="button" value="+" class="plus" onclick="updateqty('plus', '{{ $productid }}', '{{ $maxqty }}', '{{ $productName }}', '{{ $variantId }}',this);" data-rowId="{{  $cartRowId }}">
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
						<li id="dis" style="display:none;"></li>
						<li class="mt-3" style="font-size: 18px;color:#000;font-weight: 900 !important;">Grand Total <span id="grandtotal" style="color:#000 !important;">S${{ number_format(($subtotal+$gst),2) }}</span></li>
					</ul>
					<div class="cart-btns text-right">
						<a href="{{url('checkout')}}" class="chq-out btn">Checkout</a>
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
					<div class="alert dancer" id="notlogin" style="display:none;"></div>
					<div class="alert success" id="applied" style="display:none;"></div>
					<form action="#">
						<input type="text" name="couponcode" id="couponcode" value="{{ $couponcode }}" placeholder="Your Coupon">
						<a type="button" class="redbtn" id="applycoupon">Apply Code</a>
						<a href="{{ url('/cancelcoupon') }}" class="btn btn-warning" id="cancelcoupon" style="@if($couponcode == '') display:none; @endif float:right;">Cancel Coupon</a>
					</form>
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
		document.querySelector('a.chq-out').style.display = 'none';
		window.location.href = "{{url('clearcart')}}";
	});
	
	$(document).ready(function() {
	
	$('#updatecart').click(function() {
		$('#updatecartfrm').submit();
	});
	
	$('#applycoupon').click(function() {
		var couponcode = $('#couponcode').val();
		var customer = '';		
		
		var cartitems = $("input[name='cartitems[]']").map(function () {
			return this.value; // $(this).val()
		}).get();
		if(cartitems) {
			cartitems = cartitems.join('|');
		}
		
		@if(Session::has('customer_id'))
			customer = "{{ Session::get('customer_id') }}";
		@endif	
		if(customer != '') {
			if(couponcode != '') {
				var token = "{!! csrf_token() !!}";		
				$.ajax({
					type: "POST",
					url: '{{ url("/") }}/applycouponcode',				
					data: {'customer': customer, 'couponcode': couponcode, 'cartitems': cartitems},
					headers: {'X-CSRF-TOKEN': token},		
					success: function(response) {				
						console.log(response);
						if(response != '') {
							if(response == 'Coupon Code Usage Limit Exceeded!' || response == 'Invalid Coupon Code!' || response == 'Coupon Code Expired!') {
								$('#notlogin').html(response);
								$('#notlogin').show();
								$('#cancelcoupon').hide();
								$('#applycoupon').show();
							} else {
								var result = response.split('|');
								if(result.length > 0) {
									$('#notlogin').html('');
									$('#notlogin').hide();
									$('#subtotal').html('$'+result[1]);
									$('#gst').html('$'+result[2]);
									$('#dis').html('Discount ('+result[4]+') <span id="discountamt">$'+result[0]+'</span>');
									$('#dis').show();
									$('#grandtotal').html('$'+result[3]);
									$('#cancelcoupon').show();
									$('#applycoupon').hide();
								}
							}
						} else {
							$('#notlogin').html('Invalid Coupon Code!');
							$('#notlogin').show();
							$('#cancelcoupon').hide();
							$('#applycoupon').show();
						}
					},error: function(ts) {				
						console.log("Error:"+ts.responseText);  
					}
				});
			}
		} else {
			$('#notlogin').html('Please login to use coupon code!');
			$('#notlogin').show();
		}
	});
	
	@if(Session::has('couponcode'))
		@if(Session::get('couponcode') != '')
			var couponcode = "{{ Session::get('couponcode') }}";
			var customer = '';		
			
			var cartitems = $("input[name='cartitems[]']").map(function () {
				return this.value; // $(this).val()
			}).get();
			if(cartitems) {
				cartitems = cartitems.join('|');
			}
			
			@if(Session::has('customer_id'))
				customer = "{{ Session::get('customer_id') }}";
			@endif	
			if(customer != '') {
				if(couponcode != '') {
					var token = "{!! csrf_token() !!}";		
					$.ajax({
						type: "POST",
						url: '{{ url("/") }}/applycouponcode',				
						data: {'customer': customer, 'couponcode': couponcode, 'cartitems': cartitems},
						headers: {'X-CSRF-TOKEN': token},		
						success: function(response) {				
							console.log(response);
							if(response != '') {
								if(response == 'Coupon Code Usage Limit Exceeded!' || response == 'Invalid Coupon Code!' || response == 'Coupon Code Expired!') {
									$('#notlogin').html(response);
									$('#notlogin').show();
									$('#cancelcoupon').hide();
								} else {
									var result = response.split('|');
									if(result.length > 0) {
										$('#notlogin').html('');
										$('#notlogin').hide();
										$('#subtotal').html('S$'+result[1]);
										$('#gst').html('S$'+result[2]);
										$('#dis').html('Discount ('+result[4]+') <span id="discountamt">S$'+result[0]+'</span>');
										$('#dis').show();
										$('#grandtotal').html('S$'+result[3]);
										$('#cancelcoupon').show();
									}
								}
							} else {
								$('#notlogin').html('Invalid Coupon Code!');
								$('#notlogin').show();
								$('#cancelcoupon').hide();
							}
						},error: function(ts) {				
							console.log("Error:"+ts.responseText);  
						}
					});
				}
			}
		@endif	
	@endif
});
	
function updateqty(action, productid, maxqty, prodname, optionid, thisObj)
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
						document.getElementById('subtotal').innerHTML = 'S$'+result[1];
						document.getElementById('gst').innerHTML = 'S$'+result[2];
						document.getElementById('grandtotal').innerHTML = 'S$'+result[3];
						$('#discountamt').html('S$'+result[4]);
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
</script>
@endpush