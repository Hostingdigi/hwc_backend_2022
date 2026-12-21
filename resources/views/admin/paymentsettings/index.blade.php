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
                        <div class="col-12">
                            <h2 class="content-header-title float-left mb-0">Payment Configuration</h2>
                        </div>
                    </div>
                </div>
            </div>
            <div class="content-body">
            <section id="basic-horizontal-layouts">
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        <p class="mb-0">{{ session('success') }}</p>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @unless ($canEdit)
                    <div class="alert alert-info"><p class="mb-0">You can view these settings but not change them.</p></div>
                @endunless
                @php
                    $placeholder = \App\Models\PaymentSettings::AMOUNT_PLACEHOLDER;
                    $sections = [
                        'General' => [
                            ['currency_type', 'Currency Type', 'text', 'Stripe and Atome payments are charged in this currency (3 letters, e.g. SGD).'],
                            ['quotation_expiry_day', 'Quotation Expire (in days)', 'int', 'A quotation can be paid for this many days.'],
                        ],
                        'Free shipping' => [
                            ['free_shipping_amount', 'Minimum Cart Amount for Free shipping (Singapore) $', 'money', 'Hides the paid Singapore delivery options and shows the message below until the cart reaches it. (The Singapore delivery charge itself uses the free shipping amount of Local Shipping Methods.)'],
                            ['local_free_shipping_msg', 'Local Free shipping Message', 'text', 'Must contain ' . $placeholder . ': replaced by the amount still needed.'],
                            ['international_free_shipping_msg', 'International Free shipping Message', 'text', 'Must contain ' . $placeholder . '. Overseas, the amount comes from the order\'s International Shipping zone.'],
                            ['self_collection_note', 'Self Collection Note', 'textarea', 'Shown in red under the delivery options at checkout. Empty: not shown.'],
                        ],
                        'Charges' => [
                            ['fuelcharge_percentage', 'Overseas Fuel Charges Percentage (%)', 'percent', 'Added on the shipping charge of overseas orders.'],
                            ['min_package_fee', 'Minimum Packaging Fee $', 'money', ''],
                        ],
                        'Overseas packaging fee per box $' => array_map(fn ($size, $column) => [$column, 'Packaging Fee (' . $size . ') $', 'money', ''], array_keys(\App\Models\PaymentSettings::BOX_FEES), \App\Models\PaymentSettings::BOX_FEES),
                        'Discounts' => [
                            ['discount_percentage', 'Global Discount %', 'int', 'Taken off every product price (whole number).'],
                            ['promo_discount_percentage', 'Promotion Discount %', 'int', 'Taken off products marked as promotion (whole number).'],
                        ],
                    ];
                @endphp
                <form class="form form-horizontal" name="paymentsettings" id="paymentsettings" method="post" action="{{ url('/admin/payment_settings/'.$paysettings->id) }}">
                    @csrf
                    @method('PUT')
                    @foreach ($sections as $title => $fields)
                    <div class="card">
                        <div class="card-header"><h4 class="card-title">{{ $title }}</h4></div>
                        <div class="card-content">
                            <div class="card-body">
                                @foreach ($fields as [$field, $label, $type, $hint])
                                <div class="form-group row">
                                    <div class="col-md-4"><span>{{ $label }}</span></div>
                                    <div class="col-md-8">
                                        @if ($type === 'textarea')
                                            <textarea name="{{ $field }}" id="{{ $field }}" rows="2" class="form-control @error($field) is-invalid @enderror" @disabled(!$canEdit)>{{ old($field, $paysettings->$field) }}</textarea>
                                        @elseif ($type === 'text')
                                            <input type="text" name="{{ $field }}" id="{{ $field }}" class="form-control @error($field) is-invalid @enderror" maxlength="{{ $field === 'currency_type' ? 3 : 255 }}" value="{{ old($field, $paysettings->$field) }}" @disabled(!$canEdit) required>
                                        @else
                                            <input type="number" name="{{ $field }}" id="{{ $field }}" class="form-control @error($field) is-invalid @enderror" min="0" @if ($type === 'percent' || $type === 'int' && $field !== 'quotation_expiry_day') max="100" @endif step="{{ $type === 'int' ? 1 : 0.01 }}" value="{{ old($field, $paysettings->$field) }}" @disabled(!$canEdit) required>
                                        @endif
                                        @if ($hint)<small class="text-muted">{{ $hint }}</small>@endif
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @endforeach

                    {{--
                        Not used by the site (PayPal is set up in Admin > Payment Methods; delivery charges come from
                        the shipping methods). Not sent, so the stored values stay as they are. To show them again,
                        uncomment and add them to PaymentSettingsController::validated().
                    <div class="card">
                        <div class="card-header"><h4 class="card-title">Not used by the site</h4></div>
                        <div class="card-body">
                            Paypal Url: {{ $paysettings->paypal_url }}<br>
                            Paypal Email: {{ $paysettings->paypal_email }}<br>
                            Max Amount: {{ $paysettings->paypal_max_amount }} / {{ $paysettings->auth_max_amount }}<br>
                            Shipping Cost: {{ $paysettings->shipping_cost }}
                        </div>
                    </div>
                    --}}

                    @if ($canEdit)
                    <div class="row mb-2">
                        <div class="col-md-8 offset-md-4">
                            <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
                            <a href="{{ url('/admin/payment_settings') }}" class="btn btn-outline-warning mr-1 mb-1">Reset</a>
                        </div>
                    </div>
                    @endif
                </form>
            </section>
            </div>
        </div>
    </div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')
