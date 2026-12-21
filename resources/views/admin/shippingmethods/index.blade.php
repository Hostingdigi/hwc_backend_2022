@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
	<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:80%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Shipping Methods</h2>
                        </div>
						@if ($rights['add'])
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/shipping_methods/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="shipping_methods"><span>
                            <i class="feather icon-plus"></i> Add New</span></a> </div>
						</div>
						@endif
                    </div>
                </div>
            </div>
			<div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $class)
					@if (session($key))
						<div class="alert alert-{{ $class }} alert-dismissible fade show" role="alert">
							<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
							<p class="mb-0">{{ session($key) }}</p>
						</div>
					@endif
				@endforeach
				@foreach ($missing as $label)
					<div class="alert alert-danger"><p class="mb-0">No {{ strtolower($label) }} shipping method is active: customers with these addresses cannot check out.</p></div>
				@endforeach

				<form method="get" action="{{ url('/admin/shipping_methods') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search title" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="type" class="form-control">
							<option value="">All types</option>
							@foreach (\App\Models\ShippingMethods::TYPES as $value => $label)
								<option value="{{ $value }}" @selected($type === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\ShippingMethods::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '' || $type !== '')
							<a href="{{ url('/admin/shipping_methods') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">Checkout lists the active methods of the customer's address type, by display order. For Singapore, the words "{{ \App\Models\ShippingMethods::PAID_WORDS }}" and "{{ \App\Models\ShippingMethods::FREE_WORD }}" in the title decide how it is charged (see "At checkout").</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="shipping_methods">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>TITLE</th>
								<th>FOR</th>
								<th>AT CHECKOUT</th>
								<th>FLAT PRICE</th>
								<th>FREE FROM</th>
								<th>DISPLAY ORDER</th>
								<th>ORDERS</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($shippingmethods as $shippingmethod)
								<tr>
									<td>{{ $loop->iteration }}</td>
									<td>{{ $shippingmethod->EnName }}</td>
									<td>{{ \App\Models\ShippingMethods::TYPES[(int) $shippingmethod->shipping_type] ?? $shippingmethod->shipping_type }}</td>
									<td><small>{{ \App\Models\ShippingMethods::checkoutRole((int) $shippingmethod->shipping_type, (string) $shippingmethod->EnName) }}</small></td>
									<td>{{ number_format((float) $shippingmethod->Price, 2) }}</td>
									<td>{{ $shippingmethod->FreeShipAvailable ? number_format((float) $shippingmethod->FreeShipCost, 2) : '-' }}</td>
									<td>{{ $shippingmethod->DisplayOrder }}</td>
									<td>{{ number_format((int) ($orderCounts[$shippingmethod->Id] ?? 0)) }}</td>
									<td>{{ \App\Models\ShippingMethods::STATUSES[(int) $shippingmethod->Status] ?? $shippingmethod->Status }}</td>
									<td style="white-space:nowrap;">
										@if ($rights['status'])
											<a href="javascript:void(0);" onclick="chkupdatestatus({{ $shippingmethod->Id }}, {{ (int) $shippingmethod->Status }})" title="{{ (int) $shippingmethod->Status === 1 ? 'De-Activate' : 'Activate' }}">
												<i class="fa {{ (int) $shippingmethod->Status === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i></a>
											&nbsp;|&nbsp;
										@endif
										@if ($rights['edit'])
											<a href="{{ url('/admin/shipping_methods/'.$shippingmethod->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
											&nbsp;|&nbsp;
										@endif
										@if ($rights['delete'])
											<a href="javascript:void(0);" onclick="chkdelete({{ $shippingmethod->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
										@endif
									</td>
								</tr>
							@empty
								<tr><td colspan="10" class="text-center">No shipping methods found.</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>
            </section>
            </div>
        </div>
</div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id) {
	if (confirm('Are you sure you want to delete this shipping method?')) {
		adminPost("{{ url('/admin/shipping_methods') }}/" + id + "/destroy");
	}
}

function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this shipping method?')) {
		adminPost("{{ url('/admin/shipping_methods') }}/" + id + "/" + status + "/updatestatus");
	}
}
</script>
