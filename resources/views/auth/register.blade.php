@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'Register'])
    <!-- Register -->
        <section class="register">
            <div class="container">
                <div class="row">
                    <div class="col-md-12">
                        <form method="POST" action="{{ url('register') }}" name="registerform" id="registerform">
                        @csrf
                        @if ($errors->any())
                            <div class="alert alert-danger mb-4" role="alert">
                                <strong>Please fix the following:</strong>
                                <ul class="mb-0 mt-2 pl-3">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
						<input type="hidden" name="cust_dob" value="0000-00-00">
						<input type="hidden" name="allowsubmit" id="allowsubmit" value="YES">
                            <h5>PERSONAL INFORMATION</h5>
                            <div class="row">
                                <div class="col-md-12">
                                    <label>First Name<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="text" name="cust_firstname" id="cust_firstname" value="{{ old('cust_firstname') }}" required placeholder="Your first name" maxlength="100">
                                </div>
                                <div class="col-md-12">
                                    <label>Last Name<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="text" name="cust_lastname" id="cust_lastname" value="{{ old('cust_lastname') }}" required placeholder="Your Last name" maxlength="100">
                                </div>
								<div class="col-md-12">
                                    <label>Company Name</label>
                                    <input type="text" name="cust_company" id="cust_company" value="{{ old('cust_company') }}" placeholder="Your Company name">
                                </div>
								<div class="col-md-12">
                                    <label>Phone<sup class="font-weight-bold" style="color: red;">*</sup></label>
									<div class="row">
										<div class="col-md-3">
											<select name="cust_countrycode" ng-model="cust_countrycode" required="">
                                                @foreach($countries as $country)
                                                    @if($country->phonecode > 0)
                                                        <option value="{{ $country->phonecode }}" @if(old('cust_countrycode') ? old('cust_countrycode') == $country->phonecode : $country->countrycode == 'SG') selected @endif>{{ $country->countrycode.' - '.$country->phonecode }}</option>
                                                    @endif
                                                @endforeach
											</select>											
										</div>
										<div class="col-md-9">
											<input type="number" name="cust_phone" id="cust_phone" value="{{ old('cust_phone') }}" required placeholder="Your Phone number" maxlength="50" >
										</div>
									</div>
                                </div>
								<div class="col-md-12">
                                    <label>Fax</label>
                                    <input type="number" name="cust_fax" id="cust_fax" value="{{ old('cust_fax') }}" placeholder="Your Fax number">
                                </div>
								<div class="col-md-12">
                                    <label>Address Line 1<sup class="font-weight-bold" style="color: red;">*</sup></label>                                    
									<input type="text" name="cust_address1" id="cust_address1" value="{{ old('cust_address1') }}" placeholder="Address Line 1" required>
                                </div>
								<div class="col-md-12">
                                    <label>Address Line 2</label>                                    
									<input type="text" name="cust_address2" id="cust_address2" value="{{ old('cust_address2') }}" placeholder="Address Line 2">
                                </div>
								<div class="col-md-12">
                                    <label>Postal Code<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="text" name="cust_zip" id="cust_zip" value="{{ old('cust_zip') }}" placeholder="Enter Postal code" inputmode="numeric" maxlength="12" required>
                                </div>
								
								<div class="col-md-12">
								<label>HOW YOU GET TO KNOW US<sup class="font-weight-bold" style="color: red;">*</sup></label>
									<select name="howyouknow"  required>
										<option value="">Select</option>
                                        @foreach (listHowDoYouKnows() as $i)
										<option value="{{$i}}" @selected(old('howyouknow') == $i)>{{$i}}</option>
                                        @endforeach
									</select>
								</div>								
								<div class="col-md-12">
									<hr />
								</div>
								<div class="col-md-12">
									<h5>LOGIN INFORMATION</h5>
								</div>
                                <div class="col-md-12">
                                    <label>Email Address<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="email" name="cust_email" id="cust_email" value="{{ old('cust_email') }}" required placeholder="Your email address">
								    <span id="emailerror" class="error" style="display:none;">{{__('messages.email_exists')}}</span>
                                </div>
								
                                <div class="col-md-12">
                                    <label>Password<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="password" name="cust_password" id="cust_password" required placeholder="Your password" pattern="{{ \App\Rules\StrongPassword::HTML_PATTERN }}" title="{{ \App\Rules\StrongPassword::MESSAGE }}">
                                    <small class="form-text text-muted">{{ \App\Rules\StrongPassword::MESSAGE }}</small>
                                </div>
                                <div class="col-md-12">
                                    <label>Confirm Password<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    <input type="password" name="cust_cpassword" id="cust_cpassword" required placeholder="Confirm your password">
                                    <span id="passerror" class="error" role="alert" style="display:none; color:red;">Password and Confirm Password do not match.</span>
                                </div>
                                <div class="col-md-7">
                                    <div>
                                        <input type="checkbox" name="cust_terms_agreed" id="cust_terms_agreed" required value="1">
                                        <label for="cust_terms_agreed">I have read the <a href="{{ url('terms-and-conditions') }}" style="text-decoration:underline;">
                                            Terms & Conditions</a>.<sup class="font-weight-bold" style="color: red;">*</sup></label>
                                    </div>
                                    <div>
                                        <input type="checkbox" name="cust_newsletter" id="cust_newsletter" value="1" @checked(old('cust_newsletter'))>
                                        <label for="cust_newsletter">Subscribe for newsletter</label>
                                    </div>
                                </div>
                                <div class="col-md-5 text-right">
                                    <button type="submit" name="button" id="registerSubmitBtn">Submit</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
        <!-- End Register -->
@endsection
@push('child-scripts')
<script type="text/javascript">
$(document).ready(function() {
	// Names: allow letters (any language), spaces, period, apostrophe and hyphen.
	// Cleans the value after any change (typing, paste, autofill, mobile keyboards).
	$('#cust_firstname, #cust_lastname').on('input', function () {
		var cleaned = this.value.replace(/[^\p{L}\s.'-]/gu, '');
		if (cleaned !== this.value) {
			var pos = this.selectionStart - (this.value.length - cleaned.length);
			this.value = cleaned;
			this.setSelectionRange(pos, pos);
		}
	});
	// Disable the button while the form is being submitted (prevents double registration).
	// The browser only fires "submit" after its built-in required/pattern checks pass.
	$('#registerform').on('submit', function (e) {
		if (!passwordsMatch()) {
			e.preventDefault();
			$('#cust_cpassword').focus();
			return;
		}
		setSubmitting(true);
	});

	// Mismatch message: shown on leaving either password box, gone as soon as they match
	$('#cust_password, #cust_cpassword').on('blur', function () {
		if ($('#cust_password').val() !== '' && $('#cust_cpassword').val() !== '') passwordsMatch();
	}).on('input', function () {
		if ($('#passerror').is(':visible')) passwordsMatch();
	});

	function passwordsMatch() {
		var match = $('#cust_password').val() === $('#cust_cpassword').val();
		$('#passerror').toggle(!match);
		return match;
	}

	// Re-enable if the user comes back to this page with the browser's Back button
	$(window).on('pageshow', function () {
		setSubmitting(false);
	});

	function setSubmitting(submitting) {
		$('#registerSubmitBtn').prop('disabled', submitting).text(submitting ? 'Submitting...' : 'Submit')
			.css({opacity: submitting ? 0.6 : '', cursor: submitting ? 'not-allowed' : ''});
	}

	// $('#cust_email').blur(function() {
	// 	checkEmailExists($('#cust_email').val());
	// });
	
	// $('#registerform').on('submit', function(e) {
	// 	e.preventDefault();
	// 	var pass = $('#cust_password').val();
	// 	var cpass = $('#cust_cpassword').val();		
	// 	if(pass != '' && cpass != '') {
	// 		if(pass != cpass) {
	// 			return false;
	// 		}
	// 	}
    //     checkEmailExists($('#cust_email').val(),true);
	// });	
});
function checkEmailExists(email, isFormSubmit = false){
    $.ajax({
        type: "POST",
        url: '{{ url("chkcustomerexist") }}',				
        data: {'id': 0, 'email': email},
        headers: {'X-CSRF-TOKEN': "{!! csrf_token() !!}"},		
        success: function(response) {
            if(response == 1) {				
                $('#emailerror').show();
                $('#allowsubmit').val('NO');
                if(isFormSubmit) return false;
            } else {
                $('#emailerror').hide();
                $('#allowsubmit').val('YES');
                if(isFormSubmit) $('#registerform').unbind('submit').submit();
            }
        },error: function(ts) {				
            console.log("Error:"+ts.responseText);  
        }
    });
}
</script>
@endpush