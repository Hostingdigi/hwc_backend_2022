@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
    <!-- BEGIN: Header-->
	<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:80%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Customer Group</h2>                            
                        </div>
						@if(in_array('15_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/customergroup/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="categories"><span>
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
				@if (session('error'))
					<div class="alert alert-danger alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('error') }}</p>
					</div>
				@endif

				<form method="get" action="{{ url('/admin/customergroup') }}" class="row mb-0">
					<div class="col-md-3 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search group name" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\CustomerGroup::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="type" class="form-control">
							<option value="">Up &amp; Discount</option>
							@foreach (\App\Models\CustomerGroup::TYPES as $value => $label)
								<option value="{{ $value }}" @selected($type === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="unit" class="form-control">
							<option value="">SGD &amp; %</option>
							@foreach (\App\Models\CustomerGroup::UNITS as $value => $label)
								<option value="{{ $value }}" @selected($unit === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '' || $type !== '' || $unit !== '')
							<a href="{{ url('/admin/customergroup') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $customergroups->total() }} group(s)</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="customergroups">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>GROUP</th>
								<th>PRICE ADJUSTMENT</th>
								<th>CUSTOMERS</th>
								<th>STATUS</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($customergroups as $customergroup)
							@php($customers = (int) ($customerCounts[$customergroup->Id] ?? 0))
							<tr>
								<td>{{ $customergroups->firstItem() + $loop->index }}</td>
								<td>{{ $customergroup->GroupTitle }} @if ($customergroup->isDefault()) <span class="badge badge-info">Default</span> @endif</td>
								<td>{{ $customergroup->adjustmentLabel() }}</td>
								<td>{{ number_format($customers) }}</td>
								<td>@if ((int) $customergroup->Status === \App\Models\CustomerGroup::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td>{{ $customergroup->updated_at ? $customergroup->updated_at->format('d M Y h:i A') : '' }}</td>
								<td align="center">
								@if (in_array('15_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus({{ $customergroup->Id }}, {{ (int) $customergroup->Status }})">
									@if ((int) $customergroup->Status === 1) <i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else <i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a>
								@endif
								@if (in_array('15_Edit', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="{{ url('/admin/customergroup/'.$customergroup->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('15_Delete', $moduleaccess) || $adminrole == 0) && !$customergroup->isDefault() && $customers === 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $customergroup->Id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($customergroups->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($customergroups->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $customergroups->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($customergroups->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $customergroups->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($customergroups->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $customergroups->lastPage()) as $i)
									@if($i >= $customergroups->currentPage() - 2 && $i <= $customergroups->currentPage() + 2)
										@if ($i == $customergroups->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $customergroups->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($customergroups->currentPage() < $customergroups->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($customergroups->currentPage() < $customergroups->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $customergroups->appends($_GET)->url($customergroups->lastPage()) }}">{{ $customergroups->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($customergroups->hasMorePages())
									<li><a href="{{ $customergroups->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	var chk = confirm('Are you sure you want to delete this customer group? Its product and brand group prices are set In-Active.');
	if(chk) {
		adminPost("{{ url('/admin/customergroup') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = 'Activate';
	if(status == 1) {
		statustext = 'De-Activate';
	}
	var chk = confirm('Are you sure! you want to '+statustext+' this customer group?');
	if(chk) {
		adminPost("{{ url('/admin/customergroup') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>	

