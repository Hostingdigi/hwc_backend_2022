@include('admin.includes.header')
<style>
.geeks { width: 300px; overflow: hidden; }
.geeks img { width: 100%; transition: 0.5s all ease-in-out; }
.geeks:hover img { transform: scale(1.5); }
</style>
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
@php
	$old = fn (string $field) => old($field, $product->$field);
	// Checkbox: the posted value after a failed save, else the saved one
	$checked = fn (string $field) => (string) (session()->hasOldInput() ? old($field, '0') : (int) $product->$field) === '1';
	$texts = [
		['Vendor', 'Vendor', 1],
		['Supplier', 'POC', 1],
		['Color', 'Color', 1],
		['Size', 'Sizes', 1],
		['Dimension', 'Dimension', 1],
		['MOQ', 'MOQ', 1],
		['unspsc', 'UNSPSC Code', 1],
	];
	$files = [
		['Image', 'Picture (400px x 400px)', 'image'],
		['LargeImage', 'Large Picture (400px x 400px)', 'image'],
		['MobileImage', 'Mobile Picture (400px x 400px)', 'image'],
		['MobileLargeImage', 'Mobile Large Picture (400px x 400px)', 'image'],
		['Tds', 'TDS (PDF)', 'pdf'],
		['Sds', 'SDS (PDF)', 'pdf'],
	];
	$flags = [
		['IsFeatured', 'Is Featured Product ?', ''],
		['IsPromotion', 'Is Promotion ?', 'Shown on the Promotions page and in the app\'s promotions.'],
		['IsNewarrival', 'Is New Arrival ?', ''],
		['selfCollection', 'Shophouse Collection Available ?', ''],
		['localShipping', 'Local Shipping Available ?', ''],
		['IsOverseasShippingTrue', 'Is Overseas Shipping Available ?', ''],
		['onlineExclusive', 'Is Online Exclusive Product?', ''],
	];
	$seo = [
		['MetaTitle', 'SEO Meta Title', 2],
		['MetaKey', 'SEO Meta Keywords', 2],
		['MetaDesc', 'SEO Meta Descriptions', 3],
	];
	$fileUrl = fn ($file) => url(\App\Models\Product::IMAGE_FOLDER . '/' . rawurlencode($file));
@endphp

<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:80%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Products</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/products') }}" class="btn " tabindex="0" aria-controls="products"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
						</div>
                    </div>
                </div>
            </div>
            <div class="content-body">
            <section id="basic-horizontal-layouts">
                    <div class="row match-height">
                        <div class="col-md-12 col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h4 class="card-title">{{ $product->exists ? 'Update Product' : 'Add New Product' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="products_frm" id="products_frm" method="post" action="{{ $product->exists ? url('/admin/products/'.$product->Id) : url('/admin/products') }}" enctype="multipart/form-data">
                                            @csrf
                                            @if ($product->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                @if ($barcodeOnly)
                                                    {{-- Product Manager role: barcodes only --}}
                                                    @foreach (['EnName' => 'Name', 'UniqueKey' => 'URL alias', 'ProdCode' => 'Code'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">{{ $product->$field }}</div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Barcode <br>(Use comma separator for multiple values)</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="barcode" class="form-control @error('barcode') is-invalid @enderror">{{ $old('barcode') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @else
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Name <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="EnName" id="EnName" rows="2" class="form-control @error('EnName') is-invalid @enderror" maxlength="500" required>{{ $old('EnName') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Page URL @if ($product->exists)<span class="badge badge-dot badge-danger"> </span>@endif</span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="UniqueKey" id="UniqueKey" class="form-control @error('UniqueKey') is-invalid @enderror" maxlength="255" value="{{ $old('UniqueKey') }}" placeholder="e.g. bosch-drill-gsb-550" @if ($product->exists) required @endif>
                                                                <small class="text-muted">
                                                                    The page is {{ url('/prod') }}/<span id="keyPreview">{{ $old('UniqueKey') }}</span>. Letters, numbers, - and _.
                                                                    @if ($product->exists) Changing it breaks links to the old URL. @else Empty: made from the name. @endif
                                                                </small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Code <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="ProdCode" class="form-control @error('ProdCode') is-invalid @enderror" maxlength="255" value="{{ $old('ProdCode') }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Barcode <br>(Use comma separator for multiple values)</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="barcode" class="form-control @error('barcode') is-invalid @enderror">{{ $old('barcode') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Category <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <select name="Types" class="form-control @error('Types') is-invalid @enderror" required>
                                                                    <option value="">Select Category</option>
                                                                    @if ($product->exists && !isset($tree[(int) $product->Types]))
                                                                        <option value="{{ $product->Types }}" @selected((string) $old('Types') === (string) $product->Types)>(Category #{{ $product->Types }}: deleted)</option>
                                                                    @endif
                                                                    @foreach ($tree as $id => $row)
                                                                        <option value="{{ $id }}" @selected((string) $old('Types') === (string) $id)>{{ str_repeat('— ', $row['depth'] - 1) }}{{ $row['category']->EnName }}@if ((int) $row['category']->TypeStatus !== 1) (In-Active)@endif</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Brand</span></div>
                                                            <div class="col-md-8">
                                                                <select name="Brand" class="form-control @error('Brand') is-invalid @enderror">
                                                                    <option value="0">No Brand</option>
                                                                    @if ((int) $product->Brand && !$brands->contains('BrandId', (int) $product->Brand))
                                                                        <option value="{{ $product->Brand }}" @selected((string) $old('Brand') === (string) $product->Brand)>(Brand #{{ $product->Brand }}: deleted - the product is hidden)</option>
                                                                    @endif
                                                                    @foreach ($brands as $brand)
                                                                        <option value="{{ $brand->BrandId }}" @selected((string) $old('Brand') === (string) $brand->BrandId)>{{ $brand->EnName }}@if ((int) $brand->BrandStatus !== 1) (In-Active - the product is hidden)@endif</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['Price' => 'Standard Price ($)', 'StandardPrice' => 'Cost Price ($)'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ $old($field) }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    @foreach ($texts as [$field, $label, $rows])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="{{ $field }}" rows="{{ $rows }}" class="form-control @error($field) is-invalid @enderror">{{ $old($field) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Gebiz item ?</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="gebiz_item" value="0">
                                                                <input type="checkbox" name="gebiz_item" value="1" @checked($checked('gebiz_item'))>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Specs</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="Specs" id="Specs" class="form-control editor">{{ $old('Specs') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['Quantity' => 'Quantity', 'cust_qty_per_day' => 'Customer daily purchase limit'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" step="1" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ $old($field) }}" required>
                                                                @if ($field === 'cust_qty_per_day')<small class="text-muted">0: no limit.</small>@endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Is This Call for Enquiry Product?</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="enquiryProduct" value="0">
                                                                <input type="checkbox" name="enquiryProduct" value="1" @checked($checked('enquiryProduct'))>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['enquiryNotes' => 'Enquiry Notes', 'warningMessage' => 'Warning Message'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <textarea id="{{ $field }}" name="{{ $field }}" rows="2" class="form-control @error($field) is-invalid @enderror" placeholder="Type content ...">{{ $old($field) }}</textarea>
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
                                                                    @if ($product->exists && !in_array((string) $product->ShippingBox, ['', '0'], true) && !isset(\App\Models\Product::SHIPPING_BOXES[$product->ShippingBox]))
                                                                        <option value="{{ $product->ShippingBox }}" @selected((string) $old('ShippingBox') === (string) $product->ShippingBox)>{{ $product->ShippingBox }} (not a box size)</option>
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
                                                            <div class="col-md-4"><span>Weight (in kg) (ex. 0.5)</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.001" min="0" name="Weight" class="form-control @error('Weight') is-invalid @enderror" value="{{ $old('Weight') }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Tags</span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="ProdTags" name="ProdTags" class="form-control @error('ProdTags') is-invalid @enderror" maxlength="255" value="{{ $old('ProdTags') }}" placeholder="Tags">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($files as [$field, $label, $kind])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <div class="custom-file">
                                                                    <input type="file" name="{{ $field }}" class="custom-file-input fileUpload @error($field) is-invalid @enderror" data-preview="#preview{{ $field }}" accept="{{ $kind === 'pdf' ? '.pdf' : '.jpg,.jpeg,.png,.gif,.webp' }}">
                                                                    <label class="custom-file-label">Choose file</label>
                                                                </div>
                                                                <small class="text-muted">{{ $kind === 'pdf' ? 'PDF' : 'JPG, PNG, GIF or WEBP' }}, up to 5 MB.@if ($product->exists) Empty: keep the current one.@endif</small>
                                                                <div class="mt-1" id="preview{{ $field }}">
                                                                    @if ($product->$field)
                                                                        @if ($kind === 'pdf')
                                                                            <a href="{{ $fileUrl($product->$field) }}" target="_blank"><img src="{{ url('/images/view_img.gif') }}" alt="View"> {{ $product->$field }}</a>
                                                                        @else
                                                                            <div class="geeks"><img src="{{ $fileUrl($product->$field) }}" alt="{{ $product->EnName }}"></div>
                                                                        @endif
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Video (embed code only)</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="Video" rows="2" class="form-control @error('Video') is-invalid @enderror">{{ $old('Video') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($flags as [$field, $label, $hint])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="{{ $field }}" value="0">
                                                                <input type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked($checked($field))>
                                                                @if ($hint)<small class="text-muted">{{ $hint }}</small>@endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Online Exclusive Notes</span></div>
                                                            <div class="col-md-8">
                                                                <textarea id="onlineExclusiveNotes" name="onlineExclusiveNotes" rows="2" class="form-control" placeholder="Type content ...">{{ $old('onlineExclusiveNotes') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Short Description</span></div>
                                                            <div class="col-md-8">
                                                                <textarea id="EnShortDesc" name="EnShortDesc" rows="3" class="form-control" placeholder="Type page content ...">{{ $old('EnShortDesc') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Details</span></div>
                                                            <div class="col-md-8">
                                                                <textarea id="editor" name="EnInfo" class="form-control" placeholder="Type page content ...">{{ $old('EnInfo') }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($seo as [$field, $label, $rows])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="{{ $field }}" rows="{{ $rows }}" class="form-control @error($field) is-invalid @enderror">{{ $old($field) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    {{-- Not saved: products has no column for it (the field was on the old edit page only).
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>SEO Star Script</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="seo_star_script" class="form-control"></textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    --}}
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="999999" name="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" value="{{ $old('DisplayOrder') }}">
                                                                @if (!$product->exists)<small class="text-muted">Empty: last.</small>@endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="ProdStatus" class="form-control">
                                                                    @foreach (\App\Models\Product::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) $old('ProdStatus') === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $product->exists ? 'Save' : 'Add' }}</button>
                                                        <a href="{{ url()->current() }}" class="btn btn-outline-warning mr-1 mb-1">Reset</a>
                                                    </div>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

<script src="{{ asset('backend/js/tinymce/tinymce.min.js') }}" referrerpolicy="origin"></script>
<script>
['#editor', '#Specs'].forEach(function (selector) {
	tinymce.init({
		selector: selector,
		license_key: 'gpl',
		base_url: '/backend/js/tinymce/',
		suffix: '.min',
		plugins: 'link image lists table code',
		toolbar: 'undo redo | bold italic | bullist numlist | link image | code'
	});
});

$('.fileUpload').on('change', function () {
	if (!this.files || !this.files[0]) return;
	$(this).next('.custom-file-label').text(this.files[0].name);
	if (!this.files[0].type.match(/^image\//)) return;
	var preview = $($(this).data('preview'));
	var reader = new FileReader();
	reader.onload = function (e) { preview.html('<div class="geeks"><img src="' + e.target.result + '"></div>'); };
	reader.readAsDataURL(this.files[0]);
});

// New product: the URL follows the name until it is typed by hand (an existing URL is never changed here)
var keyTouched = {{ $product->exists ? 'true' : 'false' }};
$('#UniqueKey').on('input', function () { keyTouched = true; $('#keyPreview').text(this.value); });
$('#EnName').on('input', function () {
	if (keyTouched) return;
	var key = this.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
	$('#UniqueKey').val(key);
	$('#keyPreview').text(key);
});
</script>
