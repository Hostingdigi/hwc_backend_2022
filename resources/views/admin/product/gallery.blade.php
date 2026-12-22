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
                            <h2 class="content-header-title float-left mb-0">Manage Product Gallery Image</h2>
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
                    <div class="row match-height">
                        <div class="col-md-12 col-12">
                            <div class="card">
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="products_frm" id="products_frm" method="post" action="{{ url('/admin/products/addgallery') }}" enctype="multipart/form-data">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $product->Id }}">
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Name</span></div>
                                                            <div class="col-md-8">{{ $product->EnName }}</div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Title <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="Title" class="form-control @error('Title') is-invalid @enderror" maxlength="255" value="{{ old('Title') }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @foreach (['Image' => ['Picture (150px x 150px)', true], 'LargeImage' => ['Large Picture (300px x 280px)', false]] as $field => [$label, $required])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} @if ($required)<span class="badge badge-dot badge-danger"> </span>@endif</span></div>
                                                            <div class="col-md-8">
                                                                <div class="custom-file">
                                                                    <input type="file" class="custom-file-input imageUpload @error($field) is-invalid @enderror" name="{{ $field }}" data-preview="#preview{{ $field }}" accept=".jpg,.jpeg,.png,.gif,.webp" @if ($required) required @endif>
                                                                    <label class="custom-file-label">Choose file</label>
                                                                </div>
                                                                <small class="text-muted">JPG, PNG, GIF or WEBP, up to 5 MB.</small>
                                                                <div class="mt-1" id="preview{{ $field }}"></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="99999" name="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" value="{{ old('DisplayOrder') }}">
                                                                <small class="text-muted">Empty: last.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">Add</button>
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

                <div class="table-responsive">
                    <table class="table table-striped" id="galleries">
                        <thead>
                            <tr>
                                <th>S.NO</th>
                                <th>Title</th>
                                <th>Image</th>
                                <th>Display Order</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($galleries as $gallery)
                            <tr @if ((int) $gallery->Status !== 1) style="opacity:.6" @endif>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $gallery->Title }}@if ((int) $gallery->Status !== 1)<br><span class="badge badge-secondary">In-Active</span>@endif</td>
                                <td><img src="{{ url(\App\Models\Product::IMAGE_FOLDER . '/' . rawurlencode($gallery->Image)) }}" width="100" alt=""></td>
                                <td>{{ $gallery->DisplayOrder }}</td>
                                <td style="white-space:nowrap;">
                                    <a href="javascript:void(0);" onclick="chkupdatestatus({{ $gallery->Id }}, {{ (int) $gallery->Status }})" title="{{ (int) $gallery->Status === 1 ? 'De-Activate' : 'Activate' }}"><i class="fa {{ (int) $gallery->Status === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;
                                    <a href="javascript:void(0);" onclick="chkdelete({{ $gallery->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" align="center">No pictures yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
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
	if (confirm('Are you sure you want to delete this product picture?')) {
		adminPost("{{ url('/admin/products') }}/" + id + "/destroygallery");
	}
}

function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this product picture?')) {
		adminPost("{{ url('/admin/products') }}/" + id + "/" + status + "/updategallerystatus");
	}
}

$('.imageUpload').on('change', function () {
	if (!this.files || !this.files[0]) return;
	$(this).next('.custom-file-label').text(this.files[0].name);
	var preview = $($(this).data('preview'));
	var reader = new FileReader();
	reader.onload = function (e) { preview.html('<img src="' + e.target.result + '" width="100">'); };
	reader.readAsDataURL(this.files[0]);
});
</script>
