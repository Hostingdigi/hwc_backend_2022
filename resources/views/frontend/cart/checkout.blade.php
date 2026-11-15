@extends('layouts.app')
@section('content')
<!-- Header section end -->
<section id="breadcrumbs" class="breadcrumbs">
    <div class="container">
    	<ol>
        	<li><a href="{{ url('/') }}">Home</a></li>
		  	<li><a href="{{ url('cart') }}">Cart</a></li>
		  	<li><div class="pageheading">Checkout</div></li>
        </ol>
    </div>
</section>
@php
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
@endphp
<!-- Checkout -->
<section class="checkout">
	<form action="{{ url('placeorder') }}" method="post" name="checkoutfrm" id="checkoutfrm" onsubmit="return checkoutvalidate();">
		@csrf
		<input type="hidden" name="user_id" id="user_id" value="{{ $user->cust_id ?? '' }}">
		<div class="container">
			<div class="row">
				<div class="col-md-7">                        
					<h5>Billing Information</h5>
					<div class="row">
						<div class="col-md-6">
							<label>First Name*</label>
							<input type="text" name="bill_fname" required id="bill_fname" value="{{ $user->cust_firstname ?? '' }}" placeholder="Your first name">
						</div>
						<div class="col-md-6">
							<label>Last Name*</label>
							<input type="text" name="bill_lname" required id="bill_lname" value="{{ $user->cust_lastname ?? '' }}" placeholder="Your last name">
						</div>
						<div class="col-md-6">
							<label>Email Address*</label>
							<input type="text" name="bill_email" required id="bill_email" value="{{ $user->cust_email ?? '' }}" placeholder="Your email address">
						</div>
						<div class="col-md-6">
							<label>Phone*</label>
							<input type="text" name="bill_mobile" required value="{{ $user->cust_phone ?? '' }}" placeholder="Your phone number">
						</div>
						<div class="col-md-12">
							<label>Address*</label>
							<input type="text" name="bill_ads1" required value="{{ $user->cust_address1 ?? '' }}" placeholder="Address line 1">
							<input type="text" name="bill_ads2" value="{{ $user->cust_address2 ?? '' }}" placeholder="Address line 2">
						</div>
						<div class="col-md-6 contry">
							<label>Country*</label>								
							<select class="country" name="bill_country" id="bill_country" required>
								<option value="">Select Country</option>
								@foreach($countries as $country)
								<option value="{{ $country->countrycode }}" @if($country->countrycode == $countryCode) selected @endif >
									{{ $country->countryname }}
								</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-6">
							<label>Town/City*</label>
							<input type="text" name="bill_city" required value="{{ $user->cust_city ?? '' }}" placeholder="Your town or city name">
						</div>
						<div class="col-md-6">
							<label>State/Province*</label>
							<input type="text" name="bill_state" required value="{{ $user->cust_state ?? '' }}" placeholder="Your state or province">
						</div>
						<div class="col-md-6">
							<label>Postal/Zip Code*</label>
							<input type="text" name="bill_zip" required value="{{ $user->cust_zip ?? '' }}" placeholder="Your postal or zip code">
						</div>
						<div class="col-md-12">
							<ul class="list-unstyled">                                        
								<li><input type="checkbox" value="1" id="bill_company" name="bill_company" data-gtm-form-interact-field-id="0"><label for="bill_company">Bill this order to Company</label></li>
							</ul>
						</div>
						<div class="col-md-12" style="display:none;" id="cmp_div">
							<label>Company Name*</label>
							<input type="text" name="bill_compname" id="bill_compname" value="" placeholder="Company name">
						</div>
						<div class="col-md-12">
							<ul class="list-unstyled">                                        
								<li>
									<input type="checkbox" value="1" id="shipaddress" name="shipaddress" checked>
									<label for="shipaddress">Ship To Same Address?</label>
								</li>
							</ul>
						</div>
						<div class="col-md-12" id="showshipaddress" style="display:none;">
							<h5>Shipping Information</h5>
							<div class="row">
								<div class="col-md-6">
									<label>First Name*</label>
									<input type="text" name="ship_fname" id="ship_fname" value="" placeholder="Your first name">
								</div>
								<div class="col-md-6">
									<label>Last Name*</label>
									<input type="text" name="ship_lname" id="ship_lname" value="" placeholder="Your last name">
								</div>
								<div class="col-md-6">
									<label>Email Address*</label>
									<input type="text" name="ship_email" id="ship_email" value="" placeholder="Your email address">
								</div>
								<div class="col-md-6">
									<label>Phone*</label>
									<input type="text" name="ship_mobile" id="ship_mobile" value="" placeholder="Your phone number">
								</div>									
								<div class="col-md-12">
									<label>Address*</label>
									<input type="text" name="ship_ads1" id="ship_ads1" value="" placeholder="Address line 1">
									<input type="text" name="ship_ads2" value="" placeholder="Address line 2">
								</div>
								<div class="col-md-6 contry">
									<label>Country*</label>
									<select class="country" name="ship_country" id="ship_country" >
										<option value="">Select Country</option>
										@foreach($countries as $country)
										<option value="{{ $country->countrycode }}">{{ $country->countryname }}</option>
										@endforeach
									</select>
								</div>
								<div class="col-md-6">
									<label>Town/City*</label>
									<input type="text" name="ship_city" id="ship_city" value="" placeholder="Your town or city name">
								</div>
								<div class="col-md-6">
									<label>State/Province*</label>
									<input type="text" name="ship_state" id="ship_state" value="" placeholder="Your state or province">
								</div>
								<div class="col-md-6">
									<label>Postal/Zip Code*</label>
									<input type="text" name="ship_zip" id="ship_zip" value="" placeholder="Your postal or zip code">
								</div>
							</div>
						</div>
						
						
						<div class="col-md-12 contry">
							<label>If Item(s) Unavailable*</label>								
							<select class="country" name="if_items_unavailabel" id="if_items_unavailabel" required>
								<option value="">Please Select</option>
								<option value="1" @if(Session::has('if_unavailable')) @if(Session::get('if_unavailable') == '1') selected @endif @endif>Call me</option>
								<option value="2" @if(Session::has('if_unavailable')) @if(Session::get('if_unavailable') == '2') selected @endif @endif>Do not replace</option>
								<option value="3" @if(Session::has('if_unavailable')) @if(Session::get('if_unavailable') == '3') selected @endif @endif>Replace with similar item(s)</option>
							</select>
						
						</div>

						<div class="col-md-12 contry">
							<label>Delivery Notes</label>								
							<textarea name="delivery_instructions" id="delivery_instructions" value="" placeholder="Delivery Notes" rows="3" style="border-radius:0px"></textarea>
						
						</div>
					</div>
				</div>
				<div class="col-md-5">
					<div class="row">
						<div class="col-md-12">
							<div class="order-review">
								<h5>Order Review</h5>
								<div class="review-box">
									<ul class="list-unstyled">
										<li>Product <span>Total</span></li>
										@if($cartdata)
											@foreach($cartdata as $cartkey => $cart)
											<li class="d-flex justify-content-between">
												<div class="pro">
													<div class="row">
													<div class="col-md-3">
														@if($cart['image'] != '')															
															<img src="{{ url('/uploads/product/'.$cart['image']) }}" alt="{{ $cart['productName'] }}" width="100%">
														@else
															<img src="{{ url('/images/noimage.png') }}" alt="{{ $cart['productName'] }}" width="100%">
														@endif
													</div>
													<div class="col-md-9 no-pm">
														<p>{{ $cart['productName'] }}</p>
														<p class="hint">{{ $cart['qty'] }} X S${{ number_format($roundObj->roundDecimal($cart['price']),2) }}</p>
														@if($cart['productoption'])
															<p class="hint">Option: {{ $cart['productoption'] }}</p>
														@endif
														
													</div>
												</div>
												</div>
												<div class="prc">
													<p>S${{ number_format($roundObj->roundDecimal($cart['total']),2) }}</p>
												</div>
											</li>
											@endforeach
										@endif
										
										<li id="grandtotal">Sub Total 
										<span>S${{ $subtotal }}</span>
										    @if(!empty($taxLabelOnly))
                    						<small style="word-break: break-word;"><br>[w/o - {{$taxLabelOnly}}]</small>
                    						@endif
										</li>
										<!-- <li id="tax">{{ $taxtitle }} <span>${{ $gst }}</span></li>
										@if($discount != 0 && $discounttext != '')<li id="dis">Discount({{ $discounttext }})<span>${{ number_format($discount, 2) }}</span></li>@endif
										<li id="grandtotal">Grand Total <span>${{ $grandtotal }}</span></li> -->
									</ul>
								</div>
							</div>
						</div>
						
						
						<div class="col-md-12" style="font-size:16px;" id="freedeliverymsg">
							
							<strong>{{ $showfreedeliverymsg }}</strong>
							
						</div>
						
						
						<div class="col-md-12">
							<div class="pay-meth">
								<h5>Delivery Method</h5>
								<div class="pay-box">
									<ul class="list-unstyled" id="shipmethods">
										@foreach($deliverymethods as $deliverymethod)
										<li>
											<input type="radio" id="deliverymethod{{ $deliverymethod->Id }}" name="deliverymethod" value="{{ $deliverymethod->Id }}" @if(Session::has('deliverymethod')) @if(Session::get('deliverymethod') == $deliverymethod->Id) checked @endif @endif>
											<label for="deliverymethod{{ $deliverymethod->Id }}"><span><i class="fa fa-circle"></i></span>{{ $deliverymethod->EnName }}</label>
										</li>
										@endforeach
									</ul>
									<span id="deliveryerror" style="display:none; color:red;">Select Delivery Method!</span>
								</div>
							</div>
							@php
								$selfcollectmsg = '';
								$psettings = \App\Models\PaymentSettings::where('id', '=', '1')->select('self_collection_note')->first();
								if($psettings) {
									$selfcollectmsg = $psettings->self_collection_note;
								}
							@endphp
							@if($selfcollectmsg != '')
							<div class="col-md-12" style="font-size:16px; padding-top:15px; padding-bottom:0; color:red;" id="selfcollectionmsg">
								<strong>{{ $selfcollectmsg }}</strong>								
							</div>
							@endif
							<button type="submit" name="button" class="ord-btn" id="placeorder">Proceed</button>
						</div>
					</div>
				</div>
			</div>
		</div>
		</form>
	</section>
	@endsection
@push('child-scripts')		
<script type="text/javascript">
document.getElementById('bill_company').addEventListener('change', function() {
	let cmpDiv = document.getElementById('cmp_div');
	let billCompName = document.getElementById('bill_compname');
	billCompName.value = '';
	if(this.checked) {
		cmpDiv.style.display = 'block';
		billCompName.setAttribute('required', 'required');
	} else {
		billCompName.removeAttribute('required');
		cmpDiv.style.display = 'none';
	}
});

document.getElementById('shipaddress').addEventListener('change', function() {
	let showShipAddress = document.getElementById('showshipaddress');
	let shipFields = ['ship_fname', 'ship_lname', 'ship_email', 'ship_mobile', 'ship_country', 'ship_city', 'ship_state', 'ship_ads1', 'ship_zip'];
	if(this.checked) {
		shipFields.forEach(function(fieldId) {
			const el = document.getElementById(fieldId);
			el.value = '';
			el.removeAttribute('required');
		});
		showShipAddress.style.display = 'none';
	} else {
		shipFields.forEach(function(fieldId) {
			const el = document.getElementById(fieldId);
			el.value = '';
			el.setAttribute('required', 'required');
		});
		showShipAddress.style.display = 'block';
	}
});

document.getElementById('bill_country').addEventListener('change', function() {
	if(document.getElementById('shipaddress').checked) updateShippingMethods(this.value);
});

document.getElementById('ship_country').addEventListener('change', function() {
	updateShippingMethods(this.value);
});

function updateShippingMethods(country)
{
	webApi.post('{{ url("getdeliverymethods") }}', {subtotal: '{{ $subtotal }}', 'country': country})
		.done(response => {
			let deliveryMethods = response.data.deliveryMethods;
			document.getElementById('freedeliverymsg').innerHTML = response.data.freeDeliveryMessage ?
				'<strong>'+response.data.freeDeliveryMessage+'</strong>' : '';
		
			if(deliveryMethods.length) {
				let shippingMethodsHtml = '';
				deliveryMethods.forEach(function(item) {
					let shippingId = item.id;
					let shippingName = item.name;
					shippingMethodsHtml += `<li><input type="radio" id="deliverymethod${shippingId}" name="deliverymethod" value="${shippingId}"><label for="deliverymethod${shippingId}"><span><i class="fa fa-circle"></i></span>${shippingName}</label></li>`;
				});
				document.getElementById('shipmethods').innerHTML = shippingMethodsHtml;
			}else{
				document.getElementById('shipmethods').innerHTML = 'No Delivery Methods';
			}
	}).fail(error => {
		console.log("Error : " + JSON.stringify(error));
	}).always(() => {});
}

function checkoutvalidate()
{
	let allowsubmit = 0;
	document.querySelectorAll('input[name="deliverymethod"]').forEach(function(el) {
		if(el.checked) allowsubmit++;
	});
	document.getElementById('deliveryerror').style.display = allowsubmit > 0 ? 'none' : 'block';
	if(allowsubmit == 0) return false;
}

</script>
@endpush