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
                            <h2 class="content-header-title float-left mb-0">Manage Role &amp; Rights</h2>
                        </div>
						@if(in_array('32_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/roleandrights/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="roleandrights"><span>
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

				<form method="get" action="{{ url('/admin/roleandrights') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search role name" value="{{ $search }}">
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '')
							<a href="{{ url('/admin/roleandrights') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $rolerights->total() }} role(s). Super admins have every right and need no role. A role given to admins cannot be deleted.</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="roleandrights">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>ROLE NAME</th>
								<th>MODULES</th>
								<th>ADMINS</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($rolerights as $roleright)
							@php
								$admins = (int) ($adminCounts[$roleright->id] ?? 0);
								$canChange = in_array($roleright->id, $editable, true);
							@endphp
							<tr>
								<td>{{ $rolerights->firstItem() + $loop->index }}</td>
								<td>{{ $roleright->role_name }} @if ((int) $roleright->id === $adminrole) <span class="badge badge-info">Your role</span> @endif</td>
								<td>{{ count(array_intersect($roleright->rightsList(), $moduleIds)) }}</td>
								<td>{{ $admins }}</td>
								<td>{{ $roleright->updated_at ? $roleright->updated_at->format('d M Y h:i A') : '' }}</td>
								<td align="center">
								@if ((in_array('32_Edit', $moduleaccess) || $adminrole == 0) && $canChange)
									<a href="{{ url('/admin/roleandrights/'.$roleright->id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('32_Delete', $moduleaccess) || $adminrole == 0) && $canChange && $admins === 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $roleright->id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="6" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
                </div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($rolerights->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($rolerights->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $rolerights->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($rolerights->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $rolerights->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($rolerights->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $rolerights->lastPage()) as $i)
									@if($i >= $rolerights->currentPage() - 2 && $i <= $rolerights->currentPage() + 2)
										@if ($i == $rolerights->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $rolerights->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($rolerights->currentPage() < $rolerights->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($rolerights->currentPage() < $rolerights->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $rolerights->appends($_GET)->url($rolerights->lastPage()) }}">{{ $rolerights->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($rolerights->hasMorePages())
									<li><a href="{{ $rolerights->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this role?')) {
		adminPost("{{ url('/admin/roleandrights') }}/"+id+"/destroy");
	}
}
</script>
