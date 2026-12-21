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
                            <h2 class="content-header-title float-left mb-0">Manage Category</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/category') }}" class="btn " tabindex="0" aria-controls="category"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $category->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="category" id="categoryform" method="post" action="{{ $category->exists ? url('/admin/category/'.$category->TypeId) : url('/admin/category') }}" enctype="multipart/form-data">
                                            @csrf
                                            @if ($category->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @php
                                                $parentId = (int) old('ParentLevel', $category->ParentLevel);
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
                                                            <div class="col-md-4"><span>Category <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="EnName" id="EnName" class="form-control @error('EnName') is-invalid @enderror" maxlength="255" value="{{ old('EnName', $category->EnName) }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Page URL <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="UniqueKey" id="UniqueKey" class="form-control @error('UniqueKey') is-invalid @enderror" maxlength="255" value="{{ old('UniqueKey', $category->UniqueKey) }}" placeholder="e.g. power-tools" required>
                                                                <small class="text-muted">
                                                                    The page is {{ url('/category') }}/<span id="keyPreview">{{ old('UniqueKey', $category->UniqueKey) }}</span>. Letters, numbers, - and _.
                                                                    @if ($category->exists) Changing it breaks links to the old URL. @endif
                                                                </small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['Image' => 'Image', 'MobileImage' => 'Mobile Image'] as $field => $label)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} (295px x 216px)</span></div>
                                                            <div class="col-md-8">
                                                                <div class="custom-file">
                                                                    <input type="file" name="{{ $field }}" class="custom-file-input imageUpload @error($field) is-invalid @enderror" data-preview="#preview{{ $field }}" accept=".jpg,.jpeg,.png,.gif,.webp">
                                                                    <label class="custom-file-label">Choose file</label>
                                                                </div>
                                                                <small class="text-muted">JPG, PNG, GIF or WEBP, up to 5 MB.@if ($category->exists) Empty: keep the current one.@endif</small>
                                                                <div class="imageOutput mt-1" id="preview{{ $field }}">
                                                                    @if ($category->$field)
                                                                        <img src="{{ \App\Models\Category::imageUrl($category->$field) }}" alt="" style="max-width:200px;">
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Level</span></div>
                                                            <div class="col-md-8">
                                                                <select name="ParentLevel" id="ParentLevel" class="form-control @error('ParentLevel') is-invalid @enderror">
                                                                    <option value="0" @selected($parentId === 0)>Top Level</option>
                                                                    @foreach ($parents as $id => $option)
                                                                        <option value="{{ $id }}" @selected($parentId === (int) $id) @disabled(!$option['allowed'] && $parentId !== (int) $id)>{!! str_repeat('&nbsp;&nbsp;&nbsp;', $option['depth'] - 1) !!}{{ $option['depth'] > 1 ? '>> ' : '' }}{{ $option['path'] === '' ? '' : \Illuminate\Support\Str::afterLast($option['path'], ' > ') }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">Up to {{ \App\Models\Category::MAX_DEPTH }} levels. Greyed out: the category itself, one under it, or too deep.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Details</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="Details" id="editor" class="form-control">{{ old('Details', $category->Details) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Is Offer Category ?</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="offerCategory" value="0">
                                                                <input type="checkbox" id="offerCategory" name="offerCategory" value="1" @checked(old('offerCategory', $category->offerCategory) == 1)>
                                                                <small class="text-muted">Top-level offer categories are listed in the mobile app's offers.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach ($seo as [$field, $label, $rows])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="{{ $field }}" id="{{ $field }}" rows="{{ $rows }}" class="form-control @error($field) is-invalid @enderror">{{ old($field, $category->$field) }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="99999" name="DisplayOrder" id="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" value="{{ old('DisplayOrder', $category->DisplayOrder) }}">
                                                                <small class="text-muted">Empty: last among its level.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="TypeStatus" class="form-control">
                                                                    @foreach (\App\Models\Category::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('TypeStatus', (int) $category->TypeStatus) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $category->exists ? 'Save' : 'Add' }}</button>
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

// New category: the URL follows the name until it is typed by hand
var keyTouched = {{ $category->exists ? 'true' : 'false' }};
$('#UniqueKey').on('input', function () { keyTouched = true; $('#keyPreview').text(this.value); });
$('#EnName').on('input', function () {
	if (keyTouched) return;
	var key = this.value.replace(/[^a-z0-9\s-]/gi, '').trim().replace(/[\s_]+/g, '-').toLowerCase();
	$('#UniqueKey').val(key);
	$('#keyPreview').text(key);
});
</script>
