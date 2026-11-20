@extends('layouts.app')
@section('content')
@php $money = fn ($amount) => 'S$' . number_format((float) str_replace(',', '', (string) $amount), 2); @endphp

<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			<li><a href="{{ url('quotations/' . $order->order_id) }}">Quotation {{ $quotationNo }}</a></li>
			<li><div class="pageheading">Payment</div></li>
		</ol>
	</div>
</section>

<section class="checkout">
	<form action="{{ url('quotations/' . $order->order_id . '/pay') }}" method="post" id="quotepayfrm" onsubmit="return quotePayValidate();">
		@csrf
		<div class="container">
			@if(session('error'))
				<div class="alert alert-danger">{{ session('error') }}</div>
			@elseif(request('cancelled'))
				<div class="alert alert-warning">The payment was cancelled. You have not been charged.</div>
			@endif

			<div class="row">
				<div class="col-md-6">
					<div class="pay-meth">
						<h5>Payment Method</h5>
						<p style="font-weight:600; color:#444444; padding-bottom:20px; margin-bottom:0;">
							You pay the quoted amount of {{ $money($order->payable_amount) }} (valid until {{ $validUntil->format('d M Y') }}).
						</p>
						<div class="pay-box">
							<ul class="list-unstyled">
							@forelse($methods as $method)
								@php $disabled = (int) $method->Id === 7 && ! $atomeEligible; @endphp
								<li>
									<input type="radio" id="paymethod{{ $method->Id }}" name="paymentmethod" value="{{ $method->Id }}" @disabled($disabled)>
									<label for="paymethod{{ $method->Id }}" @if($disabled) style="opacity:.5;" @endif>
										<span><i class="fa fa-circle"></i></span>
										<img loading="lazy" style="height:22px; margin:5px 0px 10px;" src="{{ url('uploads/images/' . $method->payment_logo) }}"
											onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" alt="{{ $method->payment_name }}" title="{{ $method->payment_name }}">
									</label>
									@if($disabled)
										{{-- Lined up under the logo (the radio circle is 20px + 10px margin). --}}
										<p style="color:#b03a2e; font-size:13px; font-weight:500; margin:4px 0 8px 30px;">
											<i class="fa fa-info-circle"></i> Atome needs a billing address in a supported country and a mobile number of at least 8 digits.
										</p>
									@endif
								</li>
							@empty
								<li>No payment methods are available right now. Please contact us to pay this quotation.</li>
							@endforelse
							</ul>
							<span id="paymenterror" style="display:none; color:red;">Select Payment Method!</span>
						</div>
					</div>

					@if($methods->isNotEmpty())
					<div class="row">
						<div class="col-md-6 col-sm-12">
							<button type="submit" class="ord-btn" id="quotepaybtn">Proceed to Pay</button>
						</div>
						<div class="col-md-6 col-sm-12">
							{{-- A <button>: the theme only styles button.ord-btn. type="button" so it does not submit the form. --}}
						<button type="button" class="ord-btn" onclick="window.location.href = '{{ url('quotations/' . $order->order_id) }}';">Back to Quotation</button>
						</div>
					</div>
					@endif
				</div>

				<div class="col-md-6">
					<div class="order-review">
						<h5>Quotation {{ $quotationNo }}</h5>
						<div class="review-box">
							<ul class="list-unstyled">
								<li>Product <span>Total</span></li>
								@foreach($lines as $line)
								<li class="d-flex justify-content-between">
									<div class="pro">
										<div class="row">
											<div class="col-md-3">
												@php $image = $images[$line->prod_id] ?? ''; @endphp
												<img loading="lazy" src="{{ $image ? url('uploads/product/' . $image) : config('shop.fallback_img') }}"
													onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" alt="{{ $line->prod_name }}" width="100%">
											</div>
											<div class="col-md-9 no-pm">
												<p>{{ $line->prod_name }}</p>
												<p class="hint">{{ (int) $line->prod_quantity }} X {{ $money($line->prod_unit_price) }}</p>
												@if($line->prod_option)<p class="hint">Option: {{ $line->prod_option }}</p>@endif
											</div>
										</div>
									</div>
									<div class="prc"><p>{{ $money($line->prod_unit_price * $line->prod_quantity) }}</p></div>
								</li>
								@endforeach

								@php
									$subtotal = (float) $order->payable_amount + (float) $order->discount_amount
										- ((float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected + (float) $order->fuelcharges + (float) $order->handlingfee);
								@endphp
								<li class="subtot">{{ $order->subtotalLabel() }} <span>{{ $money($subtotal) }}</span></li>
								<li class="subtot" style="border-top: 1px solid #e5e5e5;">{{ $order->tax_label ?: 'Tax' }} <span>{{ $money($order->tax_collected) }}</span></li>
								<li class="subtot" style="border-top: 1px solid #e5e5e5;padding-top:13px;">Shipping ({{ $deliveryMethod }}) <span>{{ $money($order->shipping_cost) }}</span></li>
								@if($order->fuelcharges > 0)<li>Fuel Charges <span>{{ $money($order->fuelcharges) }}</span></li>@endif
								@if($order->handlingfee > 0)<li>Handling Fee <span>{{ $money($order->handlingfee) }}</span></li>@endif
								<li>Packaging Fee <span>{{ $money($order->packaging_fee) }}</span></li>
								@if((float) $order->discount_amount != 0)<li>Discount <span>-{{ $money($order->discount_amount) }}</span></li>@endif
								<li style="font-weight:bolder;">Grand Total <span>{{ $money($order->payable_amount) }}</span></li>
							</ul>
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
function quotePayValidate() {
	const chosen = document.querySelector('input[name="paymentmethod"]:checked');
	document.getElementById('paymenterror').style.display = chosen ? 'none' : 'block';
	if (!chosen) return false;
	// One click only: the gateway redirect can take a moment.
	const btn = document.getElementById('quotepaybtn');
	btn.disabled = true;
	btn.textContent = 'Please wait...';
	return true;
}
</script>
@endpush
