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
                            <h2 class="content-header-title float-left mb-0">Manage Admin</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/manageadmin') }}" class="btn " tabindex="0" aria-controls="manageadmin"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $manageadmin->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="manageadmin" id="manageadmin" method="post" action="{{ $manageadmin->exists ? url('/admin/manageadmin/'.$manageadmin->id) : url('/admin/manageadmin') }}">
                                            @csrf
                                            @if ($manageadmin->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @php
                                                $isSelf = $manageadmin->exists && (int) $manageadmin->id === (int) auth('admin')->id();
                                                $fields = [
                                                    ['username', 'Username', true, 'Used to sign in. Letters, numbers and . _ @ -'],
                                                    ['name', 'Name', false, 'Empty: the username'],
                                                    ['designation', 'Designation', false, ''],
                                                ];
                                            @endphp
                                            <div class="form-body">
                                                <div class="row">
                                                    @foreach ($fields as [$field, $label, $required, $hint])
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }} @if ($required)<span class="badge badge-dot badge-danger"> </span>@endif</span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" maxlength="{{ $field === 'username' ? 100 : 255 }}" value="{{ old($field, $manageadmin->$field) }}" @if ($required) required @endif autocomplete="off">
                                                                @if ($hint)<small class="text-muted">{{ $hint }}</small>@endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Role <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                @if ($isSelf)
                                                                    <input type="hidden" name="priority" value="{{ $manageadmin->priority }}">
                                                                    <input type="text" class="form-control" value="{{ $roles[$manageadmin->priority] ?? '' }}" disabled>
                                                                    <small class="text-muted">You cannot change your own role.</small>
                                                                @else
                                                                    <select name="priority" class="form-control @error('priority') is-invalid @enderror" required>
                                                                        <option value="">Select Role</option>
                                                                        @foreach ($roles as $roleId => $roleName)
                                                                            <option value="{{ $roleId }}" @selected((string) old('priority', $manageadmin->priority) === (string) $roleId)>{{ $roleName }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                    <small class="text-muted">Only roles with rights you have yourself are listed.</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Password @unless ($manageadmin->exists)<span class="badge badge-dot badge-danger"> </span>@endunless</span></div>
                                                            <div class="col-md-8">
                                                                <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" minlength="8" maxlength="100" autocomplete="new-password" @unless ($manageadmin->exists) required @endunless>
                                                                <small class="text-muted">At least 8 characters.@if ($manageadmin->exists) Leave empty to keep the current password.@endif</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Confirm Password</span></div>
                                                            <div class="col-md-8">
                                                                <input type="password" name="password_confirmation" class="form-control" maxlength="100" autocomplete="new-password">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $manageadmin->exists ? 'Save' : 'Add' }}</button>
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

