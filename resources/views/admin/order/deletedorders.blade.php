@include('admin.includes.header')
<style>
html body .content .content-wrapper { padding: calc(2.2rem - 0.4rem) 1.5rem 0; }
</style>
<link rel="stylesheet" type="text/css" href="{{asset('app-assets/vendors/css/pickers/pickadate/pickadate.css')}}">
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
@include('admin.includes.topmenu')
@include('admin.includes.mainmenu')

{{-- Archives: deleted orders (OrderController::deletedorders), read-only. --}}
<div class="app-content content" style="background-color:#fff;">
	<div class="content-overlay"></div>
	<div class="header-navbar-shadow"></div>
	<div class="content-wrapper" style="width:100%; margin:0 auto;">
		<div class="content-header row">
			<div class="content-header-left col-md-12 col-12 mb-2">
				<div class="row breadcrumbs-top">
					<div class="col-12 text-center"><h2 class="content-header-title">Manage Deleted Orders</h2></div>
				</div>
			</div>
		</div>
		<div class="content-body">
		<section id="data-list-view" class="data-list-view-header">
			@include('admin.order.partials.flash')
			@include('admin.order.partials.warnings')

			@include('admin.order.partials.filters', ['pending' => false, 'url' => '/admin/archives', 'exportUrl' => '', 'canExport' => false,
				'statuses' => \App\Http\Controllers\Admin\OrderController::ARCHIVE_STATUSES])

			<p>{{ $orders->total() }} deleted order(s)</p>

			<div class="table-responsive">
				<table class="table table-striped">
					<thead>
						<tr style="background:#CCC;">
							<th>S.NO</th>
							<th>Order Id</th>
							<th>Date</th>
							<th>Customer Name</th>
							<th>Amount</th>
							<th>Invoice Type</th>
							<th>Delivery In</th>
							<th>Status</th>
							<th>Payment Method</th>
							<th>Deleted</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
					@forelse($orders as $order)
						@php
							$attributes = $order->getAttributes();
							$archivedBy = (int) ($attributes['archived_by'] ?? 0);
						@endphp
						<tr>
							<td>{{ $orders->firstItem() + $loop->index }}</td>
							<td>{{ $order->order_id }}<br><small class="text-muted">{{ $order->displayNumber() }}</small></td>
							<td>{{ $order->placedAt()?->format('d M Y') }}</td>
							<td>{{ $order->bill_fname }} {{ $order->bill_lname }}</td>
							<td>S${{ number_format((float) $order->payable_amount, 2) }}</td>
							<td>{{ (int) $order->order_type === 1 ? 'Online Order' : 'Quotation' }}</td>
							<td>{{ in_array($order->ship_method, $selfCollection) ? 'Self Collection' : ((int) $order->delivery_times === 1 ? 'Single Delivery' : 'Multiple Delivery') }}</td>
							<td>{{ $order->statusLabel() }}</td>
							<td>{{ $order->pay_method }}</td>
							<td>
								@if(!empty($attributes['archived_at']))
									{{ \Illuminate\Support\Carbon::parse($attributes['archived_at'])->format('d M Y h:i A') }}
									@if($archivedBy)<br><small class="text-muted">by {{ $adminNames[$archivedBy] ?? 'admin #' . $archivedBy }}</small>@endif
								@else
									<span class="text-muted">-</span>
								@endif
							</td>
							<td align="center">
								@if($canView)
									<a href="{{ url('/admin/archiveorder/'.$order->order_id) }}" title="View"><i class="fa fa-search" aria-hidden="true"></i></a>
								@endif
							</td>
						</tr>
					@empty
						<tr><td colspan="11" align="center">No Records Found</td></tr>
					@endforelse
					</tbody>
				</table>
			</div>
			<div class="row" style="padding:10px 0;">
				<div class="col-md-12">@include('admin.order.partials.pagination', ['paginator' => $orders])</div>
			</div>
		</section>
		</div>
	</div>
</div>

<div class="sidenav-overlay"></div>
<div class="drag-target"></div>
@include('admin.includes.footer')
<script src="{{asset('app-assets/vendors/js/pickers/pickadate/picker.js')}}"></script>
<script src="{{asset('app-assets/vendors/js/pickers/pickadate/picker.date.js')}}"></script>
<script>
$(function() {
	$('.pickadate').pickadate({ format: 'yyyy-mm-dd' });
});
</script>
