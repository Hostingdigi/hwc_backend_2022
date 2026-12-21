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
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Brands</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/brands') }}" class="btn " tabindex="0" aria-controls="brands"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $brand->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="brand" id="brandform" method="post" action="{{ $brand->exists ? url('/admin/brands/'.$brand->BrandId) : url('/admin/brands') }}" enctype="multipart/form-data">
                                            @csrf
                                            @if ($brand->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @php
                                                $yesNo = [
                                                    ['PopularBrand', 'Is this popular brand ?', 'Popular brands are shown on the home page, in the menu and in the app.'],
                                                    ['youtube_available', 'Youtube link available ?', 'Shows the YouTube link on the brand\'s product pages.'],
                                                ];
                                                $checks = [
                                                    ['dis_type', 'Is Group Price available ?', 'Guests get the brand\'s General Members price (Group Price). Signed-in customers get their own group\'s price either way.'],
                                                    ['exclude_global_dis', 'Exclude Global Discount ?', 'No global or promo discount on the brand\'s products, and signed-in customers get no group price.'],
                                                ];
                                                $seo = [
                                                    ['meta_title', 'SEO Page Title', 2],
                                                    ['meta_keywords', 'SEO Meta Keywords', 2],
                                                    ['meta_description', 'SEO Meta Descriptions', 3],
                                                    ['seo_star_script', 'SEO Star Script', 3],
                                                ];
                                            @endphp
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Brand Title <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="EnName" id="EnName" class="form-control @error('EnName') is-invalid @enderror" maxlength="255" value="{{ old('EnName', $brand->EnName) }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Page URL <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="UniqueKey" id="UniqueKey" class="form-control @error('UniqueKey') is-invalid @enderror" maxlength="255" value="{{ old('UniqueKey', $brand->UniqueKey) }}" placeholder="e.g. bosch" required>
                                                                <small class="text-muted">
                                                                    The page is {{ url('/brand') }}/<span id="keyPreview">{{ old('UniqueKey', $brand->UniqueKey) }}</span>. Letters, numbers, - and _.
                                                                    @if ($brand->exists) Changing it breaks links to the old URL. @endif
                                                                </small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($yesNo as [$field, $label, $hint])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <select name="{{ $field }}" id="{{ $field }}" class="form-control">
                                                                    <option value="1" @selected((string) old($field, (int) $brand->$field) === '1')>Yes</option>
                                                                    <option value="0" @selected((string) old($field, (int) $brand->$field) !== '1')>No</option>
                                                                </select>
                                                                <small class="text-muted">{{ $hint }}</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    @foreach (['Image' => 'Logo', 'MobileImage' => 'Mobile Logo'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} (150px x 140px)</span></div>
                                                            <div class="col-md-8">
                                                                <div class="custom-file">
                                                                    <input type="file" name="{{ $field }}" class="custom-file-input imageUpload @error($field) is-invalid @enderror" data-preview="#preview{{ $field }}" accept=".jpg,.jpeg,.png,.gif,.webp">
                                                                    <label class="custom-file-label">Choose file</label>
                                                                </div>
                                                                <small class="text-muted">JPG, PNG, GIF or WEBP, up to 5 MB.@if ($brand->exists) Empty: keep the current one.@endif</small>
                                                                <div class="imageOutput mt-1" id="preview{{ $field }}">
                                                                    @if ($brand->$field)
                                                                        <img src="{{ \App\Models\Brand::imageUrl($brand->$field) }}" alt="" style="max-width:200px;">
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Caption</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="Details" id="editor" class="form-control">{{ old('Details', $brand->Details) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($checks as [$field, $label, $hint])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="{{ $field }}" value="0">
                                                                <input type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked((string) old($field, (int) $brand->$field) === '1')>
                                                                <small class="text-muted">{{ $hint }}</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    @foreach ($seo as [$field, $label, $rows])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="{{ $field }}" id="{{ $field }}" rows="{{ $rows }}" class="form-control @error($field) is-invalid @enderror">{{ old($field, $brand->$field) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="99999" name="DisplayOrder" id="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" value="{{ old('DisplayOrder', $brand->DisplayOrder) }}">
                                                                <small class="text-muted">Order of the popular brands.@if (!$brand->exists) Empty: last.@endif</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="BrandStatus" class="form-control">
                                                                    @foreach (\App\Models\Brand::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('BrandStatus', (int) $brand->BrandStatus) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $brand->exists ? 'Save' : 'Add' }}</button>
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
tinymce.init({
	selector: '#editor',
	license_key: 'gpl',
	base_url: '/backend/js/tinymce/',
	suffix: '.min',
	plugins: 'link image lists table code',
	toolbar: 'undo redo | bold italic | bullist numlist | link image | code'
});

$('.imageUpload').on('change', function () {
	var preview = $($(this).data('preview'));
	if (this.files && this.files[0]) {
		$(this).next('.custom-file-label').text(this.files[0].name);
		var reader = new FileReader();
		reader.onload = function (e) { preview.html('<img src="' + e.target.result + '" style="max-width:200px;">'); };
		reader.readAsDataURL(this.files[0]);
	}
});

// New brand: the URL follows the title until it is typed by hand
var keyTouched = {{ $brand->exists ? 'true' : 'false' }};
$('#UniqueKey').on('input', function () { keyTouched = true; $('#keyPreview').text(this.value); });
$('#EnName').on('input', function () {
	if (keyTouched) return;
	var key = this.value.replace(/[^a-z0-9\s-]/gi, '').trim().replace(/[\s_]+/g, '-').toLowerCase();
	$('#UniqueKey').val(key);
	$('#keyPreview').text(key);
});
</script>
