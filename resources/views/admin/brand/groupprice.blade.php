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
                            <h2 class="content-header-title float-left mb-0">Group Price: {{ $brand->EnName }}</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/brands') }}" class="btn " tabindex="0" aria-controls="brands"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
						</div>
                    </div>
                </div>
            </div>
            <div class="content-body">
				@if (session('success'))
					<div class="alert alert-success alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('success') }}</p>
					</div>
				@endif
				@if ((int) $brand->dis_type !== 1)
					<div class="alert alert-warning"><p class="mb-0">"Is Group Price available ?" is off for this brand, so guests do not get the General Members price. Signed-in customers still get their group's price. Turn it on in the brand's Edit page.</p></div>
				@endif
				@if ((int) $brand->exclude_global_dis === 1)
					<div class="alert alert-warning"><p class="mb-0">This brand excludes the global discount, so signed-in customers do not get these prices.</p></div>
				@endif

            <section id="basic-horizontal-layouts">
                    <div class="row match-height">
                        <div class="col-md-12 col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h4 class="card-title">{{ $editprice->exists ? 'Edit Group Price' : 'Add Group Price' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
										<form class="form form-horizontal" name="groupprice" id="groupprice" method="post" action="{{ url($editprice->exists ? '/admin/brands/updategroupprice' : '/admin/brands/addgroupprice') }}">
											@csrf
											<input type="hidden" name="brandid" value="{{ $brand->BrandId }}">
											@if ($editprice->exists)
												<input type="hidden" name="editid" value="{{ $editprice->Id }}">
											@endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Customer Group <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
																<select name="GroupId" class="form-control @error('GroupId') is-invalid @enderror" required>
																	<option value="">Select</option>
																	@foreach ($groups as $group)
																		<option value="{{ $group->Id }}" @selected((string) old('GroupId', $editprice->GroupId) === (string) $group->Id)>{{ $group->GroupTitle }}@if ((int) $group->Status !== 1) (inactive group)@endif</option>
																	@endforeach
																</select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Price <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
																<div class="d-flex">
																	<select name="type" class="form-control mr-1" style="max-width:160px;">
																		@foreach (\App\Models\BrandPrice::TYPES as $value => $label)
																			<option value="{{ $value }}" @selected((string) old('type', $editprice->type ?? \App\Models\BrandPrice::DISCOUNT) === (string) $value)>{{ $label }}</option>
																		@endforeach
																	</select>
																	<input type="number" step="0.01" min="0" id="Price" required class="form-control @error('Price') is-invalid @enderror" name="Price" placeholder="%" style="max-width:160px;" value="{{ old('Price', $editprice->Price) }}">
																	<span class="ml-1 align-self-center">%</span>
																</div>
																<small class="text-muted">A percentage of the product price: Up adds it, Discount takes it off.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
																<select name="Status" class="form-control">
																	@foreach (\App\Models\BrandPrice::STATUSES as $value => $label)
																		<option value="{{ $value }}" @selected((string) old('Status', $editprice->exists ? (int) $editprice->Status : 1) === (string) $value)>{{ $label }}</option>
																	@endforeach
																</select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $editprice->exists ? 'Save' : 'Add' }}</button>
                                                        @if ($editprice->exists)
                                                            <a href="{{ url('/admin/brands/'.$brand->BrandId.'/groupprice') }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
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
                </section>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="groupprices">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>CUSTOMER GROUP</th>
								<th>PRICE</th>
								<th>STATUS</th>
								<th>UPDATED ON</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($groupprices as $groupprice)
								<tr @if ($editprice->exists && $editprice->Id === $groupprice->Id) style="background:#fff8e1;" @endif>
									<td>{{ $loop->iteration }}</td>
									<td>{{ $groupNames[$groupprice->GroupId] ?? 'Group #'.$groupprice->GroupId.' (deleted)' }}</td>
									<td>{{ \App\Models\BrandPrice::TYPES[(int) $groupprice->type] ?? '' }} {{ rtrim(rtrim(number_format((float) $groupprice->Price, 2), '0'), '.') }}%</td>
									<td>{{ \App\Models\BrandPrice::STATUSES[(int) $groupprice->Status] ?? $groupprice->Status }}</td>
									<td>{{ $groupprice->updated_at ? \Illuminate\Support\Carbon::parse($groupprice->updated_at)->format('d M Y') : '' }}</td>
									<td style="white-space:nowrap;">
										<a href="{{ url('/admin/brands/groupprice/'.$groupprice->Id.'/'.$brand->BrandId.'/editgroupprice') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
										&nbsp;|&nbsp;
										<a href="javascript:void(0);" onclick="chkdelete({{ $groupprice->Id }})" title="Delete"><i class="fa fa-trash fa-lg" aria-hidden="true"></i></a>
									</td>
								</tr>
							@empty
								<tr><td colspan="6" class="text-center">No group prices yet.</td></tr>
							@endforelse
						</tbody>
					</table>
				</div>
            </div>
        </div>
    </div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

<script type="text/javascript">
function chkdelete(id) {
	if (confirm('Are you sure you want to delete this group price?')) {
		adminPost("{{ url('/admin/brands/groupprice') }}/" + id + "/{{ $brand->BrandId }}/destroygroupprice");
	}
}
</script>
