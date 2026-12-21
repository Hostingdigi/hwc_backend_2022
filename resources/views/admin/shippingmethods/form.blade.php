@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')

<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:60%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Shipping Methods</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/shipping_methods') }}" class="btn " tabindex="0" aria-controls="shipping_methods"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $method->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="shipping_methods" id="shipping_methods" method="post" action="{{ $method->exists ? url('/admin/shipping_methods/'.$method->Id) : url('/admin/shipping_methods') }}">
                                            @csrf
                                            @if ($method->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @if ($method->exists)
                                                <p class="text-muted">At checkout: <strong>{{ \App\Models\ShippingMethods::checkoutRole((int) $method->shipping_type, (string) $method->EnName) }}</strong>.</p>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Title <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="EnName" class="form-control @error('EnName') is-invalid @enderror" name="EnName" placeholder="Title" maxlength="255" required value="{{ old('EnName', $method->EnName) }}">
                                                                <small class="text-muted">Shown to customers. For Singapore, checkout reads the title: "{{ \App\Models\ShippingMethods::PAID_WORDS }}" = paid delivery by weight, "{{ \App\Models\ShippingMethods::FREE_WORD }}" = free delivery above the free delivery amount, anything else = free (self collection). Keep these words when renaming.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    {{-- Not used by the site (kept in the table). Uncomment, and add 'UniqueKey' to the controller's validated(), to edit it again.
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Alias URL</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="UniqueKey" class="form-control" name="UniqueKey" value="{{ old('UniqueKey', $method->UniqueKey) }}" placeholder="Alias URL">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    --}}
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Shipping Method For <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <select name="shipping_type" class="form-control @error('shipping_type') is-invalid @enderror">
                                                                    @foreach (\App\Models\ShippingMethods::TYPES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('shipping_type', (int) $method->shipping_type) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Flat Price</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" id="Price" class="form-control @error('Price') is-invalid @enderror" name="Price" placeholder="0.00" value="{{ old('Price', $method->exists ? $method->Price : '') }}">
                                                                <small class="text-muted">Shown in the mobile app. The website charges by weight from Local Shipping / International Shipping instead.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Free Shipping Available?</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="FreeShipAvailable" value="0">
                                                                <label><input type="checkbox" name="FreeShipAvailable" value="1" @checked((string) old('FreeShipAvailable', (int) $method->FreeShipAvailable) === '1')> Free shipping is available on this method</label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Min cart amount for free shipping</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" id="FreeShipCost" class="form-control @error('FreeShipCost') is-invalid @enderror" name="FreeShipCost" placeholder="0.00" value="{{ old('FreeShipCost', $method->exists ? $method->FreeShipCost : '') }}">
                                                                <small class="text-muted">Used by the mobile app. The website uses the free shipping amounts in Payment Configuration and Local Shipping.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Display Order</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="9999" id="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" name="DisplayOrder" placeholder="Display Order" value="{{ old('DisplayOrder', $method->DisplayOrder) }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Status</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <select name="Status" class="form-control @error('Status') is-invalid @enderror">
                                                                    @foreach (\App\Models\ShippingMethods::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('Status', (int) $method->Status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
                                                        <a href="{{ url('/admin/shipping_methods') }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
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
