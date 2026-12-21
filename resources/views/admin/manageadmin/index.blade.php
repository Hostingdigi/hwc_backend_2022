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
                            <h2 class="content-header-title float-left mb-0">Manage Admin</h2>
                        </div>
						@if(in_array('33_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/manageadmin/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="manageadmin"><span>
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

				<form method="get" action="{{ url('/admin/manageadmin') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search username, name or designation" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="role" class="form-control">
							<option value="">All roles</option>
							@foreach ($roles as $value => $label)
								<option value="{{ $value }}" @selected($role === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $role !== '')
							<a href="{{ url('/admin/manageadmin') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $manageadmins->total() }} admin(s). Super admins are not listed.</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="manageadmin">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>USERNAME</th>
								<th>NAME</th>
								<th>DESIGNATION</th>
								<th>ROLE</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($manageadmins as $manageadmin)
							<tr>
								<td>{{ $manageadmins->firstItem() + $loop->index }}</td>
								<td>{{ $manageadmin->username }} @if ($manageadmin->id === auth('admin')->id()) <span class="badge badge-info">You</span> @endif</td>
								<td>{{ $manageadmin->name }}</td>
								<td>{{ $manageadmin->designation }}</td>
								<td>{{ $roles[$manageadmin->priority] ?? 'Unknown role' }}</td>
								<td>{{ $manageadmin->updated_at ? $manageadmin->updated_at->format('d M Y h:i A') : '' }}</td>
								<td align="center">
								@php
									$canChange = in_array((int) $manageadmin->priority, $assignable, true);
									$isSelf = $manageadmin->id === auth('admin')->id();
								@endphp
								@if ((in_array('33_Edit', $moduleaccess) || $adminrole == 0) && $canChange)
									<a href="{{ url('/admin/manageadmin/'.$manageadmin->id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('33_Delete', $moduleaccess) || $adminrole == 0) && $canChange && !$isSelf)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $manageadmin->id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($manageadmins->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($manageadmins->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $manageadmins->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($manageadmins->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $manageadmins->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($manageadmins->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $manageadmins->lastPage()) as $i)
									@if($i >= $manageadmins->currentPage() - 2 && $i <= $manageadmins->currentPage() + 2)
										@if ($i == $manageadmins->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $manageadmins->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($manageadmins->currentPage() < $manageadmins->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($manageadmins->currentPage() < $manageadmins->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $manageadmins->appends($_GET)->url($manageadmins->lastPage()) }}">{{ $manageadmins->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($manageadmins->hasMorePages())
									<li><a href="{{ $manageadmins->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this admin? They can no longer sign in.')) {
		adminPost("{{ url('/admin/manageadmin') }}/"+id+"/destroy");
	}
}
</script>
