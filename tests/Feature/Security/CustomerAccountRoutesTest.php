<?php

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\Fixtures;

// PUT / DELETE /customer/{id} changed or deleted any customer by id, and GET /encryptpassword
// re-hashed a customer's password on every visit. All were removed.

it('does not let anyone change or delete a customer by id', function (bool $signedIn) {
    [$attacker, $victim] = array_map(fn ($name) => Fixtures::insert('customer_master', [
        'cust_email' => "$name@example.test", 'cust_username' => $name, 'cust_password' => 'x', 'cust_status' => 1,
    ]), ['attacker', 'victim']);
    $before = DB::table('customer_master')->where('cust_id', $victim)->first();

    if ($signedIn) {
        $this->actingAs(Customer::find($attacker), 'web');
    }
    $body = ['id' => $victim, 'cust_email' => 'taken@example.test', 'cust_password' => 'Hacked@123'];
    $this->put("/customer/$victim", $body)->assertStatus(405);
    $this->patch("/customer/$victim", $body)->assertStatus(405);
    $this->delete("/customer/$victim")->assertStatus(405);

    expect(DB::table('customer_master')->where('cust_id', $victim)->first())->toEqual($before);
})->with(['guest' => false, 'signed in' => true]);

it('has no public route that re-hashes passwords', function () {
    expect(collect(Route::getRoutes())->map->uri()->all())->not->toContain('encryptpassword');
});
