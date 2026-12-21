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
                            <h2 class="content-header-title float-left mb-0">Manage Announcement</h2>
                        </div>
						@if(in_array('11_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/announcement/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="announcement"><span>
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

				<div class="alert alert-secondary">
					<strong>Shown on the site now:</strong>
					@if ($siteText !== '') {{ $siteText }} @else <span class="text-muted">nothing (no active message)</span> @endif
				</div>

				<form method="get" action="{{ url('/admin/announcement') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search message" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\Announcements::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/announcement') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $announcements->total() }} message(s)</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="announcement">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>MESSAGE</th>
								<th>DISPLAY ORDER</th>
								<th>STATUS</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($announcements as $announcement)
							<tr>
								<td>{{ $announcements->firstItem() + $loop->index }}</td>
								<td>{{ \Illuminate\Support\Str::limit(\App\Models\Announcements::plainText($announcement->message), 150) }}</td>
								<td>{{ $announcement->display_order }}</td>
								<td>@if ((int) $announcement->status === \App\Models\Announcements::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td>{{ $announcement->updated_at ? $announcement->updated_at->format('d M Y h:i A') : '' }}</td>
								<td align="center">
								@if (in_array('11_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus({{ $announcement->id }}, {{ (int) $announcement->status }})">
									@if ((int) $announcement->status === 1) <i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else <i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a>
								@endif
								@if (in_array('11_Edit', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="{{ url('/admin/announcement/'.$announcement->id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if (in_array('11_Delete', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $announcement->id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($announcements->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($announcements->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $announcements->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($announcements->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $announcements->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($announcements->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $announcements->lastPage()) as $i)
									@if($i >= $announcements->currentPage() - 2 && $i <= $announcements->currentPage() + 2)
										@if ($i == $announcements->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $announcements->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($announcements->currentPage() < $announcements->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($announcements->currentPage() < $announcements->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $announcements->appends($_GET)->url($announcements->lastPage()) }}">{{ $announcements->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($announcements->hasMorePages())
									<li><a href="{{ $announcements->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this announcement? It is removed from the site and the app.')) {
		adminPost("{{ url('/admin/announcement') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to '+statustext+' this announcement?')) {
		adminPost("{{ url('/admin/announcement') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>
