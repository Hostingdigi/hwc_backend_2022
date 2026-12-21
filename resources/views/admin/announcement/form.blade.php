@include('admin.includes.header')
<style>
.tox-tinymce { min-height: 250px; }
</style>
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
                            <h2 class="content-header-title float-left mb-0">Manage Announcement</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/announcement') }}" class="btn " tabindex="0" aria-controls="announcement"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $announcement->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="announcement" id="announcement" method="post" action="{{ $announcement->exists ? url('/admin/announcement/'.$announcement->id) : url('/admin/announcement') }}">
                                            @csrf
                                            @if ($announcement->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Message <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="message" class="form-control @error('message') is-invalid @enderror" id="editor">{{ old('message', $announcement->message) }}</textarea>
                                                                <small class="text-muted">The site and the app show the text only (no formatting), after the other active messages by display order.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="99999" name="display_order" class="form-control @error('display_order') is-invalid @enderror" value="{{ old('display_order', $announcement->display_order) }}" placeholder="Empty: after the other messages">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="status" id="status" class="form-control" required>
                                                                    @foreach (\App\Models\Announcements::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('status', (int) $announcement->status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $announcement->exists ? 'Save' : 'Add' }}</button>
                                                        <button type="reset" class="btn btn-outline-warning mr-1 mb-1">Reset</button>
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
</script>
