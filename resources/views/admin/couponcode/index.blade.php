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
        <div class="content-wrapper" style="width:90%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Coupon Code</h2>                            
                        </div>
						@if(in_array('17_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/couponcode/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="categories"><span>
                            <i class="feather icon-plus"></i> Add New</span></a> </div>
						</div>
						@endif
                    </div>
                </div>                
            </div>
            <div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@if (session('error'))
					<div class="alert alert-danger alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close">
							<span aria-hidden="true">&times;</span>
						</button>
						<p class="mb-0">{{ session('error') }}</p>
					</div>
				@endif
				@if (session('success'))
					<div class="alert alert-success alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close">
							<span aria-hidden="true">&times;</span>
						</button>
						<p class="mb-0">{{ session('success') }}</p>
					</div>
				@endif

				<form method="get" action="{{ url('/admin/couponcode') }}" class="row mb-0">
					<div class="col-md-6 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search coupon code" value="{{ $search }}">
					</div>
					<div class="col-md-3 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\Couponcode::STATUSES as $id => $label)
								<option value="{{ $id }}" @selected($status === (string) $id)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/couponcode') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>
				<p class="text-muted">{{ $couponcodes->total() }} coupon code(s)</p>

                <div class="table-responsive">
                        <table class="table table-striped table-bordered" id="couponcodes">
                            <thead>
                                <tr style="background:#CCC;">
                                    <th>S.NO</th>
                                    <th>Coupon Code</th>
                                    <th>Discount</th>
                                    <th>Valid Until</th>
                                    <th>Used / Limit</th>
                                    <th>Customer Type</th>
                                    <th>Only For</th>
                                    <th>Status</th>
									<th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
							@forelse($couponcodes as $ck => $couponcode)
								@php
									$expired = !$couponcode->validity || strtotime($couponcode->validity) < strtotime(date('Y-m-d'));
									$customer = $customers->get($couponcode->customer_id);
								@endphp
                                    <tr>
										<td>{{$ck+1}}</td>
										<td><strong>{{ $couponcode->coupon_code }}</strong></td>
										<td>@if($couponcode->discount_type == 1) {{ rtrim(rtrim(number_format((float) $couponcode->discount, 2), '0'), '.') }}% @else S${{ number_format((float) $couponcode->discount, 2) }} @endif</td>
										<td>
											{{ $couponcode->validity ? date('d M Y', strtotime($couponcode->validity)) : '-' }}
											@if($expired) <span class="badge badge-danger">Expired</span> @endif
										</td>
										<td>{{ $couponcode->usages_count }} / {{ $couponcode->nooftimes }} {{ in_array((int) $couponcode->customer_type, [1, 3]) ? 'per customer' : 'in total' }}</td>
										<td>{{ \App\Http\Controllers\Admin\CouponcodeController::CUSTOMER_TYPES[(int) $couponcode->customer_type] ?? '-' }}</td>
										<td>
											@if($couponcode->customer_id > 0) <div>Customer: {{ $customer ? \App\Http\Controllers\Admin\CouponcodeController::customerLabel($customer) : '#' . $couponcode->customer_id }}</div> @endif
											@if($couponcode->category_id > 0) <div>Category: {{ $categories[$couponcode->category_id] ?? '#' . $couponcode->category_id }}</div> @endif
											@if($couponcode->brand_id > 0) <div>Brand: {{ $brands[$couponcode->brand_id] ?? '#' . $couponcode->brand_id }}</div> @endif
											@if($couponcode->customer_id == 0 && $couponcode->category_id == 0 && $couponcode->brand_id == 0) <span class="text-muted">Everyone</span> @endif
										</td>
										<td>
											@if($couponcode->status == \App\Models\Couponcode::ACTIVE) <span class="badge badge-success">Active</span>
											@elseif($couponcode->status == \App\Models\Couponcode::EXPIRED) <span class="badge badge-danger">Expired</span>
											@else <span class="badge badge-secondary">In-Active</span> @endif
										</td>
										<td style="white-space:nowrap;">
										@if(in_array('17_Status', $moduleaccess) || $adminrole == 0)
										<a href="javascript:void(0);" title="{{ $couponcode->status == 1 ? 'De-activate' : 'Activate' }}" onclick="chkupdatestatus({{ $couponcode->id }}, {{ (int) $couponcode->status }})">
										@if($couponcode->status == 1)<i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else
										<i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a> &nbsp;&nbsp;
										@endif
										@if(in_array('17_Edit', $moduleaccess) || $adminrole == 0)
											<a href="{{ url('/admin/couponcode/'.$couponcode->id.'/edit') }}" title="Edit">
											<i class="fa fa-pencil fa-lg" aria-hidden="true"></i>
											</a>
											&nbsp;&nbsp;
										@endif
										@if(in_array('17_Delete', $moduleaccess) || $adminrole == 0)
											<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $couponcode->id }}, {{ $couponcode->usages_count }})">
												<i class="fa fa-trash fa-lg" aria-hidden="true"></i>
											</a>
										@endif
										</td>
                                    </tr>
							@empty
								<tr><td colspan="9" align="center">No Records Found</td></tr>
							@endforelse
                            </tbody>
                        </table>
                </div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($couponcodes->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($couponcodes->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $couponcodes->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($couponcodes->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $couponcodes->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($couponcodes->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $couponcodes->lastPage()) as $i)
									@if($i >= $couponcodes->currentPage() - 2 && $i <= $couponcodes->currentPage() + 2)
										@if ($i == $couponcodes->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $couponcodes->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($couponcodes->currentPage() < $couponcodes->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($couponcodes->currentPage() < $couponcodes->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $couponcodes->appends($_GET)->url($couponcodes->lastPage()) }}">{{ $couponcodes->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($couponcodes->hasMorePages())
									<li><a href="{{ $couponcodes->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
function chkdelete(id, used) {
	var message = 'Are you sure you want to delete this coupon code?';
	if (used > 0) {
		message = 'This coupon code has been used ' + used + ' time(s). Those orders keep their discount and still show the coupon.\n\n' + message;
	}
	var chk = confirm(message);
	if(chk) {
		adminPost("{{ url('/admin/couponcode') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = 'Activate';
	if(status == 1) {
		statustext = 'De-Activate';
	}
	var chk = confirm('Are you sure! you want to '+statustext+' this couponcode?');
	if(chk) {
		adminPost("{{ url('/admin/couponcode') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>	

