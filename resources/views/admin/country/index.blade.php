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
                            <h2 class="content-header-title float-left mb-0">Manage Country</h2>
                        </div>
						@if(in_array('29_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/country/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="country"><span>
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

				<form method="get" action="{{ url('/admin/country') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search name, code or tax title" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\Country::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/country') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				@if ($duplicateCodes)
					<div class="alert alert-warning"><p class="mb-0">These codes are used by more than one country, so checkout may pick the wrong one: <strong>{{ implode(', ', $duplicateCodes) }}</strong>. Give each country its own ISO code.</p></div>
				@endif

				<p class="text-muted">{{ $countries->total() }} country(ies). Inactive countries are not offered at checkout or in the apps.</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="country">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>COUNTRY</th>
								<th>CODE</th>
								<th>PHONE CODE</th>
								<th>TAX</th>
								<th>SHIPPING ZONE</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($countries as $country)
							<tr>
								<td>{{ $countries->firstItem() + $loop->index }}</td>
								<td>{{ $country->countryname }}</td>
								<td>{{ $country->countrycode }} @if (in_array($country->countrycode, $duplicateCodes, true)) <span class="badge badge-warning">Duplicate</span> @endif</td>
								<td>{{ $country->phonecode ? '+'.$country->phonecode : '' }}</td>
								<td>{{ $country->taxtitle ?: 'Tax' }} - {{ $country->taxpercentage }}%</td>
								<td>@if ($country->isHome()) Local shipping @else {{ $zones[$country->countryid] ?? '-' }} @endif</td>
								<td>{{ \App\Models\Country::STATUSES[(int) $country->country_status] ?? '' }}</td>
								<td align="center" style="white-space:nowrap;">
								@if ((in_array('29_Status', $moduleaccess) || $adminrole == 0) && !$country->isHome())
									<a href="javascript:void(0);" title="{{ $country->country_status == 1 ? 'Deactivate' : 'Activate' }}" onclick="chkupdatestatus({{ $country->countryid }}, {{ (int) $country->country_status }})">@if ($country->country_status == 1)<i class="fa fa-eye fa-lg" aria-hidden="true"></i>@else<i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i>@endif</a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('29_Edit', $moduleaccess) || $adminrole == 0)
									<a href="{{ url('/admin/country/'.$country->countryid.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('29_Delete', $moduleaccess) || $adminrole == 0) && !$country->isHome())
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $country->countryid }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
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
						@if ($countries->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($countries->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $countries->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($countries->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $countries->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($countries->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $countries->lastPage()) as $i)
									@if($i >= $countries->currentPage() - 2 && $i <= $countries->currentPage() + 2)
										@if ($i == $countries->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $countries->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($countries->currentPage() < $countries->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($countries->currentPage() < $countries->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $countries->appends($_GET)->url($countries->lastPage()) }}">{{ $countries->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($countries->hasMorePages())
									<li><a href="{{ $countries->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this country? Customers can no longer choose it.')) {
		adminPost("{{ url('/admin/country') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	if (confirm('Are you sure you want to ' + (status == 1 ? 'deactivate' : 'activate') + ' this country?')) {
		adminPost("{{ url('/admin/country') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>
