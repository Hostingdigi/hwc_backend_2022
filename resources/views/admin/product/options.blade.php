@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
@php
	$editing = $editoption->exists;
	$old = fn (string $field, $default = '') => old($field, $editing ? $editoption->$field : $default);
@endphp
<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:80%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Product Options</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/products') }}" class="btn " tabindex="0" aria-controls="products"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
						</div>
                    </div>
                </div>
            </div>
            <div class="content-body">
            <section id="basic-horizontal-layouts">
				@foreach (['success' => 'success', 'error' => 'danger'] as $key => $class)
					@if (session($key))
						<div class="alert alert-{{ $class }} alert-dismissible fade show" role="alert">
							<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
							<p class="mb-0">{{ session($key) }}</p>
						</div>
					@endif
				@endforeach
                @if ($editing || !$barcodeOnly)
                    <div class="row match-height">
                        <div class="col-md-12 col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h4 class="card-title">{{ $editing ? 'Edit Option' : 'Add Option' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="options_edit_frm" id="options_edit_frm" method="post" action="{{ $editing ? url('/admin/products/updateoptions') : url('/admin/products/addoptions') }}">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $product->Id }}">
                                            @if ($editing)<input type="hidden" name="editid" value="{{ $editoption->Id }}">@endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Product Name</span></div>
                                                            <div class="col-md-8">{{ $product->EnName }}</div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Option Title <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                @if ($barcodeOnly)
                                                                    {{ $editoption->Title }}
                                                                @else
                                                                    <input type="text" name="Title" class="form-control @error('Title') is-invalid @enderror" maxlength="255" value="{{ $old('Title') }}" required>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Barcode<br>(Use comma separator for multiple values)</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="barcode" class="form-control @error('barcode') is-invalid @enderror">{{ $old('barcode') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @if (!$barcodeOnly)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Price ($) <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" name="Price" class="form-control @error('Price') is-invalid @enderror" value="{{ $old('Price') }}" required>
                                                                <small class="text-muted">Added to the product's price.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['Quantity' => 'Quantity', 'cust_qty_per_day' => 'Customer Daily Purchase Limit'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" step="1" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ $old($field, 0) }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Shipping Box Size</span></div>
                                                            <div class="col-md-8">
                                                                <select name="ShippingBox" class="form-control @error('ShippingBox') is-invalid @enderror">
                                                                    <option value="0">Select</option>
                                                                    @if ($editing && !in_array((string) $editoption->ShippingBox, ['', '0'], true) && !isset(\App\Models\Product::SHIPPING_BOXES[$editoption->ShippingBox]))
                                                                        <option value="{{ $editoption->ShippingBox }}" @selected((string) $old('ShippingBox') === (string) $editoption->ShippingBox)>{{ $editoption->ShippingBox }} (not a box size)</option>
                                                                    @endif
                                                                    @foreach (\App\Models\Product::SHIPPING_BOXES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) $old('ShippingBox') === $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Weight (in kg) (ex: 0.5)</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.001" min="0" name="Weight" class="form-control @error('Weight') is-invalid @enderror" value="{{ $old('Weight') }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="Status" class="form-control">
                                                                    @foreach (\App\Models\ProductOptions::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) $old('Status', 1) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endif
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $editing ? 'Save' : 'Add' }}</button>
                                                        @if ($editing)
                                                            <a href="{{ url('/admin/products/'.$product->Id.'/productoptions') }}" class="btn btn-outline-secondary mr-1 mb-1">Cancel</a>
                                                        @else
                                                            <a href="{{ url()->current() }}" class="btn btn-outline-warning mr-1 mb-1">Reset</a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <form class="form form-horizontal" name="options_frm" id="options_frm" method="post" action="{{ url('/admin/products/options/bulkoptionupdate') }}">
                    @csrf
                    <input type="hidden" name="prodid" value="{{ $product->Id }}">
                    <div class="table-responsive">
                        <table class="table table-striped" id="options">
                            <thead>
                                <tr>
                                    <th>@if (!$barcodeOnly)<input type="checkbox" id="checkAll" title="Select all">@endif</th>
                                    <th>S.NO</th>
                                    <th>Title</th>
                                    <th>Barcode</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Cust Qty/Day</th>
                                    <th>Box Size</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse ($prodoptions as $option)
                                <tr @if ((int) $option->Status !== 1) style="opacity:.6" @endif>
                                    <td>@if (!$barcodeOnly)<input type="checkbox" class="rowCheck" value="{{ $option->Id }}" name="optionids[]">@endif</td>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $option->Title }}@if ((int) $option->Status !== 1)<br><span class="badge badge-secondary">In-Active</span>@endif</td>
                                    <td>{{ $option->barcode }}</td>
                                    <td><input type="text" name="Price{{ $option->Id }}" value="{{ $option->Price }}" class="form-control" style="width:75px;"></td>
                                    <td><input type="text" name="Quantity{{ $option->Id }}" value="{{ $option->Quantity }}" class="form-control" style="width:65px;"></td>
                                    <td><input type="text" name="custqty{{ $option->Id }}" value="{{ $option->cust_qty_per_day }}" class="form-control" style="width:55px;"></td>
                                    <td><input type="text" name="ShippingBox{{ $option->Id }}" value="{{ $option->ShippingBox }}" class="form-control" style="width:55px;"></td>
                                    <td style="white-space:nowrap;">
                                        <a href="{{ url('/admin/products/options/'.$option->Id.'/'.$product->Id.'/editoptions') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
                                        @if (!$barcodeOnly)
                                            &nbsp;&nbsp;<a href="javascript:void(0);" onclick="chkupdatestatus({{ $option->Id }}, {{ (int) $option->Status }})" title="{{ (int) $option->Status === 1 ? 'De-Activate' : 'Activate' }}"><i class="fa {{ (int) $option->Status === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i></a>
                                            &nbsp;&nbsp;<a href="javascript:void(0);" onclick="chkdelete({{ $option->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" align="center">No options yet.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if (!$barcodeOnly && count($prodoptions))
                    <div class="row mb-2">
                        <div class="col-md-4 offset-md-8" style="text-align:right;">
                            <select name="bulk_action" id="bulk_action" class="form-control" onchange="bulkUpdate(this)">
                                <option value="">Bulk action for the selected options</option>
                                <option value="delete">Delete</option>
                                <option value="update_price">Update Price</option>
                                <option value="update_qty">Update Quantity</option>
                                <option value="update_boxsize">Update Box Size</option>
                                <option value="update_custqty">Update Customer Purchase Quantity</option>
                            </select>
                            <small class="text-muted">"Update …" saves the value typed in each selected row.</small>
                        </div>
                    </div>
                    @endif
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
		alert('Select the options first.');
		select.value = '';
		return;
	}
	var text = select.options[select.selectedIndex].text;
	if (confirm(text + ' for ' + $('.rowCheck:checked').length + ' option(s)?')) {
		document.getElementById('options_frm').submit();
	} else {
		select.value = '';
	}
}

function chkdelete(id) {
	if (confirm('Are you sure you want to delete this product option?')) {
		adminPost("{{ url('/admin/products/options') }}/" + id + "/destroyoption");
	}
}

function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this product option?')) {
		adminPost("{{ url('/admin/products/options') }}/" + id + "/" + status + "/updateoptionstatus");
	}
}
</script>
