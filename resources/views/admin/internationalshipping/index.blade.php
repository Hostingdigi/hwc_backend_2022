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
                            <h2 class="content-header-title float-left mb-0">Manage International Shipping Method</h2>
                        </div>
						@if(in_array('31_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/international_shipping_methods/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="international_shipping_methods"><span>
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

				<form method="get" action="{{ url('/admin/international_shipping_methods') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search zone or country" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\InternationalShipping::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/international_shipping_methods') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				@if ($uncovered)
					<div class="alert alert-warning">
						<p class="mb-0"><strong>{{ count($uncovered) }} active countries are in no active zone</strong>, so overseas orders to them are charged no shipping:
						{{ implode(', ', array_slice($uncovered, 0, 30)) }}@if (count($uncovered) > 30), and {{ count($uncovered) - 30 }} more @endif</p>
					</div>
				@endif

				<p class="text-muted">{{ $internationalshippings->total() }} zone(s). A country can be in one zone only.</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="international_shipping_methods">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>ZONE</th>
								<th>COUNTRIES</th>
								<th>UP TO 30 KG</th>
								<th>PER KG (30.1-70 / 70.1-300 / 300+)</th>
								<th>FREE FROM</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($internationalshippings as $zone)
							@php
								$names = collect($zone->countryIds())->map(fn ($id) => $countryNames[$id] ?? '#'.$id)->sort()->values();
								$bands = \App\Models\InternationalShipping::bands($zone->ShipCost) ?: [];
							@endphp
							<tr>
								<td>{{ $internationalshippings->firstItem() + $loop->index }}</td>
								<td>{{ $zone->Zone }}</td>
								<td style="width:35%;">
									<strong>{{ $names->count() }}</strong>@if ($names->isNotEmpty()): {{ $names->take(8)->implode(', ') }}@if ($names->count() > 8) <span title="{{ $names->implode(', ') }}">and {{ $names->count() - 8 }} more</span>@endif @endif
								</td>
								<td>@if ($bands) {{ count($bands) }} weights, {{ $bands[0][1] }} &ndash; {{ end($bands)[1] }} @else <span class="text-danger">none</span> @endif</td>
								<td>{{ $zone->PriceRange70 }} / {{ $zone->PriceRange300 }} / {{ $zone->PriceRange99999 }}</td>
								<td>{{ (float) $zone->FreeShippingCost > 0 ? $zone->FreeShippingCost : '-' }}</td>
								<td>{{ \App\Models\InternationalShipping::STATUSES[(int) $zone->Status] ?? '' }}</td>
								<td align="center" style="white-space:nowrap;">
								@if (in_array('31_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="{{ $zone->Status == 1 ? 'Deactivate' : 'Activate' }}" onclick="chkupdatestatus({{ $zone->Id }}, {{ (int) $zone->Status }})">@if ($zone->Status == 1)<i class="fa fa-eye fa-lg" aria-hidden="true"></i>@else<i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i>@endif</a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('31_Edit', $moduleaccess) || $adminrole == 0)
									<a href="{{ url('/admin/international_shipping_methods/'.$zone->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('31_Delete', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $zone->Id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($internationalshippings->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($internationalshippings->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $internationalshippings->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($internationalshippings->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $internationalshippings->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($internationalshippings->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $internationalshippings->lastPage()) as $i)
									@if($i >= $internationalshippings->currentPage() - 2 && $i <= $internationalshippings->currentPage() + 2)
										@if ($i == $internationalshippings->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $internationalshippings->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($internationalshippings->currentPage() < $internationalshippings->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($internationalshippings->currentPage() < $internationalshippings->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $internationalshippings->appends($_GET)->url($internationalshippings->lastPage()) }}">{{ $internationalshippings->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($internationalshippings->hasMorePages())
									<li><a href="{{ $internationalshippings->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this International Shipping Method? Its countries will have no overseas shipping rate.')) {
		adminPost("{{ url('/admin/international_shipping_methods') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	if (confirm('Are you sure you want to ' + (status == 1 ? 'deactivate' : 'activate') + ' this International Shipping Method?')) {
		adminPost("{{ url('/admin/international_shipping_methods') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>
