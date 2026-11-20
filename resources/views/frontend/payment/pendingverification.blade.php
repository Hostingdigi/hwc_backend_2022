@extends('layouts.app')
@section('content')

<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			<li><div class="pageheading">Payment Being Confirmed</div></li>
		</ol>
	</div>
</section>

<section class="py-12">
	<div class="container">
		<div class="row justify-content-center">
			<div class="col-12 col-md-10 col-lg-8 col-xl-6 text-center">
				<br><br>
				<h2 class="mb-5">We are confirming your payment</h2>
				<p class="mb-7 text-gray-500">
					Your payment for order #{{ $orderid }} has been received and is being confirmed with the bank.
					This usually takes a few minutes. You will receive an email once it is confirmed;
					please do not pay again. If you have any questions, contact us with your order number.
				</p>
				<a class="btn btn-dark" href="{{ url('orders') }}">View My Orders</a>
			</div>
		</div>
	</div>
</section>
@endsection
