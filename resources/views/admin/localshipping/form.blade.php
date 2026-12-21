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
                            <h2 class="content-header-title float-left mb-0">Manage Local Shipping Method</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/local_shipping_methods') }}" class="btn " tabindex="0" aria-controls="local_shipping_methods"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                        <form class="form form-horizontal" name="local_shipping_methods" id="local_shipping_methods" method="post" action="{{ $method->exists ? url('/admin/local_shipping_methods/'.$method->Id) : url('/admin/local_shipping_methods') }}">
                                            @csrf
                                            @if ($method->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <p class="text-muted">Checkout prices Singapore orders with the first active method (lowest display order) only.</p>
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Delivery Type <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="EnName" name="EnName" class="form-control @error('EnName') is-invalid @enderror" maxlength="255" value="{{ old('EnName', $method->EnName) }}" placeholder="Delivery Type" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Hint</span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="Hint" name="Hint" class="form-control" maxlength="255" value="{{ old('Hint', $method->Hint) }}" placeholder="Hint">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Size & Weight Range</span></div>
                                                            @foreach (\App\Models\LocalShipping::BANDS as $field => $label)
                                                                <div class="col-md-2"><span>{{ $label }}</span></div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Price (S$)</span></div>
                                                            @foreach (\App\Models\LocalShipping::BANDS as $field => $label)
                                                                <div class="col-md-2">
                                                                    <input type="number" step="0.01" min="0" id="{{ $field }}" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ old($field, $method->$field) }}" placeholder="Price">
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Free Shipping Available ?</span></div>
                                                            <div class="col-md-8">
                                                                <input type="hidden" name="FreeShipAvailable" value="0">
                                                                <input type="checkbox" id="FreeShipAvailable" name="FreeShipAvailable" value="1" @checked(old('FreeShipAvailable', $method->FreeShipAvailable) == 1)>
                                                                <small class="text-muted">For information: checkout ships free once the cart reaches the amount below, ticked or not.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Min cart amount for free shipping (S$)</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" id="FreeShipCost" name="FreeShipCost" class="form-control @error('FreeShipCost') is-invalid @enderror" placeholder="Min cart amount for free shipping" value="{{ old('FreeShipCost', $method->FreeShipCost) }}">
                                                                <small class="text-muted">Subtotal + GST. Required for an active method.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Display Order</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" min="0" max="9999" id="DisplayOrder" name="DisplayOrder" class="form-control @error('DisplayOrder') is-invalid @enderror" value="{{ old('DisplayOrder', $method->DisplayOrder) }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="Status" class="form-control @error('Status') is-invalid @enderror">
                                                                    @foreach (\App\Models\LocalShipping::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('Status', (int) $method->Status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $method->exists ? 'Save' : 'Add' }}</button>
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
