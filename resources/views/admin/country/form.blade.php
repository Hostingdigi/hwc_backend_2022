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
                            <h2 class="content-header-title float-left mb-0">Manage Country</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/country') }}" class="btn " tabindex="0" aria-controls="country"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $country->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="country" id="country" method="post" action="{{ $country->exists ? url('/admin/country/'.$country->countryid) : url('/admin/country') }}">
                                            @csrf
                                            @if ($country->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Country Name <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="countryname" name="countryname" class="form-control @error('countryname') is-invalid @enderror" maxlength="100" value="{{ old('countryname', $country->countryname) }}" placeholder="Country Name" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Country Code <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                @if ($codeLocked)
                                                                    <input type="text" class="form-control" value="{{ $country->countrycode }}" disabled>
                                                                    <small class="text-muted">Cannot change: {{ $country->isHome() ? 'local shipping depends on it' : 'orders use this code' }}.</small>
                                                                @else
                                                                    <input type="text" id="countrycode" name="countrycode" class="form-control @error('countrycode') is-invalid @enderror" maxlength="2" style="text-transform:uppercase;" value="{{ old('countrycode', $country->countrycode) }}" placeholder="e.g. SG" required>
                                                                    <small class="text-muted">2-letter ISO code. Checkout looks countries up by this code.</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Phone Code</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="99999" id="phonecode" name="phonecode" class="form-control @error('phonecode') is-invalid @enderror" value="{{ old('phonecode', $country->phonecode) }}" placeholder="e.g. 65">
                                                                <small class="text-muted">Shown in the phone code list on registration.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Tax Title</span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="taxtitle" name="taxtitle" class="form-control @error('taxtitle') is-invalid @enderror" maxlength="255" value="{{ old('taxtitle', $country->taxtitle) }}" placeholder="Tax Title">
                                                                <small class="text-muted">Empty: shown as "Tax".</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Tax Percentage <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" max="100" id="taxpercentage" name="taxpercentage" class="form-control @error('taxpercentage') is-invalid @enderror" value="{{ old('taxpercentage', $country->taxpercentage) }}" placeholder="Tax Percentage" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="country_status" class="form-control @error('country_status') is-invalid @enderror">
                                                                    @foreach (\App\Models\Country::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('country_status', (int) $country->country_status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">Inactive countries are not offered at checkout or in the apps.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $country->exists ? 'Save' : 'Add' }}</button>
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
