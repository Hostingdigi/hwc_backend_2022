@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')
@php
	$wallet = \App\Models\PaymentMethods::isAppWallet($paymentmethods);
	$isStripe = (int) $paymentmethods->Id === \App\Services\Payments\GatewayCredentials::STRIPE;
	$forced = $isStripe ? (\App\Services\Payments\StripeConfig::override() ?? \App\Services\Payments\GatewayCredentials::override()) : \App\Services\Payments\GatewayCredentials::override();
	$forcedBy = $isStripe && \App\Services\Payments\StripeConfig::override() ? 'STRIPE_MODE' : 'PAYMENT_MODE';
	$mode = old('payment_mode', $paymentmethods->payment_mode);
@endphp
    <div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:60%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-8">
                            <h2 class="content-header-title float-left mb-0">Manage Payment Methods</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/paymentmethods') }}" class="btn " tabindex="0" aria-controls="paymentmethods"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">Edit {{ $paymentmethods->payment_name }}</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="paymentmethods" id="paymentmethods" method="post" action="{{ url('/admin/paymentmethods/'.$paymentmethods->Id) }}" enctype="multipart/form-data">
                                            @csrf
                                            @method('PUT')
                                            @if ($errors->any())
                                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                            @endif
                                            @if ((int) $paymentmethods->Id === \App\Models\PaymentMethods::HOOLAH)
                                                <p class="text-warning">The Hoolah gateway was removed: this method is never offered at checkout, whatever its status.</p>
                                            @endif
                                            <div class="form-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Name <span class="badge badge-dot badge-danger"> </span></span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="text" id="payment_name" class="form-control" name="payment_name" placeholder="Name" maxlength="50" required value="{{ old('payment_name', $paymentmethods->payment_name) }}">
                                                                <small class="text-muted">Shown to customers at checkout.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Shown on</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <p class="form-control-plaintext">{{ \App\Models\PaymentMethods::TYPES[(int) $paymentmethods->type] ?? 'Type '.$paymentmethods->type }}</p>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    @if ($wallet)
                                                    <div class="col-12">
                                                        <p class="text-muted">The app takes this payment through the Debit / Credit Card (Stripe) gateway, with its keys and mode. This method has no keys of its own.</p>
                                                    </div>
                                                    @else
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Payment Mode</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <select id="payment_mode" class="form-control" name="payment_mode">
                                                                    <option value="test" @selected($mode !== 'live')>Test mode</option>
                                                                    <option value="live" @selected($mode === 'live')>Live mode</option>
                                                                </select>
                                                                @if ($forced)
                                                                <small class="text-warning d-block mt-1">This server's .env forces <strong>{{ $forced }}</strong> mode ({{ $forcedBy }}), so this setting is ignored here.</small>
                                                                @else
                                                                <small class="text-muted d-block mt-1">Live takes real payments with the live keys; Test uses the gateway's test account.</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endif

                                                    @foreach ($gatewaySections as $section)
                                                    <div class="col-12">
                                                        <h5 class="mt-1 mb-1" style="border-bottom:1px solid #e5e5e5; padding-bottom:6px;">
                                                            {{ $section['title'] }}
                                                            @if ($paymentmethods->payment_mode === $section['mode'])<span class="badge badge-success ml-1">in use</span>@endif
                                                        </h5>
                                                    </div>
                                                    @foreach ($section['fields'] as $field)
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>{{ $field['label'] }}</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                @if ($field['secret'])
                                                                <input type="password" id="{{ $field['name'] }}" class="form-control @error($field['name']) is-invalid @enderror" name="{{ $field['name'] }}" autocomplete="new-password"
                                                                    placeholder="{{ $field['value'] !== '' ? 'Saved (ends ' . substr($field['value'], -4) . '). Leave empty to keep it.' : 'Not set' }}">
                                                                @else
                                                                <input type="text" id="{{ $field['name'] }}" class="form-control @error($field['name']) is-invalid @enderror" name="{{ $field['name'] }}" value="{{ old($field['name'], $field['value']) }}" autocomplete="off">
                                                                @endif
                                                                @error($field['name'])<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                                                @if (!empty($field['hint']))<small class="text-muted">{{ $field['hint'] }}</small>@endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endforeach
                                                    @endforeach

                                                    {{-- Not used by the site (kept in the table). Uncomment, and add 'email' to the controller's update(), to edit it again.
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Email ID</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="email" id="email" class="form-control" name="email" placeholder="Email" value="{{ old('email', $paymentmethods->email) }}">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    --}}

                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Status</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <select name="status" class="form-control">
                                                                    <option value="0" @selected((string) old('status', (int) $paymentmethods->status) === '0')>In-Active</option>
                                                                    <option value="1" @selected((string) old('status', (int) $paymentmethods->status) === '1')>Active</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-group row">
                                                            <div class="col-md-4">
                                                                <span>Payment Logo</span>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <input type="file" id="payment_logo" class="form-control @error('payment_logo') is-invalid @enderror" name="payment_logo" accept="image/*">
                                                                <small class="text-muted">JPG, PNG, GIF or WEBP, up to 2 MB. Leave empty to keep the current logo.</small>
                                                                @if ($paymentmethods->payment_logo != '')
                                                                <div class="mt-1"><img src="{{ url('/uploads/images/'.$paymentmethods->payment_logo) }}" alt="{{ $paymentmethods->payment_name }}" style="max-height:50px;"></div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-8 offset-md-4">
                                                        <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
                                                        <a href="{{ url('/admin/paymentmethods') }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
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
