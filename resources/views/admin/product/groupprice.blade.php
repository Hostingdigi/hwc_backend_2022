@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
@php
	$editing = $editprice->exists;
	$old = fn (string $field, $default = '') => old($field, $editing ? $editprice->$field : $default);
@endphp
<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:70%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Group Price</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/products') }}" class="btn " tabindex="0" aria-controls="products"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
						</div>
                    </div>
                </div>
            </div>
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
                                <div class="card-header">
                                    <h4 class="card-title">{{ $editing ? 'Edit Group Price' : 'Add Group Price' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="products_frm" id="products_frm" method="post" action="{{ $editing ? url('/admin/products/updategroupprice') : url('/admin/products/addgroupprice') }}">
                                            @csrf
                                            <input type="hidden" name="productid" value="{{ $product->Id }}">
                                            @if ($editing)<input type="hidden" name="editid" value="{{ $editprice->Id }}">@endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Product Name</span></div>
                                                            <div class="col-md-8">{{ $product->EnName }} <small class="text-muted">(standard price ${{ $product->Price }})</small></div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Group <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-6">
                                                                <select name="GroupId" class="form-control @error('GroupId') is-invalid @enderror" required>
                                                                    <option value="">Select</option>
                                                                    @if ($editing && !$groups->contains('Id', (int) $editprice->GroupId))
                                                                        <option value="{{ $editprice->GroupId }}" @selected((string) $old('GroupId') === (string) $editprice->GroupId)>{{ $groupNames[$editprice->GroupId] ?? 'Group #' . $editprice->GroupId }} (In-Active)</option>
                                                                    @endif
                                                                    @foreach ($groups as $group)
                                                                        <option value="{{ $group->Id }}" @selected((string) $old('GroupId') === (string) $group->Id)>{{ $group->GroupTitle }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Price ($) <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-4">
                                                                <input type="number" step="0.01" min="0" id="Price" class="form-control @error('Price') is-invalid @enderror" name="Price" placeholder="Price" value="{{ $old('Price') }}" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-6">
                                                                <select name="Status" class="form-control">
                                                                    @foreach (\App\Models\ProductPrices::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) $old('Status', 1) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">A group can have one active price for the product.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $editing ? 'Save' : 'Add' }}</button>
                                                        @if ($editing)
                                                            <a href="{{ url('/admin/products/'.$product->Id.'/groupprice') }}" class="btn btn-outline-secondary mr-1 mb-1">Cancel</a>
                                                        @else
                                                            <a href="{{ url()->current() }}" class="btn btn-outline-warning mr-1 mb-1">Reset</a>
                                                        @endif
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
                    <table class="table table-striped" id="groupprices">
                        <thead>
                            <tr>
                                <th>S.NO</th>
                                <th>Group</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($groupprices as $groupprice)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $groupNames[$groupprice->GroupId] ?? 'Group #' . $groupprice->GroupId }}</td>
                                <td>${{ $groupprice->Price }}</td>
                                <td>{{ \App\Models\ProductPrices::STATUSES[(int) $groupprice->Status] ?? '' }}</td>
                                <td style="white-space:nowrap;">
                                    <a href="{{ url('/admin/products/groupprice/'.$groupprice->Id.'/'.$product->Id.'/editgroupprice') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>&nbsp;&nbsp;
                                    <a href="javascript:void(0);" onclick="chkdelete({{ $groupprice->Id }}, {{ $product->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No Records Found!</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                </section>
            </div>
        </div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id, productid) {
	if (confirm('Are you sure you want to delete this product group price?')) {
		adminPost("{{ url('/admin/products/groupprice') }}/" + id + "/" + productid + "/destroygroupprice");
	}
}
</script>
