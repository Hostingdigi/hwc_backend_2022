<?php

use App\Models\Customer;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;

// Storefront registration (Auth\RegisterController@register)

beforeEach(function () {
    Mail::fake();
    Fixtures::insert('settings', ['id' => 1, 'company_name' => 'HardwareCity', 'admin_email' => 'admin@example.test']);
});

function registration(array $overrides = []): array
{
    return $overrides + [
        'cust_firstname' => 'Tan', 'cust_lastname' => 'Ah Kow', 'cust_countrycode' => '65', 'cust_phone' => '91234567',
        'cust_address1' => '1 Road', 'cust_zip' => '520237', 'howyouknow' => 'Google', 'cust_email' => 'tan@example.test',
        'cust_password' => 'Secret@123', 'cust_cpassword' => 'Secret@123', 'cust_terms_agreed' => '1',
    ];
}

it('registers a customer', function () {
    $this->post('/register', registration())->assertRedirect('login')->assertSessionHasNoErrors();

    $customer = Customer::where('cust_email', 'tan@example.test')->sole();
    expect($customer->cust_zip)->toBe('520237')
        ->and((int) $customer->cust_status)->toBe(1);
});

it('saves the postal code as digits, dropping spaces and dashes', function () {
    $this->post('/register', registration(['cust_zip' => ' 520-237 ']))->assertRedirect('login')->assertSessionHasNoErrors();

    expect(Customer::where('cust_email', 'tan@example.test')->value('cust_zip'))->toBe('520237');
});

it('refuses a postal code that is not 3 to 10 digits', function (string $zip) {
    $this->from('/register')->post('/register', registration(['cust_zip' => $zip]))
        ->assertRedirect('/register')
        ->assertSessionHasErrors(['cust_zip' => 'Please enter a valid postal code (3 to 10 digits).']);

    expect(Customer::count())->toBe(0);
})->with(['letters' => 'S357920', 'uk style' => 'BT70 1NE', 'too short' => '12', 'too long' => '12345678901']);

it('requires a postal code', function () {
    $this->from('/register')->post('/register', registration(['cust_zip' => '  ']))->assertSessionHasErrors('cust_zip');
});
