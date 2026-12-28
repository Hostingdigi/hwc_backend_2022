@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['child_page' => 'Change Password', 'page_title' => 'My Account'])
 <!-- MyAccount -->
       <section class="pt-7 pb-12">
      <div class="container">
        @includeIf('includes.alerts')
        <div class="row">
          <div class="col-12 text-center">
            <!-- Heading -->
            <h3 class="mb-10">Change Password</h3>
          </div>
        </div>
        <div class="row">
            @includeIf('frontend.customer.leftnav')
			
          <div class="col-12 col-md-9 col-lg-8 offset-lg-1">
            <!-- Form -->
            <form action="{{ url('update/password') }}" method="POST" onsubmit="return validateform();">
				      @csrf
              <div class="row">
                <div class="col-6">
                  <!-- Email -->
                  <div class="form-group">
                    <label for="old_password">
                      Old Password <sup class="font-weight-bold" style="color: red;">*</sup>
                    </label>
                    <input class="form-control form-control-sm mb-0" name="old_password" id="old_password" type="password" placeholder="Old Password" value="{{ old('old_password') }}" required>
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-6">
                  <div class="form-group">
                    <label for="cust_lastname">
                      New Password <sup class="font-weight-bold" style="color: red;">*</sup>
                    </label>
                    <input class="form-control form-control-sm mb-0" name="new_password" id="new_password" type="password" placeholder="New Password" value="{{ old('new_password') }}" required pattern="{{ \App\Rules\StrongPassword::HTML_PATTERN }}" title="{{ \App\Rules\StrongPassword::MESSAGE }}">
                    <small class="form-text text-muted">{{ \App\Rules\StrongPassword::MESSAGE }}</small>
                  </div>
                </div>
              </div>

              <div class="row">
				        <div class="col-6">
                  <div class="form-group">
                    <label for="cust_lastname">
                      Confirm Password <sup class="font-weight-bold" style="color: red;">*</sup>
                    </label>
                    <input class="form-control form-control-sm mb-0" name="confirm_password" id="confirm_password" type="password" placeholder="Confirm Password" value="{{ old('confirm_password') }}" required>
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-12" id="passerror" style="display:none; color:red; padding-bottom:20px;">{{__('messages.change_password')}}</div>
                <div class="col-12">
                  <!-- Button -->
                  <button class="redbtn" type="submit" id="changePasswordBtn">Submit</button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    </section>
        <!-- End MyAccount -->

@if(session('success'))
    <!-- Success overlay: shown before redirecting to logout -->
    <div id="pwdSuccessOverlay" class="pwd-overlay">
      <div class="pwd-overlay-box">
        <div class="pwd-spinner"></div>
        <h5 class="mt-4 mb-2">Password Changed Successfully</h5>
        <p class="mb-0">{{ session('success') }}</p>
        <p class="mb-0 text-muted"><small>Logging you out, please sign in again with your new password...</small></p>
      </div>
    </div>
@endif
@endsection

@push('child-scripts')
<style>
  .pwd-overlay {
    position: fixed; inset: 0; z-index: 99999;
    background: rgba(0, 0, 0, 0.6);
    display: flex; align-items: center; justify-content: center;
    padding: 16px;
  }
  .pwd-overlay-box {
    background: #fff; border-radius: 8px; padding: 32px 28px;
    max-width: 420px; width: 100%; text-align: center;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
  }
  .pwd-spinner {
    width: 48px; height: 48px; margin: 0 auto;
    border: 4px solid #eee; border-top-color: #f5fb01;
    border-radius: 50%; animation: pwd-spin 0.8s linear infinite;
  }
  @keyframes pwd-spin { to { transform: rotate(360deg); } }
</style>
<script type="text/javascript">
function validateform() {
	var newpass = $('#new_password').val();
	var confirmpass = $('#confirm_password').val();
	if(newpass != confirmpass) {
		$('#passerror').show();
		return false;
	}
	$('#passerror').hide();
	// Prevent double submit and show saving state
	setSaving(true);
	return true;
}

function setSaving(saving) {
	$('#changePasswordBtn').prop('disabled', saving).text(saving ? 'Saving...' : 'Submit')
		.css({opacity: saving ? 0.6 : '', cursor: saving ? 'not-allowed' : ''});
}

// Back button: the browser can restore the page with the button still disabled
window.addEventListener('pageshow', function () {
	setSaving(false);
});
@if(session('success'))
  setTimeout(function () {
    window.location.href = "{{ url('logout') }}";
  }, 3000);
@endif
</script>
@endpush