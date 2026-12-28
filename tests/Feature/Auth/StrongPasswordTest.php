<?php

use App\Models\Customer;
use App\Rules\StrongPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\Support\Fixtures;

// App\Rules\StrongPassword on register, change password and reset password.

beforeEach(function () {
    Mail::fake();
    Fixtures::insert('settings', ['id' => 1, 'company_name' => 'HardwareCity', 'admin_email' => 'admin@example.test']);
    $this->customer = Customer::find(Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_username' => 'buyer',
        'cust_password' => Hash::make('Old@pass1'), 'cust_status' => 1, 'password_reset_count' => 0]));
});

dataset('weak passwords', [
    'too short' => 'Ab@12', 'no capital' => 'abc@123', 'no number' => 'Abc@def', 'no special character' => 'Abc1234',
    'a space is not special' => 'Abc 1234', 'too long' => 'Ab@1' . str_repeat('x', 47),
]);

it('refuses a weak password when registering', function ($password) {
    $data = ['cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow', 'cust_countrycode' => '65', 'cust_phone' => '91234567',
        'cust_address1' => '1 Road', 'cust_zip' => '520237', 'howyouknow' => 'Google', 'cust_email' => 'new@example.test',
        'cust_password' => $password, 'cust_cpassword' => $password, 'cust_terms_agreed' => '1'];

    $this->from('/register')->post('/register', $data)->assertRedirect('/register')->assertSessionHasErrors(['cust_password' => StrongPassword::MESSAGE]);
    // The old form's address (needs a sign-in now)
    $this->actingAs($this->customer, 'web')->post('/customer', $data)->assertSessionHasErrors(['cust_password' => StrongPassword::MESSAGE]);

    expect(Customer::where('cust_email', 'new@example.test')->exists())->toBeFalse();
})->with('weak passwords');

it('refuses a weak password when changing it', function ($password) {
    $this->actingAs($this->customer, 'web')
        ->post('/update/password', ['old_password' => 'Old@pass1', 'new_password' => $password, 'confirm_password' => $password])
        ->assertSessionHas('failure', StrongPassword::MESSAGE);

    expect(Hash::check('Old@pass1', $this->customer->fresh()->cust_password))->toBeTrue();
})->with('weak passwords');

it('refuses a weak password when resetting it, and the link still works after', function ($password) {
    $reset = ['token' => Password::broker('customers')->createToken($this->customer), 'email' => 'buyer@example.test'];

    $this->post('/updateresetpassword', $reset + ['new_password' => $password, 'confirm_password' => $password])
        ->assertSessionHasErrors(['new_password' => StrongPassword::MESSAGE]);
    expect(Hash::check('Old@pass1', $this->customer->fresh()->cust_password))->toBeTrue();

    $this->post('/updateresetpassword', $reset + ['new_password' => 'Ab@123', 'confirm_password' => 'Ab@123'])->assertRedirect('/login');
    expect(Hash::check('Ab@123', $this->customer->fresh()->cust_password))->toBeTrue();
})->with('weak passwords');

it('changes the password to a strong one', function () {
    $this->actingAs($this->customer, 'web')
        ->post('/update/password', ['old_password' => 'Old@pass1', 'new_password' => 'New#2026', 'confirm_password' => 'New#2026'])
        ->assertSessionHas('success');

    expect(Hash::check('New#2026', $this->customer->fresh()->cust_password))->toBeTrue();
});

it('shows the rule on all three forms', function () {
    $pattern = 'pattern="' . e(StrongPassword::HTML_PATTERN) . '"';

    foreach (['/register', \App\Services\PasswordResets::linkFor($this->customer)] as $uri) {
        $this->get($uri)->assertOk()->assertSee($pattern, false)->assertSee(StrongPassword::MESSAGE);
    }
    $this->actingAs($this->customer, 'web')->get('/changepassword')->assertOk()->assertSee($pattern, false)->assertSee(StrongPassword::MESSAGE);
});
