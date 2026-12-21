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
                            <h2 class="content-header-title float-left mb-0">{{ $cfg['title'] }}</h2>
                        </div>
						@if(in_array($cfg['module'].'_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url($cfg['url'].'/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="banner_master"><span>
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

				<form method="get" action="{{ url($cfg['url']) }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search title or link" value="{{ $search }}">
					</div>
					@if ($cfg['ads'])
					<div class="col-md-2 mb-1">
						<select name="page_key" class="form-control">
							<option value="">All pages</option>
							@foreach ($pages as $pageKey => $pageTitle)
								<option value="{{ $pageKey }}" @selected($page === (string) $pageKey)>{{ $pageTitle }}</option>
							@endforeach
						</select>
					</div>
					@endif
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach ($cfg['model']::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($status === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '' || $page !== '')
							<a href="{{ url($cfg['url']) }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $banners->total() }} banner(s). {{ $cfg['note'] }}</p>

				@php
					$canBulk = in_array($cfg['module'].'_Bulk Action', $moduleaccess) || $adminrole == 0;
				@endphp
				<form class="form form-horizontal" name="type_frm" id="type_frm" method="post" action="{{ url($cfg['url'].'/bulkupdate') }}">
				@csrf
                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="banner_master">
						<thead>
							<tr style="background:#CCC;">
								@if ($canBulk)<th width="30"><input type="checkbox" id="check_all" title="Select all"></th>@endif
								<th>S.NO</th>
								<th>IMAGE</th>
								<th>BANNER</th>
								@if ($cfg['ads'])<th>PAGE</th>@endif
								<th width="150">DISPLAY ORDER</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($banners as $banner)
							<tr>
								@if ($canBulk)<td><input type="checkbox" value="{{ $banner->ban_id }}" name="{{ $cfg['ids_field'] }}[]" class="row_check"></td>@endif
								<td>{{ $banners->firstItem() + $loop->index }}</td>
								<td width="220">
									@if ($cfg['ads'] && $banner->has_video)
										<span class="badge badge-primary">Video</span>
									@elseif ($banner->EnBanimage)
										<img src="{{ $cfg['model']::imageUrl($banner->EnBanimage) }}" alt="" loading="lazy" style="max-width:200px; max-height:60px;">
									@else
										<span class="text-muted">No image</span>
									@endif
									@if ($cfg['mobile_image'] && !$banner->EnBanMobileimage)<br><small class="text-warning">No mobile image</small>@endif
								</td>
								<td>
									{{ $banner->ban_name }}
									@if (in_array($banner->ban_id, $onHomePage, true)) <span class="badge badge-info">On home page</span> @endif
									@if ($banner->ban_link)<br><a href="{{ $banner->ban_link }}" target="_blank" rel="noopener" class="text-muted small">{{ \Illuminate\Support\Str::limit($banner->ban_link, 60) }}</a>@endif
								</td>
								@if ($cfg['ads'])<td>{{ $pages[$banner->PageId] ?? $banner->PageId }}</td>@endif
								<td><input type="number" min="0" max="99999" name="display_order{{ $banner->ban_id }}" class="form-control col-md-8 display_order" value="{{ $banner->display_order }}" @unless ($canBulk) readonly @endunless></td>
								<td>@if ((int) $banner->ban_status === $cfg['model']::ACTIVE) <span class="badge badge-success">Active</span> @else <span class="badge badge-secondary">In-Active</span> @endif</td>
								<td align="center">
								@if (in_array($cfg['module'].'_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="Change status" onclick="chkupdatestatus({{ $banner->ban_id }}, {{ (int) $banner->ban_status }})">
									@if ((int) $banner->ban_status === 1) <i class="fa fa-eye fa-lg" aria-hidden="true"></i> @else <i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i> @endif </a>
								@endif
								@if (in_array($cfg['module'].'_Edit', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="{{ url($cfg['url'].'/'.$banner->ban_id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if (in_array($cfg['module'].'_Delete', $moduleaccess) || $adminrole == 0)
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $banner->ban_id }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
								@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="{{ ($canBulk ? 7 : 6) + ($cfg['ads'] ? 1 : 0) }}" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
                </div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-10">
						@if ($banners->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($banners->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $banners->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($banners->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $banners->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($banners->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $banners->lastPage()) as $i)
									@if($i >= $banners->currentPage() - 2 && $i <= $banners->currentPage() + 2)
										@if ($i == $banners->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $banners->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($banners->currentPage() < $banners->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($banners->currentPage() < $banners->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $banners->appends($_GET)->url($banners->lastPage()) }}">{{ $banners->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($banners->hasMorePages())
									<li><a href="{{ $banners->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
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
							@if (in_array($cfg['module'].'_Delete', $moduleaccess) || $adminrole == 0)<option value="delete">Delete</option>@endif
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
	if (confirm('Are you sure you want to delete this banner? It is removed from the site and the app.')) {
		adminPost("{{ url($cfg['url']) }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to '+statustext+' this banner?')) {
		adminPost("{{ url($cfg['url']) }}/"+id+"/"+status+"/updatestatus");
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
