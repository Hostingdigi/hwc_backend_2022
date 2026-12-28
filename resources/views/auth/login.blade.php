@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'Login'])
@includeIf('frontend.messages')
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
                    <a href="{{ url('register') }}" class="redbtn">Create an Account</a>
                </div>
            </div>
            <div class="col-md-6">
                <div class="r-customer">
                    <h5>Registered Customer</h5>
                    <p>If you have an account with us, please log in.</p>
                    <form action="{{ route('logincheck') }}" name="login_frm" id="loginform" method="post">
                        @csrf                        
                        <div class="emal">
                            <label>User name or email address</label>
                            <input type="text" name="username" id="username" value="{{ old('username') }}" required>
                        </div>
                        <div class="pass">
                            <label>Password</label>
                            <input type="password" name="password" id="password" required>
                        </div>
                        <div class="d-flex justify-content-between nam-btm">
                            <div>
                                <input type="checkbox" name="rememberme" id="rmme">
                                <label for="rmme">Remember Me</label>
                            </div>
                            <div>
                                <a href="{{ url('forgotpassword') }}">Forgot password?</a>
                            </div>
                        </div>
                        <button type="submit" name="button" id="loginSubmitBtn" class="redbtn">Log In</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
@push('child-scripts')
<script type="text/javascript">
$(document).ready(function() {
	// Disable the button while logging in (prevents double submit).
	// The browser only fires "submit" after its built-in required checks pass.
	$('#loginform').on('submit', function () {
		$('#loginSubmitBtn').prop('disabled', true).text('Logging in...').css({ opacity: 0.6, cursor: 'not-allowed' });
	});

	// Re-enable if the user comes back to this page with the browser's Back button
	$(window).on('pageshow', function () {
		$('#loginSubmitBtn').prop('disabled', false).text('Log In').css({ opacity: '', cursor: '' });
	});
});
</script>
@endpush
