@include('admin.includes.header')
<style>
html body .content .content-wrapper { padding: calc(2.2rem - 0.4rem) 1.5rem 0; }
</style>
<link rel="stylesheet" type="text/css" href="{{asset('app-assets/vendors/css/pickers/pickadate/pickadate.css')}}">
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
@include('admin.includes.topmenu')
@include('admin.includes.mainmenu')

<div class="app-content content" style="background-color:#fff;">
	<div class="content-overlay"></div>
	<div class="header-navbar-shadow"></div>
	<div class="content-wrapper" style="width:100%; margin:0 auto;">
		<div class="content-header row">
			<div class="content-header-left col-md-12 col-12 mb-2">
				<div class="row breadcrumbs-top">
					<div class="col-12 text-center"><h2 class="content-header-title">Manage Pending Orders / Quotations</h2></div>
				</div>
			</div>
		</div>
		<div class="content-body">
		<section id="data-list-view" class="data-list-view-header">
			@include('admin.order.partials.flash')
			@include('admin.order.partials.warnings')

			@include('admin.order.partials.filters', ['pending' => true, 'url' => '/admin/pendingorders', 'exportUrl' => '/admin/exportpendingorders', 'canExport' => $rights['export']])

			<p>{{ $orders->total() }} order(s)</p>

			<form class="form form-horizontal" name="order_frm" id="order_frm" method="post" action="{{ url('/admin/pendingorders/pendingbulkaction') }}">
			{{ csrf_field() }}
			<div class="table-responsive">
				<table class="table table-striped">
					<thead>
						<tr style="background:#CCC;">
							@if($rights['bulk'])<th><input type="checkbox" id="select_all" title="Select all"></th>@endif
							<th>S.NO</th>
							<th>Order Id</th>
							<th>Date</th>
							<th>Customer Name</th>
							<th>Amount</th>
							<th>Invoice Type</th>
							<th>Delivery In</th>
							<th>Status</th>
							<th>Payment Method</th>
							<th>Order From</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
					@forelse($orders as $order)
						@php $selfCollect = in_array($order->ship_method, $selfCollection); @endphp
						<tr>
							@if($rights['bulk'])<td><input type="checkbox" value="{{ $order->order_id }}" name="orderids[]" class="row-check"></td>@endif
							<td>{{ $orders->firstItem() + $loop->index }}</td>
							<td>{{ $order->order_id }}<br><small class="text-muted">{{ $order->displayNumber() }}</small></td>
							<td>{{ $order->placedAt()?->format('d M Y') }}</td>
							<td>{{ $order->bill_fname }} {{ $order->bill_lname }}</td>
							<td>S${{ number_format((float) $order->payable_amount, 2) }}</td>
							<td>{{ (int) $order->order_type === 1 ? 'Online Order' : 'Quotation' }}</td>
							<td>{{ $selfCollect ? 'Self Collection' : ((int) $order->delivery_times === 1 ? 'Single Delivery' : 'Multiple Delivery') }}</td>
							<td>{{ $order->statusLabel() }}</td>
							<td>{{ $order->pay_method }}</td>
							<td>{{ (int) $order->order_from === 0 ? 'Website' : 'Mobile App' }}</td>
							<td align="center" style="white-space:nowrap;">
								@if($rights['view'])
									<a href="{{ url('/admin/pendingorders/'.$order->order_id) }}" title="View"><i class="fa fa-search" aria-hidden="true"></i></a>
								@endif
								{{-- Lines, totals and delivery are worked on in the order pages (Online Order rights) --}}
								@if($orderRights['view'])
									&nbsp;|&nbsp;<a href="{{ url('/admin/orders/'.$order->order_id) }}" title="Order details"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if($orderRights['edit'] && (int) $order->order_type === 1)
									&nbsp;|&nbsp;
									@if($selfCollect)
										<a href="{{ url('/admin/orders/'.$order->order_id.'/selfcollect') }}" title="Self collection"><i class="fa fa-shopping-bag fa-lg" aria-hidden="true"></i></a>
									@elseif((int) $order->delivery_times === 1)
										<a href="{{ url('/admin/orders/'.$order->order_id.'/singledelivery') }}" title="Delivery"><i class="fa fa-truck fa-lg" aria-hidden="true"></i></a>
									@else
										<a href="{{ url('/admin/orders/'.$order->order_id.'/multipledelivery') }}" title="Deliveries"><i class="fa fa-truck fa-lg" aria-hidden="true"></i></a>
									@endif
								@endif
								@if($rights['delete'])
									&nbsp;|&nbsp;<a href="javascript:void(0);" onclick="chkdelete({{ $order->order_id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
							</td>
						</tr>
					@empty
						<tr><td colspan="12" align="center">No Records Found</td></tr>
					@endforelse
					</tbody>
				</table>
			</div>
			<div class="row" style="padding:10px 0;">
				<div class="col-md-10">@include('admin.order.partials.pagination', ['paginator' => $orders])</div>
				@if($rights['bulk'])
				<div class="col-md-2" style="text-align:right; margin-bottom:20px;">
					<select name="bulk_action" id="bulk_action" class="form-control">
						<option value="">Select </option>
						<option value="single_delivery">Mark as Single Delivery</option>
						<option value="multiple_delivery">Mark as Multiple Delivery</option>
						<option value="on_the_way">Mark as On The Way To You</option>
						<option value="partial_delivered">Mark as Partial Delivered</option>
						<option value="partial_refunded">Mark as Partial Refunded</option>
						<option value="full_refunded">Mark as Full Refunded</option>
						<option value="shipped">Mark as Shipped / Delivered</option>
						<option value="converted">Mark as Converted (Invoice)</option>
					</select>
				</div>
				@endif
			</div>
			</form>
		</section>
		</div>
	</div>
</div>

<div class="sidenav-overlay"></div>
<div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id) {
	if (confirm('Are you sure! you want to delete this order? It is moved to Archives.')) {
		adminPost("{{ url('/admin/pendingorders') }}/" + id + "/destroy");
	}
}
</script>
@include('admin.order.partials.list-scripts', ['form' => 'order_frm'])
