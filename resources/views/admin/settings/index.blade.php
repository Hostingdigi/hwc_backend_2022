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
                            <h2 class="content-header-title float-left mb-0">Site Configuration</h2>                            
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
                                    @if (session('success'))
                                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                                            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                            <p class="mb-0">{{ session('success') }}</p>
                                        </div>
                                    @endif
                                    @if ($errors->any())
                                        <div class="alert alert-danger">
                                            <ul class="mb-0">
                                                @foreach ($errors->all() as $error)
                                                    <li>{{ $error }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                    @php
                                        // [field, label, input type, required, suffix, hint]
                                        $sections = [
                                            'Company details (invoices, emails and the site footer)' => [
                                                ['company_name', 'Company Name', 'text', true, '', ''],
                                                ['company_address', 'Company Address', 'textarea', true, '', ''],
                                                ['company_phone', 'Company Phone', 'text', true, '', ''],
                                                ['company_fax', 'Company Fax', 'text', false, '', ''],
                                                ['GST_res_no', 'GST Registration No', 'text', true, '', ''],
                                            ],
                                            'Emails' => [
                                                ['admin_email', 'Admin Email', 'email', true, '', 'Receives order, enquiry and contact emails.'],
                                                ['cc_email', 'CC Email', 'email', false, '', 'Gets a copy of order and contact emails. Leave blank for none.'],
                                            ],
                                        ];
                                        $legacy = [
                                            ['enquiries_email', 'Enquiries Email', 'email', '', ''],
                                            ['bcc_email', 'BCC Email', 'email', '', ''],
                                            ['site_title', 'Website Title', 'text', '', ''],
                                            ['site_path', 'Website Path', 'text', '', ''],
                                            ['download_path', 'Download Path', 'text', '', ''],
                                            ['date_format', 'Date Format', 'text', '', ''],
                                            ['notify_min_prod_qty', 'Minimum Quantity for Notification', 'number', 'count', ''],
                                            ['img_files_allowed_ext', 'Image File Types', 'text', '', ''],
                                            ['files_allowed_ext', 'Other File Types', 'text', '', ''],
                                            ['files_allowed_size', 'File Size', 'text', 'bytes', ''],
                                            ['files_allowed_h', 'File Height', 'number', 'px', ''],
                                            ['files_allowed_w', 'File Width', 'number', 'px', ''],
                                            ['price1', 'Price 1', 'number', 'USD', ''],
                                            ['price2', 'Price 2', 'number', 'USD', ''],
                                            ['price3', 'Price 3', 'number', 'USD', ''],
                                            ['price4', 'Price 4', 'number', 'USD', ''],
                                            ['noofnews', 'No. of News to Display', 'number', '', ''],
                                            ['prod_weight', 'Product Weight for Shipping', 'number', 'g', ''],
                                        ];
                                    @endphp
                                    <form class="form form-horizontal" id="settings" method="post" action="{{ url('/admin/subadmin_settings/'.$settings->id) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="form-body">
                                            @foreach ($sections as $title => $fields)
                                                <h4 class="mb-1 @if (!$loop->first) mt-2 @endif">{{ $title }}</h4>
                                                @foreach ($fields as [$name, $label, $type, $required, $suffix, $hint])
                                                    <div class="form-group row">
                                                        <div class="col-md-4"><span>{{ $label }}@if ($required) <span class="badge badge-dot badge-danger"> </span>@endif</span></div>
                                                        <div class="col-md-8">
                                                            @if ($type === 'textarea')
                                                                <textarea id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" rows="3" @if ($required) required @endif>{{ old($name, $settings->$name) }}</textarea>
                                                            @else
                                                                <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $settings->$name) }}" @if ($required) required @endif>
                                                            @endif
                                                            @if ($hint)<small class="text-muted">{{ $hint }}</small>@endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                            @endforeach

                                            {{-- "Not used by the site": hidden. Nothing on the site reads these columns. Fields left out of
                                                 the form are not sent, so saving keeps their stored values. Remove this comment to show them again.
                                            <details class="mt-2 mb-2" @if ($errors->hasAny(array_column($legacy, 0))) open @endif>
                                                <summary><strong>Not used by the site</strong> <span class="text-muted">(left from the old website; changing these has no effect)</span></summary>
                                                <div class="mt-1">
                                                    @foreach ($legacy as [$name, $label, $type, $suffix, $hint])
                                                        <div class="form-group row">
                                                            <div class="col-md-4"><span>{{ $label }}</span></div>
                                                            <div class="col-md-8">
                                                                <div class="input-group">
                                                                    <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $settings->$name) }}" @if ($type === 'number') min="0" step="{{ $name === 'prod_weight' ? 'any' : '1' }}" @endif>
                                                                    @if ($suffix)<div class="input-group-append"><span class="input-group-text">{{ $suffix }}</span></div>@endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </details>
                                            --}}

                                            <div class="row">
                                                <div class="col-md-8 offset-md-4">
                                                    <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
                                                    <a href="{{ url('/admin/subadmin_settings') }}" class="btn btn-outline-secondary mr-1 mb-1">Cancel</a>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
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