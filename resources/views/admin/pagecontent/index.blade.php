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
                            <h2 class="content-header-title float-left mb-0">Manage Page Content</h2>
                        </div>
						@if(in_array('7_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/static_pages/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="static_pages"><span>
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

				<form method="get" action="{{ url('/admin/static_pages') }}" class="row mb-0">
					<div class="col-md-3 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search title or page URL" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="menu_type" class="form-control">
							<option value="">All menu types</option>
							@foreach (\App\Models\PageContent::MENU_TYPES as $value => $label)
								<option value="{{ $value }}" @selected($menuType === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="parent" class="form-control">
							<option value="">All menu levels</option>
							<option value="top" @selected($parent === 'top')>Top Level</option>
							@foreach ($parents as $parentId => $parentTitle)
								<option value="{{ $parentId }}" @selected($parent === (string) $parentId)>{{ $parentTitle }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\PageContent::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $menuType !== '' || $parent !== '' || $status !== '')
							<a href="{{ url('/admin/static_pages') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $pagecontents->total() }} page(s)</p>

				@php
					$canBulk = in_array('7_Bulk Action', $moduleaccess) || $adminrole == 0;
				@endphp
				<form class="form form-horizontal" name="type_frm" id="type_frm" method="post" action="{{ url('/admin/static_pages/bulkupdate') }}">
				@csrf
                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="static_pages">
						<thead>
							<tr style="background:#CCC;">
								@if ($canBulk)<th width="30"><input type="checkbox" id="check_all" title="Select all"></th>@endif
								<th>S.NO</th>
								<th>TITLE</th>
								<th>MENU TYPE</th>
								<th>MENU LEVEL</th>
								<th width="150">DISPLAY ORDER</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($pagecontents as $pagecontent)
							@php
								$canDelete = !$pagecontent->isSystem() && (int) ($childCounts[$pagecontent->Id] ?? 0) === 0;
							@endphp
							<tr>
								@if ($canBulk)<td><input type="checkbox" value="{{ $pagecontent->Id }}" name="pagecontentids[]" class="row_check"></td>@endif
								<td>{{ $pagecontents->firstItem() + $loop->index }}</td>
								<td>
									{{ $pagecontent->EnTitle }}
									@if ($pagecontent->isSystem()) <span class="badge badge-info" title="Used by the site: cannot be deleted">System</span> @endif
									<br><a href="{{ url($pagecontent->UniqueKey) }}" target="_blank" rel="noopener" class="text-muted small">/{{ $pagecontent->UniqueKey }}</a>
								</td>
								<td>{{ $pagecontent->menuTypeLabel() }}</td>
								<td>{{ $pagecontent->parent_id ? ($parentTitles[$pagecontent->parent_id] ?? '-') : 'Top Level' }}</td>
								<td><input type="number" min="0" max="99999" name="display_order{{ $pagecontent->Id }}" id="display_order{{ $pagecontent->Id }}" class="form-control col-md-8 display_order" value="{{ $pagecontent->display_order }}" @unless ($canBulk) readonly @endunless></td>
								<td>@if ((int) $pagecontent->display_status === \App\Models\PageContent::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td align="center">
								@if (in_array('7_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus({{ $pagecontent->Id }}, {{ (int) $pagecontent->display_status }})">
									@if ((int) $pagecontent->display_status === 1) <i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else <i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a>
								@endif
								@if (in_array('7_Edit', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="{{ url('/admin/static_pages/'.$pagecontent->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('7_Delete', $moduleaccess) || $adminrole == 0) && $canDelete)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $pagecontent->Id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="{{ $canBulk ? 8 : 7 }}" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
                </div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($pagecontents->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($pagecontents->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $pagecontents->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($pagecontents->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $pagecontents->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($pagecontents->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $pagecontents->lastPage()) as $i)
									@if($i >= $pagecontents->currentPage() - 2 && $i <= $pagecontents->currentPage() + 2)
										@if ($i == $pagecontents->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $pagecontents->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($pagecontents->currentPage() < $pagecontents->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($pagecontents->currentPage() < $pagecontents->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $pagecontents->appends($_GET)->url($pagecontents->lastPage()) }}">{{ $pagecontents->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($pagecontents->hasMorePages())
									<li><a href="{{ $pagecontents->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
								@else
									<li class="disabled"><span>»</span></li>
								@endif
							</ul>
						@endif
					</div>
					@if ($canBulk)
					<div class="col-md-2" style="float:right; text-align:right; margin-bottom:20px;">
						<select name="bulk_action" id="bulk_action" class="form-control" onchange="bulk_update_item(this)">
							<option value="">Select Bulk Action</option>
							@if (in_array('7_Delete', $moduleaccess) || $adminrole == 0)<option value="delete">Delete</option>@endif
							<option value="update_disporder">Update Display Order</option>
						</select>
					</div>
					@endif
				</div>
				</form>

            </section>
            </div>
        </div>
</div>
<div class="sidenav-overlay"></div>
<div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id) {
	if (confirm('Are you sure you want to delete this page? It is removed from the menus and its URL shows the "page not found" page.')) {
		adminPost("{{ url('/admin/static_pages') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to '+statustext+' this page?')) {
		adminPost("{{ url('/admin/static_pages') }}/"+id+"/"+status+"/updatestatus");
	}
}
$('#check_all').on('change', function () {
	$('.row_check').prop('checked', this.checked);
});
// Changing a display order ticks its row, so "Update Display Order" saves it
$('.display_order').on('input', function () {
	$(this).closest('tr').find('.row_check').prop('checked', true);
});
function bulk_update_item(select) {
	if (select.value === '') return;
	if ($('.row_check:checked').length === 0) {
		alert('Select records to continue !!');
		select.value = '';
		return;
	}
	if (confirm('Do you want to continue? (OK = Yes   Cancel = No)')) {
		document.getElementById('type_frm').submit();
	} else {
		select.value = '';
	}
}
</script>
