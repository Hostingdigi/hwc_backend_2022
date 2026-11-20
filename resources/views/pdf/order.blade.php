@php
	// PDF (dompdf): plain HTML + inline CSS only, no layout, no external files.
	$money = fn ($amount) => 'S$' . number_format((float) str_replace(',', '', (string) $amount), 2);
	$statusLabels = [0 => 'Payment Pending', 1 => 'Paid, Shipping Pending', 2 => 'Shipped', 3 => 'Shipped', 4 => 'Delivered',
		5 => 'On The Way To You', 6 => 'Partially Delivered', 7 => 'Partially Refunded', 8 => 'Fully Refunded', 9 => 'Ready For Collection'];
	$unavailableLabels = [1 => 'Call Me', 2 => 'Do Not Replace', 3 => 'Replace With Similar Item(s)'];
	$subtotal = ((float) $order->payable_amount + (float) $order->discount_amount)
		- ((float) $order->shipping_cost + (float) $order->packaging_fee + (float) $order->tax_collected + (float) $order->fuelcharges + (float) $order->handlingfee);
	$fuelPercent = rtrim(rtrim(number_format((float) $order->fuelcharge_percentage, 2), '0'), '.');
	$isSelfCollect = stripos($deliveryMethod, 'Self Collect') !== false;
	$title = $isQuotation ? 'Quotation' : 'Invoice';
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }} {{ $number }}</title>
<style>
	@page { margin: 28px 32px; }
	body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
	h1 { font-size: 20px; margin: 0 0 4px; }
	table { width: 100%; border-collapse: collapse; }
	.muted { color: #666; }
	.right { text-align: right; }
	.center { text-align: center; }
	.top td { vertical-align: top; }
	.box td { vertical-align: top; padding: 0 0 12px; }
	.items th { background: #f0f0f0; border: 1px solid #ccc; padding: 6px; text-align: left; }
	.items td { border: 1px solid #ccc; padding: 6px; }
	.totals td { padding: 4px 6px; }
	.totals .grand td { font-weight: bold; font-size: 13px; border-top: 2px solid #222; }
	.note { margin-top: 14px; padding: 8px; background: #f7f7f7; }
</style>
</head>
<body>

<table class="top">
	<tr>
		<td style="width:50%;">
			@if($logo)<img src="{{ $logo }}" style="max-height:60px;" alt=""><br>@endif
			@if($settings)
				{{-- company_address already starts with the company name --}}
				{!! nl2br(e($settings->company_address)) !!}<br>
				@if($settings->company_fax)Fax: {{ $settings->company_fax }}<br>@endif
				@if($settings->GST_res_no)GST No: {{ $settings->GST_res_no }}@endif
			@endif
		</td>
		<td style="width:50%;" class="right">
			<h1>{{ $title }}</h1>
			<b>{{ $title }} #: {{ $number }}</b><br>
			Date: {{ optional($order->placedAt())->format('d/m/Y') }}<br>
			@if($isQuotation)
				Valid until: {{ $validUntil->format('d/m/Y') }}<br>
			@else
				Status: {{ $statusLabels[(int) $order->order_status] ?? '' }}<br>
			@endif
			@if($order->pay_method)Payment: {{ $order->pay_method }}<br>@endif
			Delivery: {{ $deliveryMethod }}<br>
			If item(s) unavailable: {{ $unavailableLabels[(int) $order->if_items_unavailabel] ?? '-' }}
		</td>
	</tr>
</table>

<br>
<table class="box">
	<tr>
		<td style="width:50%;">
			<b>Billing Info</b><br>
			@if($order->bill_compname){{ $order->bill_compname }}<br>@endif
			{{ trim($order->bill_fname . ' ' . $order->bill_lname) }}<br>
			{{ $order->bill_ads1 }}<br>
			@if($order->bill_ads2){{ $order->bill_ads2 }}<br>@endif
			{{ trim($order->bill_city . ' ' . $order->bill_state) }}<br>
			{{ $billCountry }}{{ $order->bill_zip ? ' - ' . $order->bill_zip : '' }}<br>
			{{ $order->bill_email }} &middot; {{ $order->bill_mobile }}
		</td>
		<td style="width:50%;">
			<b>Shipping Info</b><br>
			@if($isSelfCollect)
				{{ $deliveryMethod }}
			@else
				{{ trim($order->ship_fname . ' ' . $order->ship_lname) }}<br>
				{{ $order->ship_ads1 }}<br>
				@if($order->ship_ads2){{ $order->ship_ads2 }}<br>@endif
				{{ trim($order->ship_city . ' ' . $order->ship_state) }}<br>
				{{ $shipCountry }}{{ $order->ship_zip ? ' - ' . $order->ship_zip : '' }}<br>
				{{ $order->ship_email }} &middot; {{ $order->ship_mobile }}
			@endif
		</td>
	</tr>
</table>

<table class="items">
	<thead>
		<tr><th style="width:50%;">Item</th><th class="center" style="width:12%;">Qty</th><th class="right" style="width:19%;">Price</th><th class="right" style="width:19%;">Total</th></tr>
	</thead>
	<tbody>
		@foreach($lines as $line)
		<tr>
			<td>
				{{ $line->prod_name }}
				@if($line->prod_code)<br><span class="muted">Code: {{ $line->prod_code }}</span>@endif
				@if($line->prod_option)<br><span class="muted">Option: {{ $line->prod_option }}</span>@endif
			</td>
			<td class="center">{{ (int) $line->prod_quantity }}</td>
			<td class="right">{{ $money($line->prod_unit_price) }}</td>
			<td class="right">{{ $money($line->prod_unit_price * $line->prod_quantity) }}</td>
		</tr>
		@endforeach
	</tbody>
</table>

<table class="totals" style="width:45%; margin-left:55%; margin-top:8px;">
	<tr><td>{{ $order->subtotalLabel() }}</td><td class="right">{{ $money($subtotal) }}</td></tr>
	<tr><td>{{ $order->tax_label ?: 'Tax' }}</td><td class="right">{{ $money($order->tax_collected) }}</td></tr>
	<tr><td>Shipping</td><td class="right">{{ $money($order->shipping_cost) }}</td></tr>
	@if($order->fuelcharges > 0)<tr><td>{{ $fuelPercent }}% Fuel Charges</td><td class="right">{{ $money($order->fuelcharges) }}</td></tr>@endif
	@if($order->handlingfee > 0)<tr><td>Handling Fee</td><td class="right">{{ $money($order->handlingfee) }}</td></tr>@endif
	<tr><td>Packaging Fee</td><td class="right">{{ $money($order->packaging_fee) }}</td></tr>
	@if((float) $order->discount_amount != 0)<tr><td>Discount</td><td class="right">-{{ $money($order->discount_amount) }}</td></tr>@endif
	<tr class="grand"><td>Grand Total</td><td class="right">{{ $money($order->payable_amount) }}</td></tr>
</table>

@if($order->delivery_instructions || $isQuotation)
<div class="note">
	@if($order->delivery_instructions)Delivery notes: {{ $order->delivery_instructions }}@endif
	@if($order->delivery_instructions && $isQuotation)<br>@endif
	@if($isQuotation)<b>This quotation is valid until {{ $validUntil->format('d/m/Y') }}. Prices are fixed until then.</b>@endif
</div>
@endif

<p style="margin-top:28px;">
	Thanks and regards,<br>
	<b>{{ $settings->company_name ?? 'HardwareCity (S) Pte Ltd' }}</b>
</p>

</body>
</html>
