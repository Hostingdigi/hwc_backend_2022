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
                            <h2 class="content-header-title float-left mb-0">Manage Product Quantity</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/products') }}" class="btn " tabindex="0" aria-controls="products"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
						</div>
                    </div>
                </div>
            </div>
            <div class="content-body">
            <section id="basic-horizontal-layouts">
                    <div class="row match-height">
                        <div class="col-md-12 col-12">
                            <div class="card">
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="products_frm" id="products_frm" method="post" action="{{ url('/admin/products/updatequantity') }}">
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
                                                            <div class="col-md-4"><span>Quantity in stock</span></div>
                                                            <div class="col-md-8">{{ (int) $product->Quantity }}</div>
                                                        </div>
                                                    </div>
                                                    {{-- Was always 0: purchases are not counted here (stock goes down when an order is placed).
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Purchased Quantity</span></div>
                                                            <div class="col-md-8">0</div>
                                                        </div>
                                                    </div>
                                                    --}}
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Add Extra (Quantity) <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="1" id="Quantity" class="form-control @error('Quantity') is-invalid @enderror" name="Quantity" placeholder="Quantity" value="{{ old('Quantity') }}" required>
                                                                <small class="text-muted">Added to the stock. A minus number (e.g. -2) takes stock off.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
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
