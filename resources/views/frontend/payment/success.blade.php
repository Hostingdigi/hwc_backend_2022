@extends('layouts.app')
@section('content')
@php $order = $order ?? null; @endphp

<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			<li><div class="pageheading">Order Complete</div></li>
		</ol>
	</div>
</section>

<section class="py-12 checkout">
	<div class="container">
		<div class="row justify-content-center">
			<div class="col-12 col-lg-10 text-center">
				<br>
				<h2 class="mb-3">Thank you, your order is confirmed!</h2>
				@if($order)
					<p class="mb-2" style="font-size:16px;">Order number: <b>{{ $orderNumber }}</b></p>
					<p class="mb-7 text-gray-500">
						A confirmation has been emailed to <b>{{ $order->bill_email }}</b>.
						You can also find this order under My Orders.
					</p>
				@else
					<p class="mb-7 text-gray-500">Your order details are available in your account under My Orders.</p>
				@endif
			</div>
		</div>

		{{-- The order itself is one click away (View Order Details / Download Invoice). --}}
		<div class="row justify-content-center mt-2 mb-5">
			<div class="col-12 col-lg-10 text-center">
				@if($order)
					<a class="btn btn-outline-dark m-1" href="{{ url('orders/info/' . $order->order_id) }}">View Order Details</a>
					<a class="btn btn-outline-dark m-1" href="{{ url('orders/' . $order->order_id . '/pdf') }}">Download Invoice</a>
				@else
					<a class="btn btn-outline-dark m-1" href="{{ url('orders') }}">View My Orders</a>
				@endif
				<a class="btn btn-outline-dark m-1" href="{{ url('/') }}">Continue Shopping</a>
			</div>
		</div>
	</div>
</section>
@endsection
