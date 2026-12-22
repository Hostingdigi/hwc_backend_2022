{{--
	Shipping details of a delivery. $info null: the single delivery of the whole order
	(orders/{id}/singledelivery, with the order status); else one delivery of a multiple
	delivery order (orders/{id}/{infoid}/deliveryinfo).
--}}
@include('admin.includes.header')
<link rel="stylesheet" type="text/css" href="{{ asset('app-assets/vendors/css/pickers/pickadate/pickadate.css') }}">
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
@include('admin.includes.topmenu')
@include('admin.includes.mainmenu')
@php
	$single = $info === null;
	$back = $single ? url('/admin/orders') : url('/admin/orders/'.$order->order_id.'/multipledelivery');
	// the saved delivery's values when editing one, else the order's shipping address
	$value = fn ($field, $fallback = '') => old($field, $info->{$field} ?? $fallback);
	$shipCountry = old('ship_country', $info->ship_country ?? optional($countries->firstWhere('countrycode', $order->ship_country))->countryid);
@endphp
<div class="app-content content" style="background-color:#fff;">
	<div class="content-overlay"></div>
	<div class="header-navbar-shadow"></div>
	<div class="content-wrapper" style="width:60%; margin:0 auto;">
		<div class="content-header row">
			<div class="content-header-left col-md-12 col-12 mb-2">
				<div class="row breadcrumbs-top">
					<div class="col-8"><h2 class="content-header-title float-left mb-0">Manage Order</h2></div>
					<div class="col-4" style="text-align:right;">
						<a href="{{ $back }}" class="btn"><span><i class="feather icon-arrow-left"></i> Back</span></a>
					</div>
				</div>
			</div>
		</div>
		<div class="content-body">
		<section id="basic-horizontal-layouts">
			<div class="card">
				<div class="card-header"><h4 class="card-title">{{ $single ? 'Delivery' : 'Delivery Info' }}</h4></div>
				<div class="card-content"><div class="card-body">
					@include('admin.order.partials.flash')
					<form class="form form-horizontal" name="delivery_frm" id="delivery_frm" method="post"
						action="{{ url($single ? '/admin/orders/updatesingledelivery' : '/admin/orders/updatedeliveryinfo') }}">
						{{ csrf_field() }}
						<input type="hidden" name="orderid" value="{{ $order->order_id }}">
						@unless($single)
							<input type="hidden" name="deliveryinfoid" value="{{ $info->delivery_id }}">
						@endunless
						<div class="form-body">
							<div class="form-group row">
								<div class="col-md-4"><span>Invoice No</span></div>
								<div class="col-md-8"><input type="text" class="form-control" value="{{ $orderNumber }}" disabled></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Shipping By <span class="badge badge-dot badge-danger"> </span></span></div>
								<div class="col-md-8">
									<select name="shipping_by" class="form-control" id="shipping_by" required>
										<option value="">Select</option>
										@foreach(\App\Http\Controllers\Admin\OrderController::SHIPPERS as $shipper)
											<option value="{{ $shipper }}" @selected($value('shipping_by') === $shipper)>{{ $shipper }}</option>
										@endforeach
									</select>
								</div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Requested Tracking No <span class="badge badge-dot badge-danger"> </span></span></div>
								<div class="col-md-8">
									<input type="text" id="requested_tracking_number" class="form-control" name="requested_tracking_number" maxlength="100"
										value="{{ old('requested_tracking_number', ($info->ship_tracking_number ?? '') ?: $trackingid) }}" required>
									<small class="text-muted">Ninja Van gives its own tracking number when it accepts the delivery.</small>
								</div>
							</div>
							<div id="ninjaform" style="display:none;">
								<div class="form-group row">
									<div class="col-md-4"><span>Box Size</span></div>
									<div class="col-md-8">
										<select name="size" class="form-control">
											@foreach(\App\Http\Controllers\Admin\OrderController::NINJA_BOXES as $box)
												<option value="{{ $box }}" @selected($value('size') === $box)>{{ $box }}</option>
											@endforeach
										</select>
									</div>
								</div>
								<div class="form-group row">
									<div class="col-md-4"><span>Weight (kg)</span></div>
									<div class="col-md-8"><input type="number" step="0.001" min="0" id="weight" class="form-control" name="weight" value="{{ $value('weight') }}"></div>
								</div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Address 1 <span class="badge badge-dot badge-danger"> </span></span></div>
								<div class="col-md-8"><input type="text" class="form-control" name="ship_ads1" maxlength="255" value="{{ $value('ship_ads1', $order->ship_ads1) }}" required></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Address 2</span></div>
								<div class="col-md-8"><input type="text" class="form-control" name="ship_ads2" maxlength="255" value="{{ $value('ship_ads2', $order->ship_ads2) }}"></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Country <span class="badge badge-dot badge-danger"> </span></span></div>
								<div class="col-md-8">
									<select name="ship_country" class="form-control" required>
										<option value=""></option>
										@foreach($countries as $country)
											<option value="{{ $country->countryid }}" @selected((string) $shipCountry === (string) $country->countryid)>{{ $country->countryname }}</option>
										@endforeach
									</select>
								</div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Postal Code <span class="badge badge-dot badge-danger"> </span></span></div>
								<div class="col-md-8"><input type="text" class="form-control" name="ship_zip" maxlength="50" value="{{ $value('ship_zip', $order->ship_zip) }}" required></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Contact Number</span></div>
								<div class="col-md-8"><input type="text" class="form-control" name="ship_mobile" maxlength="50" value="{{ $value('ship_mobile', $order->ship_mobile) }}"></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Pickup Instructions</span></div>
								<div class="col-md-8"><textarea class="form-control" name="pickup_instruction" maxlength="255">{{ $value('pickup_instruction') }}</textarea></div>
							</div>
							<div class="form-group row">
								<div class="col-md-4"><span>Delivery Instructions <span id="instructions_required" class="badge badge-dot badge-danger" style="display:none;"> </span></span></div>
								<div class="col-md-8"><textarea id="delivery_instructions" class="form-control" name="delivery_instructions" maxlength="2000">{{ $value('delivery_instructions') }}</textarea></div>
							</div>
							@if($single)
								<div class="form-group row">
									<div class="col-md-4"><span>Change Invoice Status</span></div>
									<div class="col-md-8">
										<select name="order_status" class="form-control">
											<option value="2" @selected((string) old('order_status', $order->order_status) === '2')>Mark as Shipped</option>
											<option value="1" @selected((string) old('order_status', $order->order_status) === '1')>Mark as Paid/ Shippment Pending</option>
											<option value="0" @selected((string) old('order_status', $order->order_status) === '0')>Mark as Not Paid</option>
										</select>
										<small class="text-muted">Shipped records the whole order as delivered and emails the customer.</small>
									</div>
								</div>
							@endif
							<div class="col-md-8 offset-md-4">
								<button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
								<a href="{{ $back }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
							</div>
						</div>
					</form>
				</div></div>
			</div>
		</section>
		</div>
	</div>
</div>

<div class="sidenav-overlay"></div>
<div class="drag-target"></div>
@include('admin.includes.footer')
<script type="text/javascript">
$(document).ready(function() {
	// Ninja Van: box size, weight and delivery instructions (required) are sent to it
	function toggleNinja() {
		var ninja = $('#shipping_by').val() == 'Ninja Van';
		$('#ninjaform').toggle(ninja);
		$('#instructions_required').toggle(ninja);
		$('#delivery_instructions').prop('required', ninja);
	}
	$('#shipping_by').change(toggleNinja);
	toggleNinja();
});
</script>
