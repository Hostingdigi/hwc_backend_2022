@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
	<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:90%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Brands</h2>
                        </div>
						@if ($rights['add'])
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/brands/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="brands"><span>
                            <i class="feather icon-plus"></i> Add New</span></a> </div>
						</div>
						@endif
                    </div>
                </div>
            </div>
			<div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@foreach (['success' => 'success', 'error' => 'danger'] as $key => $class)
					@if (session($key))
						<div class="alert alert-{{ $class }} alert-dismissible fade show" role="alert">
							<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
							<p class="mb-0">{{ session($key) }}</p>
						</div>
					@endif
				@endforeach
				@if ($duplicateKeys)
					<div class="alert alert-warning"><p class="mb-0">These page URLs are used by more than one brand, so /brand/… opens only one of them: <strong>{{ implode(', ', $duplicateKeys) }}</strong>. Change the URL of the brand that should not be opened, or delete it.</p></div>
				@endif

				@php
					$yesNo = ['' => 'All', '1' => 'Yes', '0' => 'No'];
					$selects = [
						'PopularBrand' => ['Popular brand', $yesNo],
						'dis_type' => ['Group price', $yesNo],
						'exclude_global_dis' => ['Global discount', ['' => 'All', '0' => 'Included', '1' => 'Excluded']],
						'BrandStatus' => ['Status', ['' => 'All', '1' => 'Active', '0' => 'In-Active']],
					];
				@endphp
				<form method="get" action="{{ url('/admin/brands') }}" class="row mb-0">
					<div class="col-md-2 mb-1">
						<select name="Nametype" class="form-control">
							<option value="2" @selected($filters['Nametype'] !== '1')>Contains</option>
							<option value="1" @selected($filters['Nametype'] === '1')>Equals</option>
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<input type="text" name="EnName" class="form-control" placeholder="Brand name or page URL" value="{{ $filters['EnName'] }}">
					</div>
					@foreach ($selects as $name => [$label, $choices])
						<div class="col-md-2 mb-1">
							<select name="{{ $name }}" class="form-control" title="{{ $label }}">
								@foreach ($choices as $value => $text)
									<option value="{{ $value }}" @selected($filters[$name] === (string) $value)>{{ $label }}: {{ $text }}</option>
								@endforeach
							</select>
						</div>
					@endforeach
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if (collect($filters)->except('Nametype')->filter(fn ($v) => $v !== '')->isNotEmpty())
							<a href="{{ url('/admin/brands') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $brands->total() }} brand(s). General Members price: a percentage up or off the product price for General Members, and for guests when "Group price" is on.</p>

				<form name="brand_frm" id="brand_frm" method="post" action="{{ url('/admin/brands/bulkupdate') }}">
					@csrf
					<div class="table-responsive">
						<table class="table table-striped table-bordered" id="brands">
							<thead>
								<tr style="background:#CCC;">
									<th><input type="checkbox" id="checkAll" title="Select all"></th>
									<th>S.NO</th>
									<th>LOGO</th>
									<th>BRAND</th>
									<th>PRODUCTS</th>
									<th>POPULAR</th>
									<th>GROUP PRICE</th>
									<th>GLOBAL DISCOUNT</th>
									<th style="min-width:190px;">GENERAL MEMBERS PRICE</th>
									<th>DISPLAY ORDER</th>
									<th>STATUS</th>
									<th>ACTIONS</th>
								</tr>
							</thead>
							<tbody>
								@forelse ($brands as $brand)
									@php($general = $generalPrices[$brand->BrandId] ?? null)
									<tr>
										<td><input type="checkbox" value="{{ $brand->BrandId }}" name="brandids[]" class="rowCheck"></td>
										<td>{{ $brands->firstItem() + $loop->index }}</td>
										<td>@if ($brand->Image)<img src="{{ \App\Models\Brand::imageUrl($brand->Image) }}" alt="" style="max-height:30px; max-width:80px;">@endif</td>
										<td>
											{{ $brand->EnName }}
											<br><a href="{{ url('/brand/'.rawurlencode((string) $brand->UniqueKey)) }}" target="_blank"><small>/brand/{{ $brand->UniqueKey }}</small></a>
											@if (in_array(mb_strtolower((string) $brand->UniqueKey), $duplicateKeys, true)) <span class="badge badge-warning">URL used twice</span>@endif
										</td>
										<td>{{ number_format((int) ($productCounts[$brand->BrandId] ?? 0)) }}</td>
										<td>{{ $brand->PopularBrand == 1 ? 'Yes' : 'No' }}</td>
										<td>{{ $brand->dis_type == 1 ? 'Yes' : 'No' }}</td>
										<td>{{ $brand->exclude_global_dis == 1 ? 'Excluded' : 'Included' }}</td>
										<td>
											@if ($general)<small class="d-block mb-25">Now: {{ \App\Models\BrandPrice::TYPES[(int) $general->type] ?? '' }} {{ rtrim(rtrim(number_format((float) $general->Price, 2), '0'), '.') }}%</small>@endif
											<div class="d-flex">
												<select name="type[{{ $brand->BrandId }}]" class="form-control form-control-sm mr-25" style="width:95px;">
													<option value=""></option>
													@foreach (\App\Models\BrandPrice::TYPES as $value => $label)
														<option value="{{ $value }}">{{ $label }}</option>
													@endforeach
												</select>
												<input type="number" step="0.01" min="0" name="Price[{{ $brand->BrandId }}]" class="form-control form-control-sm" style="width:80px;" placeholder="%">
											</div>
										</td>
										<td><input type="number" min="0" max="99999" name="DisplayOrder[{{ $brand->BrandId }}]" class="form-control form-control-sm" style="width:80px;" value="{{ $brand->DisplayOrder }}"></td>
										<td>{{ \App\Models\Brand::STATUSES[(int) $brand->BrandStatus] ?? $brand->BrandStatus }}</td>
										<td style="white-space:nowrap;">
											@if ($rights['status'])
												<a href="javascript:void(0);" onclick="chkupdatestatus({{ $brand->BrandId }}, {{ (int) $brand->BrandStatus }})" title="{{ (int) $brand->BrandStatus === 1 ? 'De-Activate' : 'Activate' }}">
													<i class="fa {{ (int) $brand->BrandStatus === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i></a> &nbsp;
											@endif
											@if ($rights['edit'])
												<a href="{{ url('/admin/brands/'.$brand->BrandId.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a> &nbsp;
											@endif
											@if ($rights['delete'])
												<a href="javascript:void(0);" onclick="chkdelete({{ $brand->BrandId }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a> &nbsp;
											@endif
											@if ($rights['edit'])
												<br><a href="{{ url('/admin/brands/'.$brand->BrandId.'/groupprice') }}">Group Price</a>
											@endif
										</td>
									</tr>
								@empty
									<tr><td colspan="12" class="text-center">No brands found.</td></tr>
								@endforelse
							</tbody>
						</table>
					</div>

					<div class="row" style="padding:10px 0;">
						<div class="col-md-8">
							@if ($brands->hasPages())
								<ul class="pagination pagination">
									@if ($brands->onFirstPage())
										<li class="disabled"><span>«</span></li>
									@else
										<li><a href="{{ $brands->previousPageUrl() }}" rel="prev">«</a></li>
									@endif
									@if ($brands->currentPage() > 3)
										<li class="hidden-xs"><a href="{{ $brands->url(1) }}">1</a></li>
									@endif
									@if ($brands->currentPage() > 4)
										<li><span>...</span></li>
									@endif
									@foreach (range(1, $brands->lastPage()) as $i)
										@if ($i >= $brands->currentPage() - 2 && $i <= $brands->currentPage() + 2)
											@if ($i == $brands->currentPage())
												<li class="active"><span>{{ $i }}</span></li>
											@else
												<li><a href="{{ $brands->url($i) }}">{{ $i }}</a></li>
											@endif
										@endif
									@endforeach
									@if ($brands->currentPage() < $brands->lastPage() - 3)
										<li><span>...</span></li>
									@endif
									@if ($brands->currentPage() < $brands->lastPage() - 2)
										<li class="hidden-xs"><a href="{{ $brands->url($brands->lastPage()) }}">{{ $brands->lastPage() }}</a></li>
									@endif
									@if ($brands->hasMorePages())
										<li><a href="{{ $brands->nextPageUrl() }}" rel="next">»</a></li>
									@else
										<li class="disabled"><span>»</span></li>
									@endif
								</ul>
							@endif
						</div>
						@if ($rights['bulk'] || $rights['status'] || $rights['delete'] || $rights['edit'])
						<div class="col-md-4">
							<select name="bulk_action" id="bulk_action" class="form-control" onchange="bulkUpdate(this)">
								<option value="">Bulk action for the selected brands</option>
								@if ($rights['delete'])<option value="delete">Delete</option>@endif
								@if ($rights['status'])
									<option value="status_active">Mark as Active</option>
									<option value="status_inactive">Mark as In-Active</option>
								@endif
								@if ($rights['bulk'])
									<option value="assign_promo">Group price: on</option>
									<option value="remove_promo">Group price: off</option>
									<option value="assign_papular">Mark as Popular Brand</option>
									<option value="remove_papular">Remove from Popular Brand</option>
									<option value="exclude_discount">Exclude Global Discount</option>
									<option value="include_discount">Include Global Discount</option>
									<option value="update_disporder">Update Display Order</option>
								@endif
								@if ($rights['edit'])<option value="update_group_price">Update General Members Price</option>@endif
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
$('#checkAll').on('change', function () { $('.rowCheck').prop('checked', this.checked); });

function bulkUpdate(select) {
	if (!select.value) return;
	if (!$('.rowCheck:checked').length) {
		alert('Select the brands first.');
		select.value = '';
		return;
	}
	var text = select.options[select.selectedIndex].text;
	if (confirm(text + ' for ' + $('.rowCheck:checked').length + ' brand(s)?')) {
		document.getElementById('brand_frm').submit();
	} else {
		select.value = '';
	}
}

function chkdelete(id) {
	if (confirm('Are you sure you want to delete this brand?')) {
		adminPost("{{ url('/admin/brands') }}/" + id + "/destroy");
	}
}

function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this brand?')) {
		adminPost("{{ url('/admin/brands') }}/" + id + "/" + status + "/updatestatus");
	}
}
</script>
