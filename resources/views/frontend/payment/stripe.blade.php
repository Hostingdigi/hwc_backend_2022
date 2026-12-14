@extends('layouts.app')
@section('content')
@php $money = fn ($amount) => 'S$' . number_format((float) str_replace(',', '', (string) $amount), 2); @endphp

<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			<li><a href="{{ url('placeorder') }}">Place Order</a></li>
			<li><div class="pageheading">Card Payment</div></li>
		</ol>
	</div>
</section>

<section class="checkout">
	<div class="container">
		@if($stripeTestMode)
			{{-- Never shown in live mode: makes it obvious that no real money moves. --}}
			<div class="alert alert-warning">
				<b>Stripe TEST mode</b> &mdash; no real payment will be taken. Use a test card such as
				<code>4242 4242 4242 4242</code> (any future date, any CVC), or <code>4000 0025 0000 3155</code> to try 3D Secure.
			</div>
		@endif

		@if(session('pay_error'))
			<div class="alert alert-danger">{{ session('pay_error') }}</div>
		@endif

		<div class="row">
			<div class="col-md-6">
				<div class="pay-meth">
					<h5>Card Details</h5>
					{{-- Card fields are an iframe served by Stripe: card data never reaches this server. --}}
					<form id="payment-form">
						<div id="payment-element"></div>
						<div id="payment-message" class="alert alert-danger mt-3" style="display:none;"></div>
						<button type="submit" class="ord-btn mt-3" id="pay-button" disabled>
							Pay {{ $money($grandtotal) }}
						</button>
					</form>
					<p class="mt-3"><a href="{{ $backUrl }}">&laquo; Choose another payment method</a></p>
				</div>
			</div>

			<div class="col-md-6">
				<div class="order-review">
					<h5>{{ isset($quotationNumber) ? 'Quotation ' . $quotationNumber : 'Order Summary' }}</h5>
					<div class="review-box">
						<ul class="list-unstyled">
							<li>Product <span>Total</span></li>
							@foreach($cartdata as $cart)
							<li class="d-flex justify-content-between">
								<div class="pro">
									<div class="row">
										<div class="col-md-3">
											<img loading="lazy" src="{{ $cart['image'] ? url('uploads/product/' . $cart['image']) : config('shop.fallback_img') }}"
												onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" alt="{{ $cart['productName'] }}" width="100%">
										</div>
										<div class="col-md-9 no-pm">
											<p>{{ $cart['productName'] }}</p>
											<p class="hint">{{ $cart['qty'] }} X {{ $money($cart['price']) }}</p>
											@if($cart['productoption'])
												<p class="hint">Option: {{ $cart['productoption'] }}</p>
											@endif
										</div>
									</div>
								</div>
								<div class="prc"><p>{{ $money($cart['total']) }}</p></div>
							</li>
							@endforeach

							<li class="subtot">Sub Total <span>{{ $money($subtotal) }}</span>
								@if(!empty($taxLabelOnly))
									<small style="font-size:92%;word-break: break-word;"><br>[w/o - {{ $taxLabelOnly }}]</small>
								@endif
							</li>
							<li class="subtot" style="border-top: 1px solid #e5e5e5;">{{ $taxtitle }} <span>{{ $money($gst) }}</span></li>
							<li class="subtot" style="border-top: 1px solid #e5e5e5;padding-top:13px;">Shipping ({{ $deliverytype }}) <span>{{ $money($deliverycost) }}</span></li>
							@if($fuelcharges > 0)
								<li class="subtot" style="border-top: 1px solid #e5e5e5;">Fuel Charges <span>{{ $money($fuelcharges) }}</span></li>
							@endif
							@if($handlingfee > 0)
								<li>Handling Fee <span>{{ $money($handlingfee) }}</span></li>
							@endif
							<li>Packaging Fee <span>{{ $money($packingfee) }}</span></li>
							@if($discount != 0 && $discounttext != '')
								<li id="dis">Discount ({{ $discounttext }}) <span>-{{ $money($discount) }}</span></li>
							@endif
							<li style="font-weight:bolder;">Grand Total <span>{{ $money($grandtotal) }}</span></li>
						</ul>
					</div>
				</div>
			</div>
		</div>
	</div>
</section>
@endsection

@push('child-scripts')
{{-- Stripe.js must be loaded from js.stripe.com (PCI requirement), never bundled or self-hosted. --}}
<script src="https://js.stripe.com/v3/"></script>
<script type="text/javascript">
(function () {
	const stripe = Stripe(@json($stripeKey));
	const elements = stripe.elements({ clientSecret: @json($clientSecret), appearance: { theme: 'stripe' } });

	// Billing details come from checkout (server-side), so the card form only asks for the card:
	// no country / postal code fields. Stripe then requires them at confirmPayment (below).
	const billingDetails = @json($billingDetails);

	const paymentElement = elements.create('payment', {
		fields: { billingDetails: { address: 'never' } },
	});
	paymentElement.mount('#payment-element');

	const form = document.getElementById('payment-form');
	const button = document.getElementById('pay-button');
	const message = document.getElementById('payment-message');
	const payLabel = button.textContent;

	paymentElement.on('ready', function () { button.disabled = false; });

	function showError(text) {
		message.textContent = text;
		message.style.display = 'block';
		button.disabled = false;
		button.textContent = payLabel;
	}

	form.addEventListener('submit', async function (e) {
		e.preventDefault();
		if (button.disabled) return; // no double submit
		button.disabled = true;
		button.textContent = 'Processing... please wait';
		message.style.display = 'none';

		// On success (or after 3D Secure) Stripe sends the browser to the return URL,
		// where the server checks the payment with Stripe before marking the order paid.
		const { error } = await stripe.confirmPayment({
			elements,
			confirmParams: {
				return_url: @json($returnUrl),
				payment_method_data: { billing_details: billingDetails },
			},
		});

		// Only reached when the payment could not be confirmed (declined card, invalid details...).
		showError(error.type === 'card_error' || error.type === 'validation_error'
			? error.message
			: 'Your payment could not be completed. Please try again.');
	});
})();
</script>
@endpush
