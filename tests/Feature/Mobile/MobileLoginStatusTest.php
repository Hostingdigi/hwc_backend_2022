<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// App login (v1 /api/customerlogin): an in-active or deleted customer with the right password is told
// why; the response keeps the v1 format the live app reads.

beforeEach(function () {
    $this->customer = Fixtures::insert('customer_master', [
        'cust_username' => 'buyer', 'cust_email' => 'buyer@example.test', 'cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow',
        'cust_password' => Hash::make('right-password'), 'cust_status' => 1,
    ]);
});

function appLogin($test, string $password = 'right-password', string $username = 'buyer@example.test')
{
    return $test->postJson('/api/customerlogin', ['username' => $username, 'password' => $password]);
}

it('logs an active customer in as before', function () {
    appLogin($this)->assertOk()->assertJson(['response' => 'success', 'message' => 'successfully login'])
        ->assertJsonPath('customerdata.cust_id', $this->customer);
});

it('tells an in-active or deleted customer why, in the same response format', function (int $status, string $message) {
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['cust_status' => $status]);

    appLogin($this)->assertOk()
        ->assertExactJson(['response' => 'failed', 'message' => __($message), 'customerdata' => []]);
    $this->assertGuest('web');
})->with([
    'in-active' => [0, 'messages.account_inactive'],
    'deleted' => [2, 'messages.account_deleted'],
]);

it('gives the generic message for a wrong password, whatever the status', function (int $status) {
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['cust_status' => $status]);

    appLogin($this, 'wrong')->assertOk()->assertJson(['response' => 'failed', 'message' => 'Invalid Login Credentials']);
})->with(['active' => 1, 'in-active' => 0, 'deleted' => 2]);

it('gives the generic message for an unknown user', function () {
    appLogin($this, 'right-password', 'nobody@example.test')->assertJson(['response' => 'failed', 'message' => 'Invalid Login Credentials']);
});

it('does not fail on an in-active record with an old non-bcrypt password', function () {
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['cust_status' => 0, 'cust_password' => md5('right-password')]);

    appLogin($this)->assertOk()->assertJson(['response' => 'failed', 'message' => 'Invalid Login Credentials']);
});
