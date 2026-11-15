@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['child_page' => 'Addresses', 'page_title' => 'My Account'])
 <!-- MyAccount -->
<section class="pt-7 pb-12">
  <div class="container">
    @include('includes.alerts')
    <div class="row">
      <div class="col-12 text-center">
        <h3 class="mb-10">Addresses</h3>
      </div>
    </div>
    <div class="row">
      @includeIf('frontend.customer.leftnav')
			<div class="col-12 col-md-9 col-lg-8 offset-lg-1">
            <!-- Form -->
            <form action="{{ url('update/address') }}" method="POST" id="addressForm">
				@csrf
              <div class="row">
                <div class="col-12 col-md-6">
                  <div class="form-group">
                    <label for="firstName">First Name <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="firstName" name="cust_firstname" type="text" placeholder="First Name" value="{{ $customer->cust_firstname }}" required>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="form-group">
                    <label for="lastName">Last Name <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="lastName" type="text" name="cust_lastname" placeholder="Last Name" value="{{ $customer->cust_lastname }}" required>
                  </div>
                </div>
                <div class="col-12">
                  <div class="form-group">
                    <label for="emailAddress">Email Address</label>
                    <input class="form-control" id="emailAddress" type="email" name="cust_email" placeholder="Email Address" value="{{ $customer->cust_email }}" disabled>
                  </div>
                </div>
				<div class="col-12">
                  <div class="form-group">
                    <label for="mobilePhone">Mobile Phone <sup class="font-weight-bold" style="color: red;">*</sup></label>
					<div class="row">
						<div class="col-2">
							<select class="form-control" id="cust_countrycode" name="cust_countrycode" required>
							<option value="0">Dial Code</option>
								@foreach($countries as $c)
									<option value="{{ $c->phonecode }}" @if($customer->cust_countrycode == $c->phonecode) selected @endif>{{ $c->countrycode.' - '.$c->phonecode }}</option>
								@endforeach
							</select>
						</div>
						<div class="col-10">
							<input class="form-control" id="mobilePhone" type="tel" name="cust_phone" placeholder="Mobile Phone" value="{{ $customer->cust_phone }}" required>
						</div>
					</div>
                  </div>
                </div>
                <div class="col-12">
                  <div class="form-group">
                    <label for="companyName">Company Name</label>
                    <input class="form-control" id="companyName" type="text" name="cust_company" placeholder="Company Name" value="{{ $customer->cust_company }}" >
                  </div>
                </div>                
                <div class="col-12">
                  <div class="form-group">
                    <label for="addressLineOne">Address Line 1 <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="addressLineOne" type="text" name="cust_address1" placeholder="Address Line 1" value="{{ $customer->cust_address1 }}" required>
                  </div>
                </div>
                <div class="col-12">
                  <div class="form-group">
                    <label for="addressLineTwo">Address Line 2</label>
                    <input class="form-control" id="addressLineTwo" type="text" name="cust_address2" value="{{ $customer->cust_address2 }}" placeholder="Address Line 2" >
                  </div>
                </div>
                <div class="col-12">
                  <div class="form-group">
                    <label for="townCity">Town / City <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="townCity" type="text" placeholder="Town / City" name="cust_city" value="{{ $customer->cust_city }}" required>
                  </div>
                </div>
				<div class="col-12">
                  <div class="form-group">
                    <label for="townCity">State <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="townCity" type="text" placeholder="State" name="cust_state" value="{{ $customer->cust_state }}" required>
                  </div>
                </div>
				<div class="col-12">
                  <div class="form-group">
                    <label for="country">Country <sup class="font-weight-bold" style="color: red;">*</sup></label>					
                    <select class="form-control" id="country" name="cust_country" required>
                      @foreach($countries as $c)
                        <option value="{{ $c->id }}" @if($customer->cust_country == $c->id) selected @elseif ('SG'==$c->countrycode) selected @endif>{{ $c->name }}</option>
                      @endforeach
                    </select>                    
                  </div>
                </div>
                <div class="col-12">
                  <div class="form-group">
                    <label for="zipPostcode">ZIP / Postcode <sup class="font-weight-bold" style="color: red;">*</sup></label>
                    <input class="form-control" id="zipPostcode" type="text" placeholder="ZIP / Postcode" name="cust_zip" value="{{ $customer->cust_zip }}" required>
                  </div>
                </div>
              </div>
              <!-- Button -->
              <button class="redbtn" type="submit" id="addressSave">Submit</button>
            </form>
          </div>
        </div>
      </div>
    </section>
        <!-- End MyAccount -->
@endsection
@push('child-scripts')
<script type="text/javascript">
  $(document).ready(function(){
    // Block double submits. "submit" only fires once the browser's required-field
    // checks pass, so an invalid form never leaves the button stuck disabled.
    var $saveBtn = $('#addressSave');
    $('#addressForm').on('submit', function() {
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