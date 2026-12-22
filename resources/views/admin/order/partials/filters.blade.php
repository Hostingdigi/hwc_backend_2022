{{--
	Compact filter rows of the order lists ($filters from OrderController::rememberFilters; remembered
	until Clear). $pending: the Pending Orders / Quotations list ($url: its address, $exportUrl, $canExport).
	$statuses: the status choices (default: the order list's).
--}}
@php
	// Clear only when something is searched or sorted (the column / match choices alone are not a search)
	$searching = collect($filters)->except(['filter_column', 'filter_srch_type', 'sort_column'])->filter(fn ($v) => $v !== '')->isNotEmpty()
		|| !in_array($filters['sort_column'], ['', '0'], true);
@endphp
<form name="order_filter_frm" id="order_filter_frm" action="{{ url($url) }}" method="GET" class="mb-1">
	<div class="row">
		@unless($pending)
			<div class="col-md-2 mb-1">
				<select class="form-control" name="order_status" title="Status">
					<option value="">All statuses</option>
					@foreach($statuses ?? \App\Http\Controllers\Admin\OrderController::LIST_STATUSES as $value => $label)
						<option value="{{ $value }}" @selected($filters['order_status'] === (string) $value)>{{ $label }}</option>
					@endforeach
				</select>
			</div>
		@endunless
		<div class="col-md-2 mb-1">
			<select name="order_type" class="form-control" title="Invoice type">
				<option value="">Orders and quotations</option>
				<option value="1" @selected($filters['order_type'] === '1')>Online orders</option>
				<option value="2" @selected($filters['order_type'] === '2')>Quotations</option>
			</select>
		</div>
		@unless($pending)
			<div class="col-md-2 mb-1">
				<select name="pay_method" class="form-control" title="Payment method">
					<option value="">All payment methods</option>
					@foreach($payMethods->push($filters['pay_method'])->filter()->unique() as $method)
						<option value="{{ $method }}" @selected($filters['pay_method'] === $method)>{{ $method }}</option>
					@endforeach
				</select>
			</div>
			<div class="col-md-2 mb-1">
				<select name="order_from" class="form-control" title="Order from">
					<option value="">Website and app</option>
					<option value="0" @selected($filters['order_from'] === '0')>Website</option>
					<option value="1" @selected($filters['order_from'] === '1')>Mobile App</option>
				</select>
			</div>
		@endunless
		<div class="col-md-2 mb-1">
			<input type="text" class="form-control pickadate" name="orderfrom" placeholder="Date from" title="Order date from" value="{{ $filters['orderfrom'] }}" autocomplete="off">
		</div>
		<div class="col-md-2 mb-1">
			<input type="text" class="form-control pickadate" name="orderto" placeholder="Date to" title="Order date to" value="{{ $filters['orderto'] }}" autocomplete="off">
		</div>
	</div>
	<div class="row">
		<div class="col-md-2 mb-1">
			<select class="form-control" name="filter_column" title="Search in">
				<option value="cust_firstname" @selected($filters['filter_column'] === 'cust_firstname')>First name</option>
				<option value="cust_lastname" @selected($filters['filter_column'] === 'cust_lastname')>Last name</option>
				<option value="cust_email" @selected($filters['filter_column'] === 'cust_email')>Email</option>
				<option value="cust_phone" @selected($filters['filter_column'] === 'cust_phone')>Phone</option>
			</select>
		</div>
		<div class="col-md-1 mb-1">
			<select class="form-control" name="filter_srch_type" title="Match">
				<option value="2" @selected($filters['filter_srch_type'] !== '1')>Contains</option>
				<option value="1" @selected($filters['filter_srch_type'] === '1')>Equals</option>
			</select>
		</div>
		<div class="col-md-3 mb-1">
			<input type="text" class="form-control" name="filter_srch_val" placeholder="Customer name, email or phone" value="{{ $filters['filter_srch_val'] }}">
		</div>
		<div class="col-md-1 mb-1">
			<input type="number" min="1" class="form-control" name="start_order_num" placeholder="Id from" title="Order id from" value="{{ $filters['start_order_num'] }}">
		</div>
		<div class="col-md-1 mb-1">
			<input type="number" min="1" class="form-control" name="end_order_num" placeholder="Id to" title="Order id to" value="{{ $filters['end_order_num'] }}">
		</div>
		<div class="col-md-2 mb-1">
			<select class="form-control" name="sort_column" title="Sort by">
				@foreach(['0' => 'Newest first', '1' => 'Date: oldest first', '2' => 'Date: newest first', '3' => 'First name A-Z', '4' => 'First name Z-A', '5' => 'Last name A-Z', '6' => 'Last name Z-A'] as $value => $label)
					<option value="{{ $value }}" @selected($filters['sort_column'] === (string) $value)>{{ $label }}</option>
				@endforeach
			</select>
		</div>
	</div>
	<div class="row">
		<div class="col-12 mb-1" style="text-align:right;">
			<button type="submit" class="btn btn-primary">Search</button>
			@if($searching)
				<a href="{{ url($url . '?clear=1') }}" class="btn btn-outline-warning">Clear</a>
			@endif
			@if($canExport)
				<a href="{{ url($exportUrl . '?' . http_build_query($filters)) }}" class="btn btn-outline-primary" target="_blank" title="Export the filtered orders">CSV Export</a>
			@endif
		</div>
	</div>
</form>
