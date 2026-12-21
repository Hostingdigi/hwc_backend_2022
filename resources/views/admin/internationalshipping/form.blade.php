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
                            <h2 class="content-header-title float-left mb-0">Manage International Shipping Method</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/international_shipping_methods') }}" class="btn " tabindex="0" aria-controls="international_shipping_methods"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">{{ $zone->exists ? 'Edit' : 'Add New' }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="internationalshipping" id="internationalshipping" method="post" action="{{ $zone->exists ? url('/admin/international_shipping_methods/'.$zone->Id) : url('/admin/international_shipping_methods') }}" onsubmit="selectChosen()">
                                            @csrf
                                            @if ($zone->exists) @method('PUT') @endif
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @php
                                                $chosen = array_map('intval', (array) old('CountryIds', $zone->countryIds()));
                                                $rates = [
                                                    ['PriceRange70', '30.1 KG To 70 KG'],
                                                    ['PriceRange300', '70.1 KG To 300 KG'],
                                                    ['PriceRange99999', '300.1 KG To 99,999 KG'],
                                                ];
                                            @endphp
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Zone <span class="badge badge-dot badge-danger"> </span></span></div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="Zone" name="Zone" class="form-control @error('Zone') is-invalid @enderror" maxlength="255" value="{{ old('Zone', $zone->Zone) }}" placeholder="Zone" required>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-6">
                                                                <span>Countries</span>
                                                                <input type="text" id="countryFilter" class="form-control form-control-sm mb-1" placeholder="Type to filter" autocomplete="off">
                                                            </div>
                                                            <div class="col-md-6"><span>Selected Country(s) <span id="chosenCount" class="text-muted"></span></span></div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-5">
                                                                <select class="form-control" multiple="multiple" id="SelectedItemId" size="12" ondblclick="moveCountries('#SelectedItemId', '#ItemId')">
                                                                    @foreach ($countries as $country)
                                                                        @continue(in_array((int) $country->countryid, $chosen, true))
                                                                        @php
                                                                            $otherZone = $taken[$country->countryid] ?? null;
                                                                        @endphp
                                                                        <option value="{{ $country->countryid }}" @disabled($otherZone)>{{ $country->countryname }}@if ($otherZone) ({{ $otherZone }})@elseif ((int) $country->country_status !== 1) {{ (int) $country->country_status === 2 ? '(deleted country)' : '(inactive country)' }}@endif</option>
                                                                    @endforeach
                                                                </select>
                                                                <small class="text-muted">Greyed out: already in another zone. Double-click to move.</small>
                                                            </div>
                                                            <div class="col-md-1 text-center">
                                                                <a href="javascript:void(0)" class="pagelink" title="Add" onclick="moveCountries('#SelectedItemId', '#ItemId')"><i class="fa fa-forward fa-lg" aria-hidden="true"></i></a>
                                                                <br><br>
                                                                <a href="javascript:void(0)" class="pagelink" title="Remove" onclick="moveCountries('#ItemId', '#SelectedItemId')"><i class="fa fa-backward fa-lg" aria-hidden="true"></i></a>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <select name="CountryIds[]" class="form-control @error('CountryIds') is-invalid @enderror" multiple="multiple" id="ItemId" size="12" ondblclick="moveCountries('#ItemId', '#SelectedItemId')">
                                                                    @foreach ($countries as $country)
                                                                        @if (in_array((int) $country->countryid, $chosen, true))
                                                                            <option value="{{ $country->countryid }}">{{ $country->countryname }}</option>
                                                                        @endif
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Shipping Amount (up to {{ \App\Models\InternationalShipping::BAND_LIMIT_KG }} KG)</span></div>
                                                            <div class="col-md-8">
                                                                <textarea name="ShipCost" rows="4" class="form-control @error('ShipCost') is-invalid @enderror">{{ old('ShipCost', $zone->ShipCost) }}</textarea>
                                                                <small class="text-muted">"kg:price" pairs, lightest first, the last one at {{ \App\Models\InternationalShipping::BAND_LIMIT_KG }} kg or more, e.g. 0.5:10.66,1:11.13,...,30:77.40. A parcel uses the first weight it fits in.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Shipping Amount more than {{ \App\Models\InternationalShipping::BAND_LIMIT_KG }}KG<br><small class="text-muted">Value (multiplied by the weight)</small></span></div>
                                                            @foreach ($rates as [$field, $label])
                                                                <div class="col-md-{{ $loop->last ? 4 : 2 }}">
                                                                    <span>{{ $label }}</span>
                                                                    <input type="number" step="0.01" min="0" id="{{ $field }}" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ old($field, $zone->$field) }}" placeholder="Price">
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Free Shipping Amount</span></div>
                                                            <div class="col-md-8">
                                                                <input type="number" step="0.01" min="0" name="FreeShippingCost" id="FreeShippingCost" class="form-control @error('FreeShippingCost') is-invalid @enderror" placeholder="Free Shipping Cost" value="{{ old('FreeShippingCost', $zone->FreeShippingCost) }}">
                                                                <small class="text-muted">Orders from this amount ship free. 0 or empty: never free.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>Status</span></div>
                                                            <div class="col-md-8">
                                                                <select name="Status" class="form-control">
                                                                    @foreach (\App\Models\InternationalShipping::STATUSES as $value => $label)
                                                                        <option value="{{ $value }}" @selected((string) old('Status', (int) $zone->Status) === (string) $value)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $zone->exists ? 'Save' : 'Add' }}</button>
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

<script type="text/javascript">
function sortOptions(list) {
	var options = $(list).find('option').get().sort(function (a, b) { return $(a).text().localeCompare($(b).text()); });
	$(list).append(options);
}
function moveCountries(from, to) {
	$(from).find('option:selected:enabled').prop('selected', false).appendTo(to);
	sortOptions(to);
	filterCountries();
	countChosen();
}
function filterCountries() {
	var term = $('#countryFilter').val().toLowerCase();
	$('#SelectedItemId option').each(function () {
		$(this).toggle($(this).text().toLowerCase().indexOf(term) !== -1);
	});
}
function countChosen() {
	$('#chosenCount').text('(' + $('#ItemId option').length + ')');
}
// Only selected options are sent: send every chosen country
function selectChosen() {
	$('#ItemId option').prop('selected', true);
}
$('#countryFilter').on('input', filterCountries);
countChosen();
</script>
