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
                            <h2 class="content-header-title float-left mb-0">Manage Local Shipping Method</h2>
                        </div>
						@if(in_array('30_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/local_shipping_methods/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="local_shipping_methods"><span>
                            <i class="feather icon-plus"></i> Add New</span></a> </div>
						</div>
						@endif
                    </div>
                </div>
            </div>
			<div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@if (session('success'))
					<div class="alert alert-success alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('success') }}</p>
					</div>
				@endif
				@if (session('warning'))
					<div class="alert alert-warning alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('warning') }}</p>
					</div>
				@endif
				@if (session('error'))
					<div class="alert alert-danger alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('error') }}</p>
					</div>
				@endif

				<form method="get" action="{{ url('/admin/local_shipping_methods') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search delivery type or hint" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\LocalShipping::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/local_shipping_methods') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				@if (!$checkoutId)
					<div class="alert alert-danger"><p class="mb-0">No local shipping method is active: Singapore checkout cannot price delivery. Activate one.</p></div>
				@endif
				<p class="text-muted">{{ $Local_shipping_methods->total() }} method(s). Checkout prices Singapore orders with the first active method only (marked "Used at checkout").</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="local_shipping_methods">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>DELIVERY TYPE</th>
								<th>5KG / 15KG / 30KG / ABOVE 30KG (S$)</th>
								<th>FREE FROM (S$)</th>
								<th>ORDER</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($Local_shipping_methods as $method)
							<tr>
								<td>{{ $Local_shipping_methods->firstItem() + $loop->index }}</td>
								<td>{{ $method->EnName }} @if ($method->Id === $checkoutId) <span class="badge badge-success">Used at checkout</span> @endif
									@if ($method->Hint !== null && $method->Hint !== '')<br><small class="text-muted">{{ $method->Hint }}</small>@endif</td>
								<td>{{ $method->PriceRange5 }} / {{ $method->PriceRange15 }} / {{ $method->PriceRange30 }} / {{ $method->PriceRangeAbove30 }}</td>
								<td>{{ $method->FreeShipCost }}</td>
								<td>{{ $method->DisplayOrder }}</td>
								<td>{{ \App\Models\LocalShipping::STATUSES[(int) $method->Status] ?? '' }}</td>
								<td align="center" style="white-space:nowrap;">
								@if (in_array('30_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="{{ $method->Status == 1 ? 'Deactivate' : 'Activate' }}" onclick="chkupdatestatus({{ $method->Id }}, {{ (int) $method->Status }})">@if ($method->Status == 1)<i class="fa fa-eye fa-lg" aria-hidden="true"></i>@else<i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i>@endif</a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('30_Edit', $moduleaccess) || $adminrole == 0)
									<a href="{{ url('/admin/local_shipping_methods/'.$method->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('30_Delete', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $method->Id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="7" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
                </div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($Local_shipping_methods->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($Local_shipping_methods->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $Local_shipping_methods->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($Local_shipping_methods->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $Local_shipping_methods->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($Local_shipping_methods->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $Local_shipping_methods->lastPage()) as $i)
									@if($i >= $Local_shipping_methods->currentPage() - 2 && $i <= $Local_shipping_methods->currentPage() + 2)
										@if ($i == $Local_shipping_methods->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $Local_shipping_methods->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($Local_shipping_methods->currentPage() < $Local_shipping_methods->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($Local_shipping_methods->currentPage() < $Local_shipping_methods->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $Local_shipping_methods->appends($_GET)->url($Local_shipping_methods->lastPage()) }}">{{ $Local_shipping_methods->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($Local_shipping_methods->hasMorePages())
									<li><a href="{{ $Local_shipping_methods->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
								@else
									<li class="disabled"><span>»</span></li>
								@endif
							</ul>
						@endif
					</div>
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
	if (confirm('Are you sure you want to delete this Local Shipping Method?')) {
		adminPost("{{ url('/admin/local_shipping_methods') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	if (confirm('Are you sure you want to ' + (status == 1 ? 'deactivate' : 'activate') + ' this Local Shipping Method?')) {
		adminPost("{{ url('/admin/local_shipping_methods') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>
