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
                            <h2 class="content-header-title float-left mb-0">Manage Role & Rights</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/roleandrights') }}" class="btn " tabindex="0" aria-controls="roleandrights"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $roleright->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="roleandrights" id="roleandrights" method="post" action="{{ $roleright->exists ? url('/admin/roleandrights/'.$roleright->id) : url('/admin/roleandrights') }}">
                                            @csrf
                                            @if ($roleright->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @php
                                                $checked = old('rights', $errors->any() ? [] : $roleright->rightsList());
                                                $isSuper = !auth('admin')->user() || auth('admin')->user()->isSuperAdmin();
                                            @endphp
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Name <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" name="role_name" id="role_name" class="form-control @error('role_name') is-invalid @enderror" maxlength="150" value="{{ old('role_name', $roleright->role_name) }}" required autocomplete="off">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <p class="text-muted mb-1">
                                                            Tick a module to show its page, and the actions allowed on it. Ticking an action also ticks its module.
                                                            @unless ($isSuper) Only rights you have yourself can be given. @endunless
                                                            <a href="javascript:void(0);" onclick="tickAll(true)">Tick all</a> | <a href="javascript:void(0);" onclick="tickAll(false)">Untick all</a>
                                                        </p>
                                                        @if ($kept)
                                                            <div class="alert alert-info">Also kept as they are (not in this list{{ $isSuper ? '' : ' or not yours to give' }}): {{ implode(', ', $kept) }}</div>
                                                        @endif
                                                        <table class="table table-bordered" id="rights-table">
                                                            <thead>
                                                                <tr style="background:#CCC;"><th width="30%">MODULES</th><th>ACTIONS</th></tr>
                                                            </thead>
                                                            <tbody>
                                                            @foreach (\App\Models\RoleRights::modules() as $group => $modules)
                                                                <tr><th colspan="2" style="background:#f3f3f3;">{{ $group }}</th></tr>
                                                                @foreach ($modules as $moduleId => [$moduleName, $actions])
                                                                    <tr data-module="{{ $moduleId }}">
                                                                        <td style="padding-left:30px">
                                                                            <label class="mb-0"><input type="checkbox" name="rights[]" value="{{ $moduleId }}" class="module-box" @checked(in_array((string) $moduleId, $checked, true)) @disabled(!in_array((string) $moduleId, $grantable, true))> {{ $moduleName }}</label>
                                                                        </td>
                                                                        <td>
                                                                            @foreach ($actions as $action)
                                                                                <label class="mb-0 mr-2" style="min-width:120px;"><input type="checkbox" name="rights[]" value="{{ $moduleId.'_'.$action }}" class="action-box" @checked(in_array($moduleId.'_'.$action, $checked, true)) @disabled(!in_array($moduleId.'_'.$action, $grantable, true))> {{ $action }}</label>
                                                                            @endforeach
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $roleright->exists ? 'Save' : 'Add' }}</button>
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

<script type="text/javascript">
$('#rights-table').on('change', 'input:checkbox', function () {
	var row = $(this).closest('tr');
	if ($(this).hasClass('module-box')) {
		// Unticking a module takes its actions away too; ticking it leaves the actions as they are
		if (!this.checked) row.find('.action-box:enabled').prop('checked', false);
	} else if (this.checked) {
		row.find('.module-box:enabled').prop('checked', true);
	}
});
function tickAll(on) {
	$('#rights-table input:checkbox:enabled').prop('checked', on);
}
</script>
