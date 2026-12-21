@include('admin.includes.header')
<style>
.ck-editor__editable { min-height: 300px; }
.geeks { width: 150px; overflow: hidden; }
.geeks img { width: 100%; transition: 0.5s all ease-in-out; }
.geeks:hover img { transform: scale(1.5); }
</style>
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
                            <h2 class="content-header-title float-left mb-0">Manage Page Content</h2>
                        </div>
						<div class="col-4" style="float:right; text-align:right;">
							<div class="dt-buttons btn-group"><a href="{{ url('/admin/static_pages') }}" class="btn " tabindex="0" aria-controls="static_pages"><span><i class="feather icon-arrow-left"></i> Back</span></a> </div>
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
                                    <h4 class="card-title">Edit</h4>
                                </div>
                                <div class="card-content">
                                    <div class="card-body">
                                        <form class="form form-horizontal" name="static_pages" id="static_pages" method="post" action="{{ url('/admin/static_pages/'.$pagecontent->Id) }}" enctype="multipart/form-data">
                                            @csrf
                                            @method('PUT')
                                            @include('admin.pagecontent._form', ['submitLabel' => 'Save'])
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
<script src="{{ asset('backend/js/tinymce/tinymce.min.js') }}" referrerpolicy="origin"></script>
<script>
tinymce.init({
    selector: '#editor',
    license_key: 'gpl',
    base_url: '/backend/js/tinymce/',
    suffix: '.min',
    plugins: 'link image lists table code',
    // Keep embeds working as with the old CKEditor (allowedContent = true), e.g. the Google map on Retail Locations
    sandbox_iframes: false,
    convert_unsafe_embeds: false,
    extended_valid_elements: 'iframe[src|width|height|style|frameborder|allow|allowfullscreen|loading|referrerpolicy|title]',
    toolbar: 'undo redo | bold italic | bullist numlist | link image | code'
});
// Show the chosen file name and a preview of the image
$('#banner_image').on('change', function () {
    $(this).next('.custom-file-label').text(this.files.length ? this.files[0].name : 'Choose file');
    var $output = $('.imageOutput').empty();
    if (this.files && this.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) { $output.html($('<img>', {src: e.target.result, style: 'max-width:150px;'})); };
        reader.readAsDataURL(this.files[0]);
    }
});
</script>
