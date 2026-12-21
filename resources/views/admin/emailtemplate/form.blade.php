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
                            <h2 class="content-header-title float-left mb-0">Manage Email Template</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/emailtemplate') }}" class="btn " tabindex="0" aria-controls="emailtemplate"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $emailtemplate->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="emailtemplate" id="emailtemplate" method="post" action="{{ $emailtemplate->exists ? url('/admin/emailtemplate/'.$emailtemplate->id) : url('/admin/emailtemplate') }}">
                                            @csrf
                                            @if ($emailtemplate->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-3"><span>Template Name <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-9">
                                                                <input type="text" name="templatename" class="form-control @error('templatename') is-invalid @enderror" maxlength="255" value="{{ old('templatename', $emailtemplate->templatename) }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-3"><span>Template Type <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-9">
                                                                <select name="template_type" id="template_type" class="form-control @error('template_type') is-invalid @enderror" required>
                                                                    <option value="">Select Template Type</option>
                                                                    @foreach (\App\Models\EmailTemplate::TYPES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('template_type', $emailtemplate->template_type) === (string) $value) @disabled(isset($takenTypes[$value]))>
                                                                            {{ $label }}@if (in_array($value, \App\Models\EmailTemplate::UNUSED_TYPES, true)) (not sent by the site)@endif @if (isset($takenTypes[$value])) - already used by "{{ $takenTypes[$value] }}"@endif
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">The site sends the active template of the type. Each type has one template.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-3"><span>Subject <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-9">
                                                                <input type="text" name="subject" class="form-control @error('subject') is-invalid @enderror" maxlength="255" value="{{ old('subject', $emailtemplate->subject) }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-3"><span>Content <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-9">
                                                                <textarea name="content" class="form-control @error('content') is-invalid @enderror" id="editor">{{ old('content', $emailtemplate->content) }}</textarea>
                                                                @php
                                                                    $placeholders = \App\Models\EmailTemplate::placeholders($emailtemplate->subject . ' ' . $emailtemplate->content);
                                                                @endphp
                                                                @if ($placeholders)
                                                                    <small class="text-muted">Placeholders in this template, filled in when the email is sent: <code>{{ implode(' ', $placeholders) }}</code>. Keep them as they are.</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-3"><span>Status</span></div>
                                                            <div class="col-md-9">
                                                                <select name="status" id="status" class="form-control" required>
                                                                    @foreach (\App\Models\EmailTemplate::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('status', (int) $emailtemplate->status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">In-Active: this email is not sent.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-9 offset-md-3">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $emailtemplate->exists ? 'Save' : 'Add' }}</button>
                                                        <button type="reset" class="btn btn-outline-warning mr-1 mb-1">Reset</button>
                                                    </div>
                                                </div>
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
    toolbar: 'undo redo | bold italic | bullist numlist | link image | table | code',
    // Emails need full addresses: keep links and images as typed
    convert_urls: false,
    height: 500
});
</script>
