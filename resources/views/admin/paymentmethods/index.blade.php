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
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-12">
                            <h2 class="content-header-title float-left mb-0">Manage Payment Methods</h2>
                        </div>
                    </div>
                </div>
            </div>
			<div class="content-body">
            <section id="data-list-view" class="data-list-view-header">
				@if (session('success'))
					<div class="alert alert-success alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('success') }}</p>
					</div>
				@endif
				@if (session('error'))
					<div class="alert alert-danger alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('error') }}</p>
					</div>
				@endif

				<form method="get" action="{{ url('/admin/paymentmethods') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<input type="text" name="search" class="form-control" placeholder="Search name" value="{{ $search }}">
					</div>
					<div class="col-md-2 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							<option value="1" @selected($status === '1')>Active</option>
							<option value="0" @selected($status === '0')>In-Active</option>
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Search</button>
						@if ($search !== '' || $status !== '')
							<a href="{{ url('/admin/paymentmethods') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				@php
					$forcedAll = \App\Services\Payments\GatewayCredentials::override();
					$forcedStripe = \App\Services\Payments\StripeConfig::override();
				@endphp
				<p class="text-muted">
					Each method is connected to its own payment gateway, so methods cannot be added or deleted here. Use the status to hide one from checkout.
					@if ($forcedAll || $forcedStripe)
						<br><span class="text-warning">This server's .env forces {{ $forcedAll ? 'every gateway into '.$forcedAll.' mode (PAYMENT_MODE)' : 'Stripe into '.$forcedStripe.' mode (STRIPE_MODE)' }}; the mode set here is ignored.</span>
					@endif
				</p>

                <div class="table-responsive">
					<table class="table table-striped table-bordered" id="paymentmethods">
						<thead>
							<tr style="background:#CCC;">
								<th>S.NO</th>
								<th>LOGO</th>
								<th>NAME</th>
								<th>SHOWN ON</th>
								<th>MODE</th>
								<th>STATUS</th>
								<th>ACTIONS</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($paymentmethods as $paymentmethod)
								@php($wallet = \App\Models\PaymentMethods::isAppWallet($paymentmethod))
								<tr>
									<td>{{ $loop->iteration }}</td>
									<td>
										@if ($paymentmethod->payment_logo)
											<img src="{{ url('/uploads/images/'.$paymentmethod->payment_logo) }}" alt="{{ $paymentmethod->payment_name }}" style="max-height:24px;">
										@endif
									</td>
									<td>
										{{ $paymentmethod->payment_name }}
										@if ((int) $paymentmethod->Id === \App\Models\PaymentMethods::HOOLAH)
											<br><small class="text-muted">Gateway removed: never offered at checkout.</small>
										@endif
									</td>
									<td>{{ \App\Models\PaymentMethods::TYPES[(int) $paymentmethod->type] ?? 'Type '.$paymentmethod->type }}</td>
									<td>
										@if ($wallet)
											<span class="text-muted">Uses Debit / Credit Card</span>
										@elseif ($paymentmethod->payment_mode === 'live')
											<span class="badge badge-success">Live</span>
										@else
											<span class="badge badge-warning">Test</span>
										@endif
									</td>
									<td>{{ (int) $paymentmethod->status === 1 ? 'Active' : 'In-Active' }}</td>
									<td>
										@if ($rights['status'])
											<a href="javascript:void(0);" onclick="chkupdatestatus({{ $paymentmethod->Id }}, {{ (int) $paymentmethod->status }})" title="{{ (int) $paymentmethod->status === 1 ? 'De-Activate' : 'Activate' }}">
												<i class="fa {{ (int) $paymentmethod->status === 1 ? 'fa-eye' : 'fa-eye-slash' }} fa-lg" aria-hidden="true"></i>
											</a>
										@endif
										@if ($rights['status'] && $rights['edit']) &nbsp;&nbsp;|&nbsp;&nbsp; @endif
										@if ($rights['edit'])
											<a href="{{ url('/admin/paymentmethods/'.$paymentmethod->Id.'/edit') }}" title="Edit"><i class="fa fa-pencil fa-lg" aria-hidden="true"></i></a>
										@endif
									</td>
								</tr>
							@empty
								<tr><td colspan="7" class="text-center">No payment methods found.</td></tr>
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
function chkupdatestatus(id, status) {
	var statustext = status == 1 ? 'De-Activate' : 'Activate';
	if (confirm('Are you sure you want to ' + statustext + ' this payment method?')) {
		adminPost("{{ url('/admin/paymentmethods') }}/" + id + "/" + status + "/updatestatus");
	}
}
</script>
