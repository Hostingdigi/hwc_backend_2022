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
        <div class="content-wrapper" style="width:85%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Customer</h2>                            
                        </div>
						@if(in_array('16_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/customer/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="categories"><span>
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

				@php($filtered = $filters['search'] !== '' || $filters['group'] !== '' || $filters['status'] !== '' || $filters['group_admin'] !== '' || $filters['sort'] !== 'newest')
				<form method="get" action="{{ url('/admin/customer') }}" class="card mb-1" id="customer-filter">
					<div class="card-body pb-0">
						<div class="row">
							<div class="col-md-4 mb-1">
								<label class="mb-0" for="search">Search</label>
								<input type="text" id="search" name="search" class="form-control" placeholder="Name, email, username, mobile or customer id" value="{{ $filters['search'] }}">
							</div>
							<div class="col-md-2 mb-1">
								<label class="mb-0" for="group">Group</label>
								<select id="group" name="group" class="form-control">
									<option value="">All groups</option>
									@foreach ($groups as $group)
										<option value="{{ $group->Id }}" @selected($filters['group'] === (string) $group->Id)>{{ $group->GroupTitle }}</option>
									@endforeach
								</select>
							</div>
							<div class="col-md-2 mb-1">
								<label class="mb-0" for="status">Status</label>
								<select id="status" name="status" class="form-control">
									<option value="">All statuses</option>
									@foreach (\App\Models\Customer::STATUSES as $value => $label)
										<option value="{{ $value }}" @selected($filters['status'] === (string) $value)>{{ $label }}</option>
									@endforeach
								</select>
							</div>
							<div class="col-md-2 mb-1">
								<label class="mb-0" for="group_admin">Access</label>
								<select id="group_admin" name="group_admin" class="form-control">
									<option value="">Everyone</option>
									<option value="1" @selected($filters['group_admin'] === '1')>Group admins</option>
									<option value="0" @selected($filters['group_admin'] === '0')>Customers</option>
								</select>
							</div>
							<div class="col-md-2 mb-1">
								<label class="mb-0" for="sort">Sort by</label>
								<select id="sort" name="sort" class="form-control">
									<option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
									<option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest first</option>
									<option value="first_asc" @selected($filters['sort'] === 'first_asc')>First name A-Z</option>
									<option value="first_desc" @selected($filters['sort'] === 'first_desc')>First name Z-A</option>
									<option value="last_asc" @selected($filters['sort'] === 'last_asc')>Last name A-Z</option>
									<option value="last_desc" @selected($filters['sort'] === 'last_desc')>Last name Z-A</option>
								</select>
							</div>
						</div>
						<div class="mb-1">
							<button type="submit" class="btn btn-primary">Search</button>
							@if ($filtered)
								<a href="{{ url('/admin/customer') }}" class="btn btn-outline-secondary">Clear</a>
							@endif
						</div>
					</div>
				</form>

				<p class="text-muted">{{ number_format($customers->total()) }} customer(s)</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="customers">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>NAME</th>
								<th>EMAIL / USERNAME</th>
								<th>MOBILE</th>
								<th>GROUP</th>
								<th>STATUS</th>
								<th>REGISTERED</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($customers as $customer)
							<tr>
								<td>{{ $customers->firstItem() + $loop->index }}</td>
								<td>
									{{ $customer->full_name }}
									@if ((int) $customer->group_admin === 1) <span class="badge badge-info">Group Admin</span> @endif
									<div class="small text-muted">ID {{ $customer->cust_id }}</div>
								</td>
								<td>
									{{ $customer->cust_email }}
									@if ($customer->cust_username && strcasecmp($customer->cust_username, (string) $customer->cust_email) !== 0)
										<div class="small text-muted">{{ $customer->cust_username }}</div>
									@endif
								</td>
								<td>{{ $customer->cust_phone }}</td>
								<td>{{ $groupNames[$customer->cust_type] ?? '-' }}</td>
								<td>@if ((int) $customer->cust_status === \App\Models\Customer::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td style="white-space:nowrap;">{{ $customer->cust_create_datetime ? \Illuminate\Support\Carbon::parse($customer->cust_create_datetime)->format('d M Y') : '' }}</td>
								<td style="white-space:nowrap;">
								@php($links = [])
								@if (in_array('16_Status', $moduleaccess) || $adminrole == 0)
									@php($links[] = '<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus(' . $customer->cust_id . ', ' . (int) $customer->cust_status . ')"><i class="fa ' . ((int) $customer->cust_status === 1 ? 'fa-eye' : 'fa-eye-slash') . ' fa-lg" aria-hidden="true"></i></a>')
								@endif
								@if (in_array('16_Edit', $moduleaccess) || $adminrole == 0)
									@php($links[] = '<a href="' . e(url('/admin/customer/' . $customer->cust_id . '/edit')) . '" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>')
								@endif
								@if (in_array('16_Delete', $moduleaccess) || $adminrole == 0)
									@php($links[] = '<a href="javascript:void(0);" title="Delete" onclick="chkdelete(' . $customer->cust_id . ')"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>')
								@endif
								{!! implode(' &nbsp;|&nbsp; ', $links) !!}
								</td>
							</tr>
						@empty
							<tr><td colspan="8" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
                </div>

				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($customers->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($customers->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $customers->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($customers->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $customers->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($customers->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $customers->lastPage()) as $i)
									@if($i >= $customers->currentPage() - 2 && $i <= $customers->currentPage() + 2)
										@if ($i == $customers->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $customers->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($customers->currentPage() < $customers->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($customers->currentPage() < $customers->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $customers->appends($_GET)->url($customers->lastPage()) }}">{{ $customers->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($customers->hasMorePages())
									<li><a href="{{ $customers->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	var chk = confirm('Are you sure you want to delete this customer? They will be logged out and can no longer log in. Their orders are kept.');
	if(chk) {
		adminPost("{{ url('/admin/customer') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = 'Activate';
	if(status == 1) {
		statustext = 'De-Activate';
	}
	var chk = confirm('Are you sure! you want to '+statustext+' this customer?');
	if(chk) {
		adminPost("{{ url('/admin/customer') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>	
