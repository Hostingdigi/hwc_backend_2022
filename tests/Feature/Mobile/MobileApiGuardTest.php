<?php

use App\Http\Middleware\GuardMobileAppApi;
use App\Mail\TemplateMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Support\Fixtures;

// Old (v1) app addresses: request limit per visitor, wrong password / OTP limits, OTP expiry, and the call log.

beforeEach(function () {
    Mail::fake();
    $this->logDir = sys_get_temp_dir() . '/mobile-api-' . uniqid();
    config(['logging.channels.mobile_api.path' => $this->logDir . '/mobile-api.log']);
    Log::forgetChannel('mobile_api');

    $this->customer = Fixtures::insert('customer_master', [
        'cust_username' => 'buyer', 'cust_email' => 'buyer@example.test', 'cust_firstname' => 'Tan',
        'cust_password' => Hash::make('Right1!'), 'cust_status' => 1,
    ]);
});

afterEach(function () {
    Log::forgetChannel('mobile_api');
    gc_collect_cycles(); // closes the log file (Windows)
    array_map('unlink', glob($this->logDir . '/*') ?: []);
    @rmdir($this->logDir);
});

function mobileApiLog($test): string
{
    return implode('', array_map('file_get_contents', glob($test->logDir . '/mobile-api-*.log') ?: []));
}

function requestOtp($test): string
{
    $test->postJson('/api/request-account-deactivate', ['customerid' => $test->customer])->assertJson(['response' => 'success']);

    return DB::table('account_deactivate_history')->where('user_id', $test->customer)->orderByDesc('id')->value('otp_number');
}

function sendOtp($test, string $otp)
{
    return $test->postJson('/api/verify-account-deactivate', ['customerid' => $test->customer, 'otp' => $otp]);
}

function changeAppPassword($test, string $old)
{
    return $test->postJson('/api/changecustomerpassword', ['customerid' => $test->customer, 'old_password' => $old, 'new_password' => 'New1!x']);
}

it('limits one visitor, counting the /api and root addresses together, without blocking others', function () {
    foreach (range(1, GuardMobileAppApi::PER_MINUTE) as $i) {
        $this->get(($i % 2 ? '/api' : '') . "/customerdata?id={$this->customer}")->assertOk();
    }

    $this->get("/api/customerdata?id={$this->customer}")->assertStatus(429)->assertJson(['response' => 'failed'])->assertHeader('Retry-After');
    $this->get("/customerdata?id={$this->customer}")->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get("/api/customerdata?id={$this->customer}")->assertOk();

    expect(mobileApiLog($this))->toContain('BLOCKED');
});

it('also limits per hour', function () {
    foreach (range(1, GuardMobileAppApi::PER_HOUR) as $i) {
        if ($i % GuardMobileAppApi::PER_MINUTE === 1) {
            $this->travel(61)->seconds();
        }
        $this->get('/customerdata?id=0')->assertOk();
    }
    $this->travel(61)->seconds();
    $this->get('/customerdata?id=0')->assertStatus(429);
    $this->travel(1)->hours();
    $this->get('/customerdata?id=0')->assertOk();
});

it('never blocks the payment steps', function () {
    foreach (range(1, GuardMobileAppApi::PER_MINUTE + 5) as $i) {
        $this->get('/updateorder?orderid=0&orderstatus=1')->assertOk();
    }
});

it('stops password guessing after 5 wrong old passwords, for 15 minutes', function () {
    foreach (range(1, 5) as $i) {
        changeAppPassword($this, "wrong{$i}")->assertJson(['message' => 'Invalid Old Password']);
    }
    changeAppPassword($this, 'Right1!')->assertOk()->assertJson(['response' => 'failed', 'message' => 'Too many wrong attempts. Please try again after 15 minutes.']);

    $this->travel(16)->minutes();
    changeAppPassword($this, 'Right1!')->assertJson(['response' => 'success', 'message' => 'Password Changed']);
});

it('stops login guessing after 5 wrong passwords, for 15 minutes', function (string $address) {
    $login = fn (string $username, string $password) => $this->postJson($address, compact('username', 'password'));

    // The username, the email and other IPs count for the same account
    foreach (['buyer', 'buyer@example.test', 'BUYER', 'buyer', 'buyer@example.test'] as $i => $name) {
        $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"]);
        $login($name, "wrong{$i}")->assertJson(['response' => 'failed', 'message' => 'Invalid Login Credentials']);
    }
    $login('buyer', 'Right1!')->assertOk()
        ->assertExactJson(['response' => 'failed', 'message' => 'Too many wrong attempts. Please try again after 15 minutes.', 'customerdata' => []]);
    $this->assertGuest('web');

    $this->travel(16)->minutes();
    $login('buyer', 'Right1!')->assertJson(['response' => 'success']);
})->with(['/api/customerlogin', '/customerlogin']);

it('starts counting again after a good login, and treats unknown names the same', function () {
    $login = fn (string $username, string $password) => $this->postJson('/api/customerlogin', compact('username', 'password'));

    foreach ([1, 2] as $round) {
        foreach (range(1, 4) as $i) {
            $login('buyer', 'wrong');
        }
        $login('buyer', 'Right1!')->assertJson(['response' => 'success']);
    }

    foreach (range(1, 5) as $i) {
        $login('nobody@example.test', 'wrong')->assertJson(['message' => 'Invalid Login Credentials']);
    }
    $login('nobody@example.test', 'wrong')->assertJson(['message' => 'Too many wrong attempts. Please try again after 15 minutes.']);
    $login('buyer', 'Right1!')->assertJson(['response' => 'success']);
});

it('deactivates the account with the right OTP', function () {
    sendOtp($this, requestOtp($this))->assertJson(['response' => 'success']);
    expect(DB::table('customer_master')->where('cust_id', $this->customer)->value('cust_status'))->toBe(0);
});

it('refuses an expired OTP and stops OTP guessing', function () {
    $otp = requestOtp($this);
    $this->travel(11)->minutes();
    sendOtp($this, $otp)->assertJson(['message' => 'Invalid OTP.']);

    $otp = requestOtp($this);
    foreach (range(1, 4) as $i) {
        sendOtp($this, '1')->assertJson(['message' => 'Invalid OTP.']);
    }
    sendOtp($this, $otp)->assertJson(['response' => 'failed', 'message' => 'Too many wrong attempts. Please try again after 15 minutes.']);
    expect(DB::table('customer_master')->where('cust_id', $this->customer)->value('cust_status'))->toBe(1);
});

it('emails at most 3 OTPs in 10 minutes', function () {
    foreach (range(1, 3) as $i) {
        requestOtp($this);
    }
    $this->postJson('/api/request-account-deactivate', ['customerid' => $this->customer])->assertJson(['response' => 'failed']);
    Mail::assertQueued(TemplateMail::class, 3);
});

it('refuses a blank email in forgot password', function (array $input) {
    Fixtures::insert('customer_master', ['cust_username' => null, 'cust_email' => 'nouser@example.test', 'cust_status' => 1]);

    $this->postJson('/api/customerforgotpassword', $input)->assertOk()->assertExactJson(['response' => 'failed', 'message' => 'Invalid Email']);
    Mail::assertNothingOutgoing();
})->with(['missing' => [[]], 'empty' => [['email' => '']], 'spaces' => [['email' => '  ']], 'list' => [['email' => ['a']]]]);

it('logs who asked for what, without passwords, OTPs or full emails', function () {
    $this->withHeaders(['User-Agent' => "TestPhone\nfake line"]);
    changeAppPassword($this, 'SecretOld9!');
    $this->postJson('/customerlogin', ['username' => 'buyer@example.test', 'password' => 'SecretLogin9!']);
    sendOtp($this, '987654');
    $this->get('/orderinfo?orderid=4321%0Afake%5Cnline');

    $log = mobileApiLog($this);
    expect($log)->toContain('127.0.0.1', 'POST /api/changecustomerpassword', '"customerid":"' . $this->customer . '"', 'Invalid Old Password',
        'POST /customerlogin', 'bu***@example.test', 'GET /orderinfo', '"orderid":"4321 fake line"', 'TestPhone')
        ->not->toContain('SecretOld9!')->not->toContain('SecretLogin9!')->not->toContain('987654')->not->toContain('buyer@example.test');
    expect(substr_count(trim($log), "\n"))->toBe(3); // one line per call
});

it('guards every v1 address that works on a customer or order number', function () {
    $names = ['customerdata', 'updatecustomerdata', 'changecustomerpassword', 'customerforgotpassword', 'customerlogin', 'orderlist', 'orderinfo',
        'quotationlist', 'makerepayment', 'paypalpayment', 'cancelorder', 'addwishlist', 'removefromwishlist', 'mywishlist',
        'request-account-deactivate', 'verify-account-deactivate', 'updateorder', 'successorder', 'createorder'];

    $open = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array(preg_replace('#^api/#', '', $route->uri()), $names, true))
        ->reject(fn ($route) => str_contains(implode(' ', $route->gatherMiddleware()), 'mobile.guard'))
        ->map->uri()->values()->all();

    expect($open)->toBe([]);
});
