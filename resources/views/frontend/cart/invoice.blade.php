@extends('layouts.app')
@section('content')
@php
	$statusLabels = [
		0 => 'Payment Pending',
		1 => 'Paid, Shipping Pending',
		2 => 'Shipped',
		3 => 'Shipped',
		4 => 'Delivered',
		5 => 'On The Way To You',
		6 => 'Partially Delivered',
		7 => 'Partially Refunded',
		8 => 'Fully Refunded',
		9 => 'Ready For Collection',
	];
	$unavailableLabels = [1 => 'Call Me', 2 => 'Do Not Replace', 3 => 'Replace With Similar Item(s)'];
	$money = fn ($amount) => 'S$' . number_format((float) $amount, 2);
	$isSelfCollect = stripos($deliveryMethod, 'Self Collect') !== false;
	$fuelPercent = rtrim(rtrim(number_format((float) $orders->fuelcharge_percentage, 2), '0'), '.');
	$hasBanners = $bannerads->isNotEmpty();
@endphp

<style>
.table-bordered td, .table-bordered th { padding:6px; }
</style>

<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			<li><div class="pageheading">{{ $isQuotation ? 'Quotation' : 'Invoice' }}</div></li>
		</ol>
	</div>
</section>

<section class="checkout">
	<div class="container">
		@if(session('success'))
			<div class="alert alert-success">{{ session('success') }}</div>
		@endif
		<div class="row">
			@if($hasBanners)
			<div class="col-md-3">
				@includeIf('includes.banner', ['banners' => $bannerads])
			</div>
			@endif
			<div class="{{ $hasBanners ? 'col-md-9' : 'col-md-12' }}">
				<h5 class="text-center">{{ $isQuotation ? 'Quotation Details' : 'Invoice Details' }}</h5>
				<div class="table-responsive" style="width:100%; margin:0 auto; border:1px solid #ccc; padding:0 20px;">
					<table width="100%">
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr><th style="text-align:center;" colspan="2"><img src="{{ url('frontend/images/logo.png') }}" alt="{{ $settings->company_name ?? config('app.name') }}"></th></tr>
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr><td align="center" colspan="2">{{ $isQuotation ? 'Quotation #:' : 'Invoice #:' }} {{ $orderNumber }}</td></tr>
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr>
							<td width="50%">
								@if($settings)
								<table>
									<tr><td>{!! nl2br(e($settings->company_address)) !!}</td></tr>
									@if($settings->company_fax)<tr><td>Fax: {{ $settings->company_fax }}</td></tr>@endif
									@if($settings->GST_res_no)<tr><td>GST No: {{ $settings->GST_res_no }}</td></tr>@endif
								</table>
								@endif
							</td>
							<td width="50%" class="float-right">
								<table>
									<tr><td>Date: {{ optional($orders->placedAt())->format('d/m/Y') }}</td></tr>
									<tr><td>Status: {{ $statusLabels[(int) $orders->order_status] ?? '' }}</td></tr>
									<tr><td>Delivery Method: {{ $deliveryMethod }}</td></tr>
									<tr><td>If item(s) unavailable: {{ $unavailableLabels[(int) $orders->if_items_unavailabel] ?? '-' }}</td></tr>
									@if($orders->delivery_instructions)
									<tr><td>Delivery Notes: {{ $orders->delivery_instructions }}</td></tr>
									@endif
								</table>
							</td>
						</tr>
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr>
							<td width="50%" style="vertical-align:top;">
								<b>Shipping Info</b>
								<table>
									@if($isSelfCollect)
									<tr><td>{{ $deliveryMethod }}</td></tr>
									@else
									<tr><td>{{ trim($orders->ship_fname.' '.$orders->ship_lname) }}</td></tr>
									<tr><td>{{ $orders->ship_ads1 }}</td></tr>
									@if($orders->ship_ads2)<tr><td>{{ $orders->ship_ads2 }}</td></tr>@endif
									<tr><td>{{ $orders->ship_city }}</td></tr>
									<tr><td>{{ $orders->ship_state }}</td></tr>
									<tr><td>{{ $shipCountryName }}{{ $orders->ship_zip ? ' - '.$orders->ship_zip : '' }}</td></tr>
									<tr><td style="white-space:nowrap;">Email: {{ $orders->ship_email }}</td></tr>
									<tr><td>Mobile: {{ $orders->ship_mobile }}</td></tr>
									@endif
								</table>
							</td>
							<td width="50%" class="float-right" style="vertical-align:top;">
								<b>Billing Info</b>
								<table>
									@if($orders->bill_compname)<tr><td>{{ $orders->bill_compname }}</td></tr>@endif
									<tr><td>{{ trim($orders->bill_fname.' '.$orders->bill_lname) }}</td></tr>
									<tr><td>{{ $orders->bill_ads1 }}</td></tr>
									@if($orders->bill_ads2)<tr><td>{{ $orders->bill_ads2 }}</td></tr>@endif
									<tr><td>{{ $orders->bill_city }}</td></tr>
									<tr><td>{{ $orders->bill_state }}</td></tr>
									<tr><td>{{ $billCountryName }}{{ $orders->bill_zip ? ' - '.$orders->bill_zip : '' }}</td></tr>
									<tr><td style="white-space:nowrap;">Email: {{ $orders->bill_email }}</td></tr>
									<tr><td>Mobile: {{ $orders->bill_mobile }}</td></tr>
								</table>
							</td>
						</tr>
						@if($orders->pay_method != '')
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr>
							<td>
								<b>Payment Method</b>
								<table><tr><td>{{ $orders->pay_method }}</td></tr></table>
							</td>
							<td></td>
						</tr>
						@endif
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr>
							<td colspan="2">
								<table class="table-bordered" width="100%" cellpadding="8">
									<tr><th width="40%">Item</th><th width="15%" style="text-align:center;">Quantity</th><th width="25%" style="text-align:right">Price</th><th width="20%" style="text-align:right">Total</th></tr>
									@foreach($orderdetails as $orderdetail)
									<tr>
										<td>
											{{ $orderdetail->prod_name }}
											@if($orderdetail->prod_option != '')
												<br><span class="text-muted">Option: {{ $orderdetail->prod_option }}</span>
											@endif
										</td>
										<td style="text-align:center;">{{ $orderdetail->prod_quantity }}</td>
										<td style="text-align:right">{{ $money($orderdetail->prod_unit_price) }}</td>
										<td style="text-align:right">{{ $money($orderdetail->prod_quantity * $orderdetail->prod_unit_price) }}</td>
									</tr>
									@endforeach
									<tr><td colspan="4">&nbsp;</td></tr>
									<tr>
										<td colspan="2"></td><td>{{ $orders->subtotalLabel() }}</td>
										<td style="text-align:right">{{ $money(($orders->payable_amount + $orders->discount_amount) - ($orders->shipping_cost + $orders->packaging_fee + $orders->tax_collected + $orders->fuelcharges + $orders->handlingfee)) }}</td>
									</tr>
									<tr>
										<td colspan="2"></td><td>{{ $orders->tax_label ?: 'Tax' }}</td>
										<td style="text-align:right">{{ $money($orders->tax_collected) }}</td>
									</tr>
									<tr>
										<td colspan="2"></td><td>Shipping</td>
										<td style="text-align:right">{{ $money($orders->shipping_cost) }}</td>
									</tr>
									@if($orders->fuelcharges > 0)
									<tr>
										<td colspan="2"></td><td>{{ $fuelPercent }}% Fuel Charges</td>
										<td style="text-align:right">{{ $money($orders->fuelcharges) }}</td>
									</tr>
									@endif
									@if($orders->handlingfee > 0)
									<tr>
										<td colspan="2"></td><td>Handling Fee</td>
										<td style="text-align:right">{{ $money($orders->handlingfee) }}</td>
									</tr>
									@endif
									<tr>
										<td colspan="2"></td><td>Packaging Fee</td>
										<td style="text-align:right">{{ $money($orders->packaging_fee) }}</td>
									</tr>
									@if((float) $orders->discount_amount != 0)
									<tr>
										<td colspan="2"></td><td>Discount</td>
										<td style="text-align:right">-{{ $money($orders->discount_amount) }}</td>
									</tr>
									@endif
									<tr>
										<td colspan="2"></td><td><b>Grand Total</b></td>
										<td style="text-align:right"><b>{{ $money($orders->payable_amount) }}</b></td>
									</tr>
								</table>
							</td>
						</tr>
						<tr><td colspan="2">&nbsp;</td></tr>
						@if($isQuotation)
						<tr><td colspan="2">Quotation is valid for 7 days.</td></tr>
						@endif
						<tr><td colspan="2">&nbsp;</td></tr>
						<tr><td colspan="2">&nbsp;</td></tr>
					</table>
				</div>
			</div>
		</div>
	</div>
</section>
@endsection
