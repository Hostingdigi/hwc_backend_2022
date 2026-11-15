@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'My Account', 'child_page' => 'Personal Info'])
<!-- MyAccount -->
<section class="pt-7 pb-12">
  <div class="container">
    @include('includes.alerts')
    <div class="row">
      <div class="col-12 text-center">
        <h3 class="mb-10">Personal Info</h3>
      </div>
    </div>
    <div class="row">
      @includeIf('frontend.customer.leftnav')
      <div class="col-12 col-md-9 col-lg-8 offset-lg-1">
        <!-- Form -->
        <form action="{{ url('update/personalinfo') }}" method="POST" id="personalInfoForm">
          @csrf
          <div class="row">
            <div class="col-12 col-md-6">
              <!-- Email -->
              <div class="form-group">
                <label for="cust_firstname">
                  First Name <sup class="font-weight-bold" style="color: red;">*</sup>
                </label>
                <input class="form-control form-control-sm" name="cust_firstname" id="cust_firstname" type="text" placeholder="First Name *" value="{{ $customer->cust_firstname }}" required>
              </div>

            </div>
            <div class="col-12 col-md-6">

              <!-- Email -->
              <div class="form-group">
                <label for="cust_lastname">
                  Last Name <sup class="font-weight-bold" style="color: red;">*</sup>
                </label>
                <input class="form-control form-control-sm" name="cust_lastname" id="cust_lastname" type="text" placeholder="Last Name *" value="{{ $customer->cust_lastname }}" required>
              </div>

            </div>
            <div class="col-12">

              <!-- Email -->
              <div class="form-group">
                <label for="accountEmail">
                  Email Address
                </label>
                <input class="form-control form-control-sm mb-0" id="accountEmail" type="email" placeholder="Email Address *" value="{{ $customer->cust_email }}" disabled>
              </div>

            </div>

            <div class="col-12 col-lg-6">

              <!-- Birthday -->
              <div class="form-group">

                <!-- Label -->
                <label for="accountDob">Date of Birth</label>

                <!-- Datepicker (fills the hidden dob_* selects below) -->
                <input type="text" class="form-control form-control-sm" id="accountDob" name="accountDob" placeholder="dd-mm-yyyy" autocomplete="off"
                  value="{{ trim($customer->cust_dob)!='' ? \Carbon\Carbon::parse($customer->cust_dob)->format('d-m-Y') : '' }}">
              </div>
            </div>
            <div class="col-12">
              <!-- Button -->
              <button class="redbtn" type="submit" id="personalInfoSave">Save Changes</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>
<!-- End MyAccount -->
@endsection

@push('child-css')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/css/bootstrap-datepicker.min.css">
@endpush

@push('child-scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-datepicker/1.10.0/js/bootstrap-datepicker.min.js"></script>
<script type="text/javascript">
  $(function() {
    $('#accountDob').datepicker({
      format: 'dd-mm-yyyy',
      startDate: '-100y',
      endDate: '-18y', // must be 18+ (Singapore contractual age)
      startView: 2, // open on the year list
      autoclose: true,
      clearBtn: true
    });

    // Block double submits. "submit" only fires once the browser's required-field
    // checks pass, so an invalid form never leaves the button stuck disabled.
    var $saveBtn = $('#personalInfoSave');
    $('#personalInfoForm').on('submit', function() {
      $saveBtn.prop('disabled', true).text('Saving...');
    });

    // Coming back with the browser's Back button can restore the page from cache
    // with the button still disabled; reset it.
    $(window).on('pageshow', function() {
      $saveBtn.prop('disabled', false).text('Save Changes');
    });
  });
</script>
@endpush