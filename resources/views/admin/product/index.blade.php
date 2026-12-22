@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')

<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:100%; margin:0 auto;">
            <div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Products</h2>
                        </div>
						@if ($rights['add'])
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/products/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="products"><span>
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
					<div class="alert alert-warning"><p class="mb-0">These page URLs are used by more than one product, so /prod/… opens only one of them: <strong>{{ implode(', ', $duplicateKeys) }}</strong>. Change the URL of one of them.</p></div>
				@endif

				@php
					$yesNo = ['' => 'All', '1' => 'Yes', '0' => 'No'];
				@endphp
				<form name="product_filter_frm" action="{{ url('/admin/products') }}" method="GET">
					<div class="row">
						<div class="col-md-2 mb-1">
							<select class="form-control" name="Nametype" title="Name match">
								<option value="2" @selected($filters['Nametype'] !== '1')>Name contains</option>
								<option value="1" @selected($filters['Nametype'] === '1')>Name equals</option>
							</select>
						</div>
						<div class="col-md-3 mb-1">
							<input type="text" class="form-control" name="EnName" placeholder="Product name" value="{{ $filters['EnName'] }}">
						</div>
						<div class="col-md-2 mb-1">
							<input type="text" class="form-control" name="productcode" placeholder="Product code" value="{{ $filters['productcode'] }}">
						</div>
						<div class="col-md-2 mb-1">
							<input type="text" class="form-control" name="barcode" placeholder="Barcode (product or option)" value="{{ $filters['barcode'] }}">
						</div>
						<div class="col-md-3 mb-1">
							<select name="Types" class="form-control" title="Category (with its sub-categories)">
								<option value="">All categories</option>
								@foreach ($tree as $id => $row)
									<option value="{{ $id }}" @selected($filters['Types'] === (string) $id)>{{ str_repeat('— ', $row['depth'] - 1) }}{{ $row['category']->EnName }}@if ((int) $row['category']->TypeStatus !== 1) (In-Active)@endif</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-3 mb-1">
							<select name="Brand" class="form-control">
								<option value="">All brands</option>
								@foreach ($brands as $brand)
									<option value="{{ $brand->BrandId }}" @selected($filters['Brand'] === (string) $brand->BrandId)>{{ $brand->EnName }}@if ((int) $brand->BrandStatus !== 1) (In-Active)@endif</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-2 mb-1">
							<select class="form-control" name="Qtytype" title="Quantity match">
								<option value="1" @selected($filters['Qtytype'] === '1')>Quantity equals</option>
								<option value="2" @selected($filters['Qtytype'] !== '1')>Quantity up to</option>
							</select>
						</div>
						<div class="col-md-1 mb-1">
							<input type="number" min="0" class="form-control" name="Qty" placeholder="Qty" value="{{ $filters['Qty'] }}">
						</div>
						<div class="col-md-2 mb-1">
							<select class="form-control" name="status">
								<option value="" @selected($filters['status'] === '')>All statuses</option>
								<option value="1" @selected($filters['status'] === '1')>Active</option>
								<option value="0" @selected($filters['status'] === '0')>In-Active</option>
							</select>
						</div>
						<div class="col-md-2 mb-1">
							<select class="form-control" name="IsPromotion" title="Promo product">
								@foreach ($yesNo as $value => $label)
									<option value="{{ $value }}" @selected($filters['IsPromotion'] === (string) $value)>Promo: {{ $label }}</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-2 mb-1">
							<select class="form-control" name="IsNewarrival" title="New arrival">
								@foreach ($yesNo as $value => $label)
									<option value="{{ $value }}" @selected($filters['IsNewarrival'] === (string) $value)>New arrival: {{ $label }}</option>
								@endforeach
							</select>
						</div>
						<div class="col-md-2 mb-1">
							<select class="form-control" name="sortcolumn">
								<option value="" @selected($filters['sortcolumn'] === '')>Sort: newest first</option>
								<option value="1" @selected($filters['sortcolumn'] === '1')>Sort: brand</option>
								<option value="2" @selected($filters['sortcolumn'] === '2')>Sort: category</option>
								<option value="3" @selected($filters['sortcolumn'] === '3')>Sort: name A-Z</option>
								<option value="4" @selected($filters['sortcolumn'] === '4')>Sort: name Z-A</option>
							</select>
						</div>
						<div class="col-md-3 mb-1">
							<button type="submit" class="btn btn-primary mr-1">Search</button>
							<a href="{{ url('/admin/clearproductsearch') }}" class="btn btn-outline-warning">Clear</a>
						</div>
					</div>
				</form>

				<div class="row mt-1 mb-1">
					<div class="col-md-6">
						<strong>{{ $products->total() }}</strong> product(s)
					</div>
					<div class="col-md-6 text-right">
						@if ($rights['export'])
							<a href="{{ url('/admin/exportproducts') . '?' . http_build_query($filters) }}" class="btn btn-primary" target="_blank">Export CSV</a>
						@endif
					</div>
				</div>

				<form class="form form-horizontal" name="type_frm" id="type_frm" method="post" action="{{ url('/admin/products/bulkupdate') }}">
					@csrf
                <div class="table-responsive">
                        <table class="table table-striped table-bordered" id="products">
                            <thead>
                                <tr style="background:#CCC;">
                                    <th><input type="checkbox" id="checkAll" title="Select all"></th>
                                    <th>S.NO</th>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Brand</th>
                                    <th>Promo / New</th>
                                    <th>Price ($)</th>
                                    <th>Quantity</th>
                                    <th>Weight (kg)</th>
                                    <th>Box Size</th>
                                    <th>Cust Qty / Day</th>
                                    <th>Display Order</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                               @forelse ($products as $product)
                                    <tr @if ((int) $product->ProdStatus !== 1) style="opacity:.65" @endif>
                                        <td><input type="checkbox" class="rowCheck" value="{{ $product->Id }}" name="productids[]"></td>
                                        <td>{{ $products->firstItem() + $loop->index }}</td>
										<td>
											{{ $product->EnName }}
											<br><small class="text-muted">#{{ $product->Id }} · {{ $product->ProdCode }}@if ($product->barcode !== null && $product->barcode !== '') · <span title="Barcode">{{ $product->barcode }}</span>@endif</small>
											@if ((int) $product->ProdStatus !== 1)<br><span class="badge badge-secondary">In-Active</span>@endif
										</td>
										<td>{{ $tree[$product->Types]['path'] ?? '' }}</td>
										<td>{{ $brandNames[$product->Brand] ?? '' }}</td>
										<td>{{ $product->IsPromotion == 1 ? 'Promo' : '' }}{{ $product->IsPromotion == 1 && $product->IsNewarrival == 1 ? ' / ' : '' }}{{ $product->IsNewarrival == 1 ? 'New' : '' }}</td>
										<td><input type="text" name="Price{{ $product->Id }}" value="{{ $product->Price }}" class="form-control" style="width:80px;"></td>
										<td><input type="text" name="Qty{{ $product->Id }}" value="{{ $product->Quantity }}" class="form-control" style="width:65px;"></td>
										<td><input type="text" name="Weight{{ $product->Id }}" value="{{ $product->Weight }}" class="form-control" style="width:65px;"></td>
										<td><input type="text" name="ShippingBox{{ $product->Id }}" value="{{ $product->ShippingBox }}" class="form-control" style="width:55px;"></td>
										<td><input type="text" name="cust_qty{{ $product->Id }}" value="{{ $product->cust_qty_per_day }}" class="form-control" style="width:55px;"></td>
										<td><input type="text" name="dorder{{ $product->Id }}" value="{{ $product->DisplayOrder }}" class="form-control" style="width:65px;"></td>
										<td style="white-space:nowrap;">
										@if ($rights['status'])
											<a href="javascript:void(0);" onclick="chkupdatestatus({{ $product->Id }}, {{ (int) $product->ProdStatus }})" title="{{ (int) $product->ProdStatus === 1 ? 'De-Activate' : 'Activate' }}"><i class="fa {{ (int) $product->ProdStatus === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;
										@endif
										@if ($rights['edit'])
											<a href="{{ url('/admin/products/'.$product->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;
										@endif
										@if ($rights['delete'])
											<a href="javascript:void(0);" onclick="chkdelete({{ $product->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
										@endif
										<br>
										@if ($rights['quantity'])
											<a href="{{ url('/admin/products/'.$product->Id.'/quantity') }}">Quantity</a>&nbsp;|
										@endif
										@if ($rights['groupprice'])
											<a href="{{ url('/admin/products/'.$product->Id.'/groupprice') }}">Group Price</a>&nbsp;|
										@endif
										@if ($rights['options'])
											<a href="{{ url('/admin/products/'.$product->Id.'/productoptions') }}">Options</a>&nbsp;|
										@endif
										@if ($rights['images'])
											<a href="{{ url('/admin/products/'.$product->Id.'/gallery') }}">Images</a>
										@endif
									</td>
                                    </tr>
							   @empty
								<tr><td colspan="13" align="center">No Records Found</td></tr>
							   @endforelse
                            </tbody>
                            </table>
							<div class="row" style="padding:10px 0;">
								<div class="col-md-9">
									@if ($products->hasPages())
										<ul class="pagination pagination">
											@if ($products->onFirstPage())
												<li class="disabled"><span>«</span></li>
											@else
												<li><a href="{{ $products->previousPageUrl() }}" rel="prev">«</a></li>
											@endif
											@if ($products->currentPage() > 3)
												<li class="hidden-xs"><a href="{{ $products->url(1) }}">1</a></li>
											@endif
											@if ($products->currentPage() > 4)
												<li><span>...</span></li>
											@endif
											@foreach (range(max(1, $products->currentPage() - 2), min($products->lastPage(), $products->currentPage() + 2)) as $i)
												@if ($i == $products->currentPage())
													<li class="active"><span>{{ $i }}</span></li>
												@else
													<li><a href="{{ $products->url($i) }}">{{ $i }}</a></li>
												@endif
											@endforeach
											@if ($products->currentPage() < $products->lastPage() - 3)
												<li><span>...</span></li>
											@endif
											@if ($products->currentPage() < $products->lastPage() - 2)
												<li class="hidden-xs"><a href="{{ $products->url($products->lastPage()) }}">{{ $products->lastPage() }}</a></li>
											@endif
											@if ($products->hasMorePages())
												<li><a href="{{ $products->nextPageUrl() }}" rel="next">»</a></li>
											@else
												<li class="disabled"><span>»</span></li>
											@endif
										</ul>
									@endif
								</div>

								@if ($rights['bulk'] || $rights['status'] || $rights['delete'])
								<div class="col-md-3" style="text-align:right;">
									<select name="bulk_action" id="bulk_action" class="form-control" onchange="bulkUpdate(this)">
										<option value="">Bulk action for the selected products</option>
										@if ($rights['delete'])<option value="delete">Delete</option>@endif
										@if ($rights['status'])
											<option value="status_active">Mark as Active</option>
											<option value="status_inactive">Mark as In-Active</option>
										@endif
										@if ($rights['bulk'])
											<option value="assign_promo">Mark as Promo</option>
											<option value="remove_promo">Remove from Promo</option>
											<option value="assign_new">Mark as New Arrival</option>
											<option value="remove_new">Remove from New Arrival</option>
											<option value="update_price">Update Price</option>
											<option value="update_weight">Update Weight</option>
											<option value="update_qty">Update Quantity</option>
											<option value="update_boxsize">Update Box Size</option>
											<option value="update_custqty">Update Customer Purchase Quantity</option>
											<option value="update_disporder">Update Display Order</option>
										@endif
									</select>
									<small class="text-muted">"Update …" saves the value typed in each selected row.</small>
								</div>
								@endif
							</div>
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
		alert('Select the products first.');
		select.value = '';
		return;
	}
	var text = select.options[select.selectedIndex].text;
	if (confirm(text + ' for ' + $('.rowCheck:checked').length + ' product(s)?')) {
		document.getElementById('type_frm').submit();
	} else {
		select.value = '';
	}
}

function chkdelete(id) {
	if (confirm('Are you sure you want to delete this product?')) {
		adminPost("{{ url('/admin/products') }}/" + id + "/destroy");
	}
}

function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this product?')) {
		adminPost("{{ url('/admin/products') }}/" + id + "/" + status + "/updatestatus");
	}
}
</script>
