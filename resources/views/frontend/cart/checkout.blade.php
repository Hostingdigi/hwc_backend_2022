@extends('layouts.app')
@push('child-css')
	<style>
		form input[type="tel"] {
    width: 100%;
    height: 44px;
    padding-left: 15px;
    margin-bottom: 35px;
    border-width: 1px;
    border-style: solid;
    border-color: rgb(221, 221, 221);
    border-image: none;
}
		</style>
@endpush
@section('content')
@includeIf('includes.breadcrumb',['parent_name' => 'Cart', 'parent_url' => 'cart', 'page_title' => 'Checkout'])
@php
	$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
	// Typed values win after a validation error; otherwise $form (saved details or profile).
	$val = fn (string $key) => old($key, $form[$key] ?? '');
	$sameAddress = session()->hasOldInput() ? old('shipaddress') !== null : $sameAddress;
	$billCompany = session()->hasOldInput() ? old('bill_company') !== null : $form['bill_compname'] !== '';
@endphp
<!-- Checkout -->
<section class="checkout">
	<form action="{{ url('placeorder') }}" method="post" name="checkoutfrm" id="checkoutfrm" onsubmit="return checkoutvalidate(event);">
		@csrf
		<input type="hidden" name="user_id" id="user_id" value="{{ $user->cust_id ?? '' }}">
		<div class="container">
			@if($errors->any())
			<div class="alert alert-danger">
				<ul class="mb-0">
					@foreach($errors->all() as $error)
					<li>{{ $error }}</li>
					@endforeach
				</ul>
			</div>
			@endif
			<div class="row">
				<div class="col-md-7">
					<h5>Billing Information</h5>
					<div class="row">
						<div class="col-md-6">
							<label>First Name*</label>
							<input type="text" name="bill_fname" required id="bill_fname" value="{{ $val('bill_fname') }}" placeholder="Your first name">
						</div>
						<div class="col-md-6">
							<label>Last Name*</label>
							<input type="text" name="bill_lname" required id="bill_lname" value="{{ $val('bill_lname') }}" placeholder="Your last name">
						</div>
						<div class="col-md-6">
							<label>Email Address*</label>
							<input type="email" name="bill_email" required id="bill_email" value="{{ $val('bill_email') }}" placeholder="Your email address">
						</div>
						<div class="col-md-6">
							<label>Phone*</label>
							<input type="tel" name="bill_mobile" id="bill_mobile" class="digits-only" inputmode="numeric" pattern="[0-9]{6,15}" maxlength="15" title="Numbers only (6 to 15 digits)" required value="{{ preg_replace('/\D/', '', $val('bill_mobile')) }}" placeholder="Your phone number">
						</div>
						<div class="col-md-12">
							<label>Address*</label>
							<input type="text" name="bill_ads1" required value="{{ $val('bill_ads1') }}" placeholder="Address line 1">
							<input type="text" name="bill_ads2" value="{{ $val('bill_ads2') }}" placeholder="Address line 2">
						</div>
						<div class="col-md-6 contry">
							<label>Country*</label>								
							<select class="country" name="bill_country" id="bill_country" required>
								<option value="">Select Country</option>
								@foreach($countries as $country)
								<option value="{{ $country->countrycode }}" @selected($country->countrycode == $val('bill_country'))>
									{{ $country->countryname }}
								</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-6">
							<label>Town/City*</label>
							<input type="text" name="bill_city" required value="{{ $val('bill_city') }}" placeholder="Your town or city name">
						</div>
						<div class="col-md-6">
							<label>State/Province*</label>
							<input type="text" name="bill_state" required value="{{ $val('bill_state') }}" placeholder="Your state or province">
						</div>
						<div class="col-md-6">
							<label>Postal/Zip Code*</label>
							<input type="text" name="bill_zip" id="bill_zip" class="postcode" data-country="bill_country" maxlength="10" required value="{{ $val('bill_zip') }}" placeholder="Your postal or zip code">
						</div>
						<div class="col-md-12">
							<ul class="list-unstyled">                                        
								<li><input type="checkbox" value="1" id="bill_company" name="bill_company" data-gtm-form-interact-field-id="0" @checked($billCompany)><label for="bill_company">Bill this order to Company</label></li>
							</ul>
						</div>
						<div class="col-md-12" @style(['display:none' => ! $billCompany]) id="cmp_div">
							<label>Company Name*</label>
							<input type="text" name="bill_compname" id="bill_compname" value="{{ $val('bill_compname') }}" placeholder="Company name" @required($billCompany)>
						</div>
						<div class="col-md-12">
							<ul class="list-unstyled">                                        
								<li>
									<input type="checkbox" value="1" id="shipaddress" name="shipaddress" @checked($sameAddress)>
									<label for="shipaddress">Ship To Same Address?</label>
								</li>
							</ul>
						</div>
						{{-- Shown and required only when shipping to a different address. --}}
						<div class="col-md-12" id="showshipaddress" @style(['display:none' => $sameAddress])>
							<h5>Shipping Information</h5>
							<div class="row">
								<div class="col-md-6">
									<label>First Name*</label>
									<input type="text" name="ship_fname" id="ship_fname" value="{{ $sameAddress ? '' : $val('ship_fname') }}" placeholder="Your first name" @required(! $sameAddress)>
								</div>
								<div class="col-md-6">
									<label>Last Name*</label>
									<input type="text" name="ship_lname" id="ship_lname" value="{{ $sameAddress ? '' : $val('ship_lname') }}" placeholder="Your last name" @required(! $sameAddress)>
								</div>
								<div class="col-md-6">
									<label>Email Address*</label>
									<input type="email" name="ship_email" id="ship_email" value="{{ $sameAddress ? '' : $val('ship_email') }}" placeholder="Your email address" @required(! $sameAddress)>
								</div>
								<div class="col-md-6">
									<label>Phone*</label>
									<input type="tel" name="ship_mobile" id="ship_mobile" class="digits-only" inputmode="numeric" pattern="[0-9]{6,15}" maxlength="15" title="Numbers only (6 to 15 digits)" value="{{ $sameAddress ? '' : preg_replace('/\D/', '', $val('ship_mobile')) }}" placeholder="Your phone number" @required(! $sameAddress)>
								</div>
								<div class="col-md-12">
									<label>Address*</label>
									<input type="text" name="ship_ads1" id="ship_ads1" value="{{ $sameAddress ? '' : $val('ship_ads1') }}" placeholder="Address line 1" @required(! $sameAddress)>
									<input type="text" name="ship_ads2" id="ship_ads2" value="{{ $sameAddress ? '' : $val('ship_ads2') }}" placeholder="Address line 2">
								</div>
								<div class="col-md-6 contry">
									<label>Country*</label>
									<select class="country" name="ship_country" id="ship_country" @required(! $sameAddress)>
										<option value="">Select Country</option>
										@foreach($countries as $country)
										<option value="{{ $country->countrycode }}" @selected(! $sameAddress && $country->countrycode == $val('ship_country'))>{{ $country->countryname }}</option>
										@endforeach
									</select>
								</div>
								<div class="col-md-6">
									<label>Town/City*</label>
									<input type="text" name="ship_city" id="ship_city" value="{{ $sameAddress ? '' : $val('ship_city') }}" placeholder="Your town or city name" @required(! $sameAddress)>
								</div>
								<div class="col-md-6">
									<label>State/Province*</label>
									<input type="text" name="ship_state" id="ship_state" value="{{ $sameAddress ? '' : $val('ship_state') }}" placeholder="Your state or province" @required(! $sameAddress)>
								</div>
								<div class="col-md-6">
									<label>Postal/Zip Code*</label>
									<input type="text" name="ship_zip" id="ship_zip" class="postcode" data-country="ship_country" maxlength="10" value="{{ $sameAddress ? '' : $val('ship_zip') }}" placeholder="Your postal or zip code" @required(! $sameAddress)>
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
							<textarea name="delivery_instructions" id="delivery_instructions" placeholder="Delivery Notes" rows="3" style="border-radius:0px">{{ Session::get('delivery_instructions', '') }}</textarea>
						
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
										@foreach($cartdata as $cartkey => $cart)
										<li class="d-flex justify-content-between">
											<div class="pro">
												<div class="row">
												<div class="col-md-3">
													@if(trim($cart['image'] ?? '') != '')															
														<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" src="{{ url('uploads/product/'.$cart['image']) }}" alt="{{ $cart['productName'] }}" width="100%">
													@else
														<img loading="lazy" src="{{ url('images/noimage.png') }}" alt="{{ $cart['productName'] }}" width="100%">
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
										
										<li id="grandtotal">Sub Total 
										<span>S${{ number_format((float) $subtotal, 2) }}</span>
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
							{{-- Proceed: to the payment page. Request for Quote: saves the cart as a quotation and emails it
							     (CartController::storeCheckout -> quotation). Both need the details above. --}}
							<div class="checkout-actions">
								<button type="submit" name="checkout_action" value="payment" class="ord-btn" id="placeorder">Proceed</button>
								<button type="submit" name="checkout_action" value="quotation" class="ord-btn ord-btn--secondary" id="requestquote">Request for Quote</button>
							</div>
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
// Phone fields: keep digits only (typing, pasting and autofill).
document.querySelectorAll('.digits-only').forEach(function(el) {
	el.addEventListener('input', function() {
		const digits = this.value.replace(/\D/g, '');
		if (this.value !== digits) this.value = digits;
	});
});

// Postcodes: Singapore (also the default while no country is chosen) needs exactly 6 digits;
// other countries allow letters, digits, space and hyphen.
document.querySelectorAll('.postcode').forEach(function(el) {
	const countrySelect = document.getElementById(el.dataset.country);
	const isSingapore = () => !countrySelect.value || countrySelect.value === 'SG';

	function cleanValue() {
		const allowed = isSingapore()
			? el.value.replace(/\D/g, '').slice(0, 6)
			: el.value.replace(/[^A-Za-z0-9 \-]/g, '').toUpperCase().slice(0, 10);
		if (el.value !== allowed) el.value = allowed;
	}

	function applyCountryRule() {
		if (isSingapore()) {
			el.setAttribute('pattern', '[0-9]{6}');
			el.setAttribute('inputmode', 'numeric');
			el.setAttribute('maxlength', '6');
			el.title = 'Singapore postal code: 6 digits';
		} else {
			el.setAttribute('pattern', '[A-Za-z0-9][A-Za-z0-9 \\-]{1,8}[A-Za-z0-9]');
			el.removeAttribute('inputmode');
			el.setAttribute('maxlength', '10');
			el.title = 'Letters, numbers, spaces or hyphens (3 to 10 characters)';
		}
		cleanValue(); // e.g. letters typed before Singapore was picked
	}

	el.addEventListener('input', cleanValue);
	countrySelect.addEventListener('change', applyCountryRule);
	el.applyCountryRule = applyCountryRule; // for code that sets the country without a change event
	applyCountryRule();
});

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
		// Shipping goes to the billing address again: list that country's delivery methods.
		updateShippingMethods(document.getElementById('bill_country').value);
	} else {
		shipFields.forEach(function(fieldId) {
			const el = document.getElementById(fieldId);
			el.value = '';
			el.setAttribute('required', 'required');
		});
		showShipAddress.style.display = 'block';
	}
	// ship_country was reset without a change event: re-apply the postcode rule.
	document.getElementById('ship_zip').applyCountryRule();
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

function checkoutvalidate(event)
{
	let allowsubmit = 0;
	document.querySelectorAll('input[name="deliverymethod"]').forEach(function(el) {
		if(el.checked) allowsubmit++;
	});
	document.getElementById('deliveryerror').style.display = allowsubmit > 0 ? 'none' : 'block';
	if(allowsubmit == 0) return false;

	// "Request for Quote" empties the cart, so ask first (same message as "Convert to Quotation").
	let isQuote = event && event.submitter && event.submitter.value === 'quotation';
	if (isQuote && !confirm('Convert this cart to a quotation? Your cart will be emptied and the quotation emailed to you.')) {
		return false;
	}

	// Block double clicks (e.g. two quotations). Disabled buttons are not sent, so pass the choice on.
	let form = document.getElementById('checkoutfrm');
	let action = form.querySelector('input[type="hidden"][name="checkout_action"]') || form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'checkout_action' }));
	action.value = isQuote ? 'quotation' : 'payment';
	form.querySelectorAll('.checkout-actions button').forEach(function(btn) { btn.disabled = true; });
}

// Back/forward cache: re-enable the buttons if the customer comes back to this page.
window.addEventListener('pageshow', function() {
	document.querySelectorAll('.checkout-actions button').forEach(function(btn) { btn.disabled = false; });
});

</script>
@endpush