@extends('layouts.app')
@section('content')

<!-- Header section end -->
<section id="breadcrumbs" class="breadcrumbs">
    <div class="container">
    	<ol>
        	<li><a href="{{ url('/') }}">Home</a></li>
		  	<li><a href="{{ url('cart') }}">Cart</a></li>
		  	<li><a href="{{ url('checkout') }}">Shipping</a></li>
		  	<li><div class="pageheading">Place Order</div></li>
        </ol>
    </div>
</section>	
<!-- Checkout -->
<section class="checkout">
	<form action="{{ url('paymentform') }}" method="post" name="placeorderfrm" id="placeorderfrm" onsubmit="return placeordervalidate();">	
		@csrf
		<div class="container">
			<div class="row">
				<div class="col-md-6">
					<div class="pay-meth">
						<h5>Payment Method</h5>
						@if(Session::has('error'))
							<div class="alert error">{{ Session::get('error') }}</div>
						@endif
						<div class="pay-box">
							<ul class="list-unstyled">
							@forelse($paymentmethods as $paymentmethod)
							<li>
								<input type="radio" id="paymethod{{ $paymentmethod->Id }}" name="paymentmethod" value="{{ $paymentmethod->Id }}" @checked(session('paymentmethod') == $paymentmethod->Id)>
								<label for="paymethod{{ $paymentmethod->Id }}"><span><i class="fa fa-circle"></i></span>
									<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" style="height:22px; margin:5px 0px 10px;" src="{{ url('uploads/images/'.$paymentmethod->payment_logo) }}" alt="{{ $paymentmethod->payment_name }}" title="{{ $paymentmethod->payment_name }}" />
								</label>
							</li>
							@empty
							<li>No payment methods are available right now. Please contact us to complete your order.</li>
							@endforelse
							</ul>
							<span id="paymenterror" style="display:none; color:red;">Select Payment Method!</span>
						</div>
					</div>				
					
					<div class="row">
						@if($paymentmethods->isNotEmpty())
						<div class="col-md-6 col-sm-12">
							<button type="submit" name="button" class="ord-btn">Place Order</button>
						</div>
						@endif
						<div class="col-md-6 col-sm-12">
							@if($ordertype == 1)
							{{-- Submits #quotationfrm (below, outside the payment form), so no payment method is needed. --}}
							<button type="submit" form="quotationfrm" class="ord-btn">Convert to Quotation</button>
							@endif
						</div>
					</div>
					
				</div>
				
				<div class="col-md-6">
					<div class="row">
						<div class="col-md-12">
							<div class="order-review">
								<h5>Order Summary</h5>
								<div class="review-box">
									<ul class="list-unstyled">
										<li>Product <span>Total</span></li>
										@foreach($cartdata as $cartkey => $cart)
										<li class="d-flex justify-content-between">
											<div class="pro">
												<div class="row">
													<div class="col-md-3">
														@if($cart['image'] != '')															
															<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" src="{{ url('/uploads/product/'.$cart['image']) }}" alt="{{ $cart['productName'] }}" width="100%">
														@else
															<img loading="lazy" src="{{ config('shop.fallback_img') }}" alt="{{ $cart['productName'] }}" width="100%">
														@endif
													</div>
													<div class="col-md-9 no-pm">
														<p>{{ $cart['productName'] }}</p>
														<p class="hint">{{ $cart['qty'] }} X S${{ number_format($cart['price'],2) }}</p>
														@if($cart['productoption'])
															<p class="hint">Option: {{ $cart['productoption'] }}</p>
														@endif
													</div>
												</div>
											</div>
											<div class="prc">
												<p>S${{ number_format($cart['total'],2) }}</p>
											</div>
										</li>
										@endforeach
										
										<li class="subtot">Sub Total 
										<span>S${{ number_format(str_replace(',','',$subtotal),2) }}</span>
										@if(!empty($taxLabelOnly))
										<small style="font-size:95%;word-break: break-word;"><br>[w/o - {{$taxLabelOnly}}]</small>
										@endif
										</li>
										<li class="subtot" style="border-top: 1px solid #e5e5e5; padding-top:12px;">{{ $taxtitle }} <span>S${{ number_format(str_replace(',','',$gst), 2) }}</span></li>
										<li class="subtot" style="border-top: 1px solid #e5e5e5; padding-top:12px;">Shipping ({{ $deliverytype }}) <span>S${{ number_format(str_replace(',','',$deliverycost), 2) }}</span></li>

										@if($fuelcharges >0)
											<li>{{ rtrim(rtrim(number_format((float) $fuelchargePercentage, 2), '0'), '.') }}% Fuel Surcharges<span>S${{ number_format(str_replace(',','',$fuelcharges), 2) }}</span></li>
										@endif
										@if($handlingfee >0)
											<li>Handling Fee<span>S${{ number_format(str_replace(',','',$handlingfee), 2) }}</span></li>
										@endif
										<li>Packaging Fee <span>S${{ number_format($packingfee,2) }}</span></li>
										@if($discount != 0 && $discounttext != '')<li id="dis">Discount({{ $discounttext }})<span>S${{ number_format(str_replace(',','',$discount), 2) }}</span></li>@endif
										<li style="font-size: 29px;font-weight: bolder;">Grand Total <span>S${{ number_format(str_replace(',','',$grandtotal),2) }}</span></li>
									</ul>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</form>
	@if($ordertype == 1)
	<form action="{{ url('quotation') }}" method="post" id="quotationfrm" onsubmit="return convertToQuotation(this);">
		@csrf
	</form>
	@endif
</section>
<!-- End Checkout -->
@endsection
@push('child-scripts')
<script type="text/javascript">
function placeordervalidate() {
	var allowsubmit = 0;
	document.querySelectorAll('input[name="paymentmethod"]').forEach(function(elem) {
		if(elem.checked) {
			allowsubmit++;
		}
	});

	document.getElementById('paymenterror').style.display = allowsubmit ? 'none' : 'block';
	if(allowsubmit == 0) return false;
}

function convertToQuotation(form) {
	if (!confirm('Convert this cart to a quotation? Your cart will be emptied and the quotation emailed to you.')) return false;
	// Block double clicks from creating two quotations.
	document.querySelectorAll('button[form="quotationfrm"]').forEach(function(btn) { btn.disabled = true; });
	return true;
}
</script>
@endpush