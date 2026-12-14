{{--
	Card payment page opened by the v1 mobile app in a web view (CartMobileController::stripepayment).
	Same Stripe Payment Element as the web page (stripe.blade.php), without the site header and menu.
	$notice set = message only, no payment form.
--}}
@php $money = fn ($amount) => 'S$' . number_format((float) str_replace(',', '', (string) $amount), 2); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Card Payment</title>
	<style>
		*{box-sizing:border-box}
		body{margin:0;padding:16px;background:#f5f5f5;color:#222;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}
		main{max-width:560px;margin:0 auto}
		.box{background:#fff;border:1px solid #e5e5e5;border-radius:8px;padding:16px;margin-bottom:16px}
		h1{font-size:18px;margin:0 0 12px}
		.alert{border-radius:6px;padding:12px;margin-bottom:16px;font-size:14px}
		.warning{background:#fff3cd;color:#664d03}
		.danger{background:#f8d7da;color:#842029}
		#pay-button{width:100%;min-height:48px;margin-top:16px;border:0;border-radius:6px;background:#d71920;color:#fff;font-size:16px;font-weight:700}
		#pay-button:disabled{opacity:.6}
		#payment-message{margin:16px 0 0}
		.row{display:flex;justify-content:space-between;gap:16px;padding:6px 0;font-size:14px}
		.row span:first-child{overflow-wrap:anywhere}
		.row span:last-child{white-space:nowrap}
		.row small{display:block;color:#666}
		.line{border-top:1px solid #e5e5e5}
		.total{font-size:16px;font-weight:700}
	</style>
</head>
<body>
<main>
@if($notice)
	<div class="box" role="alert">{{ $notice }}</div>
@else
	@if($stripeTestMode)
		{{-- Never shown in live mode: makes it obvious that no real money moves. --}}
		<div class="alert warning"><b>Stripe TEST mode</b> &mdash; no real payment will be taken. Use test card 4242 4242 4242 4242 (any future date, any CVC).</div>
	@endif

	@if($payError)
		<div class="alert danger" role="alert">{{ $payError }}</div>
	@endif

	<div class="box">
		<h1>Card Details</h1>
		{{-- Card fields are an iframe served by Stripe: card data never reaches this server. --}}
		<form id="payment-form">
			<div id="payment-element"></div>
			<div id="payment-message" class="alert danger" role="alert" style="display:none;"></div>
			<button type="submit" id="pay-button" disabled>Pay {{ $money($order->payable_amount) }}</button>
		</form>
	</div>

	<div class="box">
		<h1>{{ (int) $order->order_type === 2 ? 'Quotation' : 'Order' }} {{ $order->displayNumber() }}</h1>
		@foreach($orderdetails as $line)
			<div class="row">
				<span>{{ $line->prod_name }}
					<small>{{ $line->prod_quantity }} X {{ $money($line->prod_unit_price) }}@if($line->prod_option) &middot; {{ $line->prod_option }}@endif</small>
				</span>
				<span>{{ $money($line->prod_unit_price * $line->prod_quantity) }}</span>
			</div>
		@endforeach
		<div class="row line"><span>{{ $order->subtotalLabel() }}</span><span>{{ $money($subtotal) }}</span></div>
		<div class="row"><span>{{ $order->tax_label ?: 'Tax' }}</span><span>{{ $money($order->tax_collected) }}</span></div>
		<div class="row"><span>Shipping</span><span>{{ $money($order->shipping_cost) }}</span></div>
		@if((float) $order->fuelcharges > 0)
			<div class="row"><span>Fuel Charges</span><span>{{ $money($order->fuelcharges) }}</span></div>
		@endif
		@if((float) $order->handlingfee > 0)
			<div class="row"><span>Handling Fee</span><span>{{ $money($order->handlingfee) }}</span></div>
		@endif
		<div class="row"><span>Packaging Fee</span><span>{{ $money($order->packaging_fee) }}</span></div>
		@if((float) $order->discount_amount != 0)
			<div class="row"><span>Discount</span><span>-{{ $money($order->discount_amount) }}</span></div>
		@endif
		<div class="row line total"><span>Grand Total</span><span>{{ $money($order->payable_amount) }}</span></div>
	</div>
@endif
</main>

@unless($notice)
{{-- Stripe.js must be loaded from js.stripe.com (PCI requirement), never bundled or self-hosted. --}}
<script src="https://js.stripe.com/v3/"></script>
<script>
(function () {
	const stripe = Stripe(@json($stripeKey));
	const elements = stripe.elements({ clientSecret: @json($clientSecret), appearance: { theme: 'stripe' } });

	// Billing details come from the order, so the form only asks for the card (same as the web page).
	const billingDetails = @json($billingDetails);

	const paymentElement = elements.create('payment', {
		fields: { billingDetails: { address: 'never' } },
	});
	paymentElement.mount('#payment-element');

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

	document.getElementById('payment-form').addEventListener('submit', async function (e) {
		e.preventDefault();
		if (button.disabled) return; // no double submit
		button.disabled = true;
		button.textContent = 'Processing... please wait';
		message.style.display = 'none';

		// After paying (and 3D Secure) Stripe returns to this page, where the server checks the
		// payment with Stripe and sends the app on to /successorder.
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
@endunless
</body>
</html>
