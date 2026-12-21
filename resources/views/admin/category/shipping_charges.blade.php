@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
	<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:90%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Category Shipping Charges</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							@if (request()->has('from'))
								<div class="dt-buttons btn-group"><a href="{{ url('/admin/category') }}" class="btn btn-outline-primary"><span><i class="feather icon-arrow-left"></i> Back to Category</span></a></div>
							@endif
							@if ($rights['add'])
								<div class="dt-buttons btn-group"><a href="{{ url('/admin/category/shipping-charges/create') }}" class="btn btn-outline-primary" tabindex="0" aria-controls="shipping_charges"><span>
								<i class="feather icon-plus"></i> Add New</span></a></div>
							@endif
						</div>
                    </div>
                </div>
            </div>
			<div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@foreach (['success' => 'success', 'error' => 'danger'] as $key => $class)
					@if (session($key))
						<div class="alert alert-{{ $class }} alert-dismissible fade show" role="alert">
							<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
							<p class="mb-0">{{ session($key) }}</p>
						</div>
					@endif
				@endforeach

				<form method="get" action="{{ url('/admin/category/shipping-charges') }}" class="row mb-0">
					<div class="col-md-5 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search group or category name" value="{{ $search }}">
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '')
							<a href="{{ url('/admin/category/shipping-charges') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">In the mobile app, when the cart has products from these categories, the delivery charge becomes the total of their groups (each group counted once). Self collection is not charged.</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="shipping_charges">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>GROUP NAME</th>
								<th>CATEGORIES</th>
								<th>AMOUNT</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($groups as $group)
								<tr>
									<td>{{ $loop->iteration }}</td>
									<td>{{ $group->name }}</td>
									<td>
										@foreach ($group->categoryIdList() as $id)
											@php($info = $categoryInfo[(int) $id])
											<div>{{ $info['path'] }}@if (!$info['active']) <span class="badge badge-warning">inactive</span>@endif</div>
										@endforeach
									</td>
									<td>S$ {{ number_format((float) $group->amount, 2) }}</td>
									<td>{{ $group->updated_at ? $group->updated_at->format('d M Y') : '' }}</td>
									<td style="white-space:nowrap;">
										@if ($rights['edit'])
											<a href="{{ url('/admin/category/shipping-charges/edit/'.$group->id) }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
										@endif
										@if ($rights['edit'] && $rights['delete']) &nbsp;|&nbsp; @endif
										@if ($rights['delete'])
											<a href="javascript:void(0);" onclick="chkdelete({{ $group->id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
										@endif
									</td>
								</tr>
							@empty
								<tr><td colspan="6" class="text-center">No category shipping charges found.</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>
            </section>
            </div>
        </div>
</div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id) {
	if (confirm('Are you sure you want to delete this category shipping charge?')) {
		adminPost("{{ url('/admin/category/shipping-charges/delete') }}/" + id);
	}
}
</script>
