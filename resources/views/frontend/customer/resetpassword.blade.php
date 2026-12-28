@extends('layouts.app')
@section('content')

<section id="breadcrumbs" class="breadcrumbs">
      <div class="container">

        <ol>
          <li><a href="{{ url('/') }}">Home</a></li>
		  <li><div class="pageheading">Reset Password</div></li>
        </ol>
      </div>
    </section>

	@includeIf('frontend.messages')
		
    <!-- Login Section Begin -->
	<section class="login">
            <div class="container">
                <div class="row">
                    <div class="col-md-6">
                        <div class="n-customer">
                            <h5>New User</h5>
                            <p>Register with us for future convenience:
							<ul class="marlef50"><li>Buy online</li>
							<li>Access your order history</li>
							<li>Be informed on new promotions and offers</li></ul></p>
                            <a href="{{ url('/register') }}" class="redbtn">Create an Account</a>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="r-customer">
                            <h5>Reset Password</h5>
							
                            <form action="{{ url('/updateresetpassword') }}" method="POST" onsubmit="return validateform();">
								@csrf
								<input type="hidden" name="token" value="{{ $token }}">
								<input type="hidden" name="email" value="{{ $email }}">
							  <div class="row">
								
								<div class="col-6">
								  <div class="form-group">
									<label for="cust_lastname">
									  New Password *
									</label>
									<input class="form-control form-control-sm" name="new_password" id="new_password" type="password" placeholder="New Password" required pattern="{{ \App\Rules\StrongPassword::HTML_PATTERN }}" title="{{ \App\Rules\StrongPassword::MESSAGE }}">
									<small class="form-text text-muted">{{ \App\Rules\StrongPassword::MESSAGE }}</small>
								  </div>

								</div>
								<div class="col-6"></div>
								<div class="col-6">
								  <div class="form-group">
									<label for="cust_lastname">
									  Confirm Password *
									</label>
									<input class="form-control form-control-sm" name="confirm_password" id="confirm_password" type="password" placeholder="Confirm Password" required>
								  </div>

								</div>
								<div class="col-6"></div>
								<div class="col-12" id="passerror" style="display:none; color:red; padding-bottom:20px;">New Password and Confirm Password Mismatch!</div>
								<div class="col-12">

								  <!-- Button -->
								  <button class="redbtn" type="submit" id="resetPasswordBtn">Submit</button>

								</div>
							  </div>
							</form>
                        </div>
                    </div>
                </div>
            </div>
        </section>	
@endsection
@push('child-scripts')
<script type="text/javascript">
function validateform() {
	var newpass = $('#new_password').val();
	var confirmpass = $('#confirm_password').val();
	if(newpass != confirmpass) {
		$('#passerror').show();
		return false;
	}
	$('#passerror').hide();
	setSubmitting(true);
	return true;
}

function setSubmitting(submitting) {
	$('#resetPasswordBtn').prop('disabled', submitting).text(submitting ? 'Submitting...' : 'Submit')
		.css({opacity: submitting ? 0.6 : '', cursor: submitting ? 'not-allowed' : ''});
}

// Back button: the browser can restore the page with the button still disabled
window.addEventListener('pageshow', function () {
	setSubmitting(false);
});
</script>
@endpush