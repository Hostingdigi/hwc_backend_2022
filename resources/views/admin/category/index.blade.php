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
                            <h2 class="content-header-title float-left mb-0">Manage Category</h2>
                        </div>
						@if(in_array('18_Add', $moduleaccess) || $adminrole == 0)
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/category/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="category"><span>
                            <i class="feather icon-plus"></i> Add New</span></a> </div>
							<div class="dt-buttons btn-group"><a href="{{ url('admin/category/shipping-charges?from=category') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="categories"><span>
							<i class="feather icon-settings"></i> Shipping Charges</span></a> </div>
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

				<form method="get" action="{{ url('/admin/category') }}" class="row mb-0">
					<div class="col-md-3 mb-1">
						<select name="Types" class="form-control">
							<option value="">All categories</option>
							@foreach ($tree as $id => $row)
								@continue($row['depth'] >= \App\Models\Category::MAX_DEPTH)
								<option value="{{ $id }}" @selected($Types === (string) $id)>{!! str_repeat('&nbsp;&nbsp;&nbsp;', $row['depth'] - 1) !!}{{ $row['depth'] > 1 ? '>> ' : '' }}{{ $row['category']->EnName }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-1 mb-1 pr-0">
						<select name="Nametype" class="form-control">
							<option value="">Like</option>
							<option value="1" @selected($Nametype === '1')>Exact</option>
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<input type="text" name="EnName" class="form-control" placeholder="Search name or page URL" value="{{ $EnName }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="TypeStatus" class="form-control">
							<option value="">All statuses</option>
							@foreach (\App\Models\Category::STATUSES as $value => $label)
								<option value="{{ $value }}" @selected($TypeStatus === (string) $value)>{{ $label }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-1 mb-1 pr-0">
						<select name="offerCategory" class="form-control" title="Offer category">
							<option value="">Offer?</option>
							<option value="1" @selected($offerCategory === '1')>Offer</option>
							<option value="0" @selected($offerCategory === '0')>Not offer</option>
						</select>
					</div>
					<div class="col-md-2 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($EnName !== '' || $Types !== '' || $TypeStatus !== '' || $offerCategory !== '')
							<a href="{{ url('/admin/category') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $categories->total() }} category(ies), in menu order. A category with sub-categories or products cannot be deleted.</p>

				@php
					$canBulk = in_array('18_Bulk Action', $moduleaccess) || $adminrole == 0;
				@endphp
				<form class="form form-horizontal" name="type_frm" id="type_frm" method="post" action="{{ url('/admin/category/bulkupdate') }}">
				@csrf
                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="category">
						<thead>
							<tr style="background:#CCC;">
								@if ($canBulk)<th><input type="checkbox" id="selectAll" title="Select all"></th>@endif
								<th>S.NO</th>
								<th>CATEGORY</th>
								<th>PAGE URL</th>
								<th>PRODUCTS</th>
								<th>SUB-CATEGORIES</th>
								<th>DISPLAY ORDER</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($categories as $row)
							@php
								$category = $row['category'];
								$counts = $productCounts[$category->TypeId] ?? null;
							@endphp
							<tr>
								@if ($canBulk)<td><input type="checkbox" value="{{ $category->TypeId }}" name="typeids[]" class="rowCheck"></td>@endif
								<td>{{ $categories->firstItem() + $loop->index }}</td>
								<td>
									<span style="padding-left:{{ ($row['depth'] - 1) * 20 }}px;">@if ($row['depth'] > 1)&raquo; @endif<strong>{{ $category->EnName }}</strong></span>
									@if ($category->offerCategory == 1) <span class="badge badge-info">Offer</span> @endif
									@if ($row['depth'] > 1)<br><small class="text-muted" style="padding-left:{{ ($row['depth'] - 1) * 20 }}px;">{{ \Illuminate\Support\Str::beforeLast($row['path'], ' > ') }}</small>@endif
								</td>
								<td>@if ($category->UniqueKey !== null && $category->UniqueKey !== '')<a href="{{ url('/category/'.rawurlencode(strtolower($category->UniqueKey))) }}" target="_blank" rel="noopener">{{ $category->UniqueKey }}</a>@endif</td>
								<td>{{ $counts ? (int) $counts->active . ' / ' . (int) $counts->total : 0 }}</td>
								<td>{{ $childCounts[$category->TypeId] ?? 0 }}</td>
								<td><input type="number" min="0" max="99999" name="DisplayOrder{{ $category->TypeId }}" class="form-control DisplayOrder" style="width:90px;" value="{{ $category->DisplayOrder }}" @unless ($canBulk) readonly @endunless></td>
								<td>{{ \App\Models\Category::STATUSES[(int) $category->TypeStatus] ?? '' }}</td>
								<td align="center" style="white-space:nowrap;">
								@if (in_array('18_Status', $moduleaccess) || $adminrole == 0)
									<a href="javascript:void(0);" title="{{ $category->TypeStatus == 1 ? 'Deactivate' : 'Activate' }}" onclick="chkupdatestatus({{ $category->TypeId }}, {{ (int) $category->TypeStatus }})">@if ($category->TypeStatus == 1)<i class="fa fa-eye fa-lg" aria-hidden="true"></i>@else<i class="fa fa-eye-slash fa-lg" aria-hidden="true"></i>@endif</a>&nbsp;&nbsp;|&nbsp;&nbsp;
								@endif
								@if (in_array('18_Edit', $moduleaccess) || $adminrole == 0)
									<a href="{{ url('/admin/category/'.$category->TypeId.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
								@endif
								@if ((in_array('18_Delete', $moduleaccess) || $adminrole == 0) && !$counts && empty($childCounts[$category->TypeId]))
									&nbsp;&nbsp;|&nbsp;&nbsp;<a href="javascript:void(0);" title="Delete" onclick="chkdelete({{ $category->TypeId }})"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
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
						@if ($categories->hasPages())
							<ul class="pagination pagination">
								{{-- Previous Page Link --}}
								@if ($categories->onFirstPage())
									<li class="disabled"><span>«</span></li>
								@else
									<li><a href="{{ $categories->appends($_GET)->previousPageUrl() }}" rel="prev">«</a></li>
								@endif

								@if($categories->currentPage() > 3)
									<li class="hidden-xs"><a href="{{ $categories->appends($_GET)->url(1) }}">1</a></li>
								@endif
								@if($categories->currentPage() > 4)
									<li><span>...</span></li>
								@endif
								@foreach(range(1, $categories->lastPage()) as $i)
									@if($i >= $categories->currentPage() - 2 && $i <= $categories->currentPage() + 2)
										@if ($i == $categories->currentPage())
											<li class="active"><span>{{ $i }}</span></li>
										@else
											<li><a href="{{ $categories->appends($_GET)->url($i) }}">{{ $i }}</a></li>
										@endif
									@endif
								@endforeach
								@if($categories->currentPage() < $categories->lastPage() - 3)
									<li><span>...</span></li>
								@endif
								@if($categories->currentPage() < $categories->lastPage() - 2)
									<li class="hidden-xs"><a href="{{ $categories->appends($_GET)->url($categories->lastPage()) }}">{{ $categories->lastPage() }}</a></li>
								@endif

								{{-- Next Page Link --}}
								@if ($categories->hasMorePages())
									<li><a href="{{ $categories->appends($_GET)->nextPageUrl() }}" rel="next">»</a></li>
								@else
									<li class="disabled"><span>»</span></li>
								@endif
							</ul>
						@endif
					</div>
					@if ($canBulk)
					<div class="col-md-2" style="text-align:right;">
						<select name="bulk_action" id="bulk_action" class="form-control" onchange="bulk_update_item(this)">
							<option value="">Bulk action</option>
							<option value="delete">Delete</option>
							<option value="status_active">Mark as Active</option>
							<option value="status_inactive">Mark as Inactive</option>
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
	if (confirm('Are you sure you want to delete this category?')) {
		adminPost("{{ url('/admin/category') }}/"+id+"/destroy");
	}
}
function chkupdatestatus(id, status) {
	if (confirm('Are you sure you want to ' + (status == 1 ? 'deactivate' : 'activate') + ' this category?')) {
		adminPost("{{ url('/admin/category') }}/"+id+"/"+status+"/updatestatus");
	}
}
$('#selectAll').on('change', function () { $('.rowCheck').prop('checked', this.checked); });
// Editing an order ticks its row, so "Update Display Order" includes it
$('.DisplayOrder').on('input', function () { $(this).closest('tr').find('.rowCheck').prop('checked', true); });
function bulk_update_item(select) {
	if (!select.value) return;
	if ($('.rowCheck:checked').length === 0) {
		alert('Select records to continue.');
		select.value = '';
		return;
	}
	if (confirm('Do you want to continue?')) {
		document.type_frm.submit();
	} else {
		select.value = '';
	}
}
</script>
