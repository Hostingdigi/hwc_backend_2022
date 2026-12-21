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
                            <h2 class="content-header-title float-left mb-0">Manage Email Template</h2>
                        </div>
						@if(in_array('12_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/emailtemplate/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="emailtemplate"><span>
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

				<form method="get" action="{{ url('/admin/emailtemplate') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search name or subject" value="{{ $search }}">
					</div>
					<div class="col-md-3 mb-1">
						<select name="type" class="form-control">
							<option value="">All types</option>
							@foreach (\App\Models\EmailTemplate::TYPES as $value => $label)
								<option value="{{ $value }}" @selected($type === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\EmailTemplate::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $type !== '' || $status !== '')
							<a href="{{ url('/admin/emailtemplate') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $emailtemplates->total() }} template(s)</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="emailtemplate">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>TEMPLATE</th>
								<th>TYPE</th>
								<th>SUBJECT</th>
								<th>STATUS</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($emailtemplates as $emailtemplate)
							<tr>
								<td>{{ $emailtemplates->firstItem() + $loop->index }}</td>
								<td>{{ $emailtemplate->templatename }}</td>
								<td>{{ $emailtemplate->typeLabel() }} @unless ($emailtemplate->isSent()) <span class="badge badge-light" title="No code sends this type">not sent</span> @endunless</td>
								<td>{{ $emailtemplate->subject }}</td>
								<td>@if ((int) $emailtemplate->status === \App\Models\EmailTemplate::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td>{{ $emailtemplate->updated_at ? $emailtemplate->updated_at->format('d M Y h:i A') : '' }}</td>
								<td align="center">
								@if (in_array('12_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus({{ $emailtemplate->id }}, {{ (int) $emailtemplate->status }})">
									@if ((int) $emailtemplate->status === 1) <i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else <i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a>
								@endif
								@if (in_array('12_Edit', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="{{ url('/admin/emailtemplate/'.$emailtemplate->id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if (in_array('12_Delete', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $emailtemplate->id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($emailtemplates->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($emailtemplates->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $emailtemplates->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($emailtemplates->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $emailtemplates->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($emailtemplates->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $emailtemplates->lastPage()) as $i)
									@if($i >= $emailtemplates->currentPage() - 2 && $i <= $emailtemplates->currentPage() + 2)
										@if ($i == $emailtemplates->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $emailtemplates->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($emailtemplates->currentPage() < $emailtemplates->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($emailtemplates->currentPage() < $emailtemplates->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $emailtemplates->appends($_GET)->url($emailtemplates->lastPage()) }}">{{ $emailtemplates->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($emailtemplates->hasMorePages())
									<li><a href="{{ $emailtemplates->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
	if (confirm('Are you sure you want to delete this email template? Its email is no longer sent.')) {
		adminPost("{{ url('/admin/emailtemplate') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to '+statustext+' this email template? In-Active: its email is not sent.')) {
		adminPost("{{ url('/admin/emailtemplate') }}/"+id+"/"+status+"/updatestatus");
	}
}
</script>
