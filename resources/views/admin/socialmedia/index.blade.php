@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">
<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')

<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:70%; margin:0 auto;">
			<div class="content-header row">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-12">
                            <h2 class="content-header-title text-center">Manage Social Media</h2>
                        </div>
                    </div>
                </div>
            </div>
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
                                            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                        @endif
                                        <p class="text-muted">Ticked links with an address are shown in the site footer, by display order.</p>

                                        <form class="form form-horizontal" name="socialmedia" id="socialmedia" method="post" action="{{ url('/admin/socialmedia') }}">
                                            @csrf
                                            <div class="table-responsive">
                                                <table class="table table-bordered">
                                                    <thead>
                                                        <tr style="background:#CCC;">
                                                            <th width="60">SHOW</th>
                                                            <th>NETWORK</th>
                                                            <th>LINK</th>
                                                            <th width="140">DISPLAY ORDER</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                    @foreach ($socialmedias as $socialmedia)
                                                        @php
                                                            $id = $socialmedia->id;
                                                            $icon = \App\Models\Socialmedia::ICONS[$id] ?? null;
                                                        @endphp
                                                        <tr>
                                                            <td align="center"><input type="checkbox" name="status_{{ $id }}" value="1" @checked(old("status_{$id}", $errors->any() ? null : $socialmedia->status) == 1)></td>
                                                            <td>
                                                                @if ($icon && isset($icon['image']))<img src="{{ url('/images/'.$icon['image']) }}" alt="" style="height:20px;"> @elseif ($icon)<i class="{{ $icon['class'] }}"></i> @endif
                                                                {{ $socialmedia->name }}
                                                                @unless ($icon)<br><small class="text-warning">No footer icon</small>@endunless
                                                            </td>
                                                            <td>
                                                                <input type="url" name="sociallink_{{ $id }}" value="{{ old("sociallink_{$id}", $socialmedia->sociallink) }}" maxlength="255" placeholder="https://" class="form-control @error("sociallink_{$id}") is-invalid @enderror">
                                                            </td>
                                                            <td>
                                                                <input type="number" min="0" max="99999" name="display_order_{{ $id }}" value="{{ old("display_order_{$id}", $socialmedia->display_order) }}" class="form-control @error("display_order_{$id}") is-invalid @enderror">
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                            <button type="submit" class="btn btn-primary mr-1 mb-1">Save</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
            </section>
        </div>
    </div>

    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')
