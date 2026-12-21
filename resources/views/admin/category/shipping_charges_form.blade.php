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
                            <h2 class="content-header-title float-left mb-0">Category Shipping Charges</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/category/shipping-charges') }}" class="btn " tabindex="0" aria-controls="shipping_charges"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $group->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" method="post" action="{{ url('/admin/category/shipping-charges/'.($group->exists ? 'update' : 'save')) }}">
                                            @csrf
                                            @if ($group->exists)
                                                <input type="hidden" name="group_id" value="{{ $group->id }}">
                                            @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Group Name <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="gname" class="form-control @error('gname') is-invalid @enderror" required maxlength="255" name="gname" placeholder="Enter the group name" value="{{ old('gname', $group->name) }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Amount (SGD) <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" class="form-control @error('amount') is-invalid @enderror" required name="amount" placeholder="Enter the amount" value="{{ old('amount', $group->amount) }}">
                                                                <small class="text-muted">Replaces the app's delivery charge when the cart has products from these categories.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Categories <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <select class="form-control @error('categories') is-invalid @enderror" id="categories" required name="categories[]" multiple="multiple">
                                                                    @foreach ($options as $top => $items)
                                                                        <optgroup label="{{ $top }}">
                                                                            @foreach ($items as $item)
                                                                                <option value="{{ $item['id'] }}" @selected(in_array($item['id'], $selected, true))>{{ $item['label'] }}</option>
                                                                            @endforeach
                                                                        </optgroup>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">Active sub-categories without sub-categories of their own. Categories already in another group are not listed.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $group->exists ? 'Update' : 'Add' }}</button>
                                                        <a href="{{ url('/admin/category/shipping-charges') }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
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
<script>
    $(document).ready(function () {
        $("#categories").select2({ placeholder: "Select a category", allowClear: true });
    });
</script>
