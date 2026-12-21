<?php

use App\Models\Admin;
use App\Models\PaymentSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Payment Configuration (module 26): the single paymentsettings row.

const PSET_URL = '/admin/payment_settings';

function psetPayload(array $overrides = []): array
{
    $payload = [
        'currency_type' => ' sgd ', 'quotation_expiry_day' => '7', 'free_shipping_amount' => '120',
        'local_free_shipping_msg' => 'Top up ${amount} for free local delivery',
        'international_free_shipping_msg' => 'Top up ${amount} for free international delivery',
        'self_collection_note' => ' Collect at Ubi ', 'fuelcharge_percentage' => '36', 'discount_percentage' => '0',
        'promo_discount_percentage' => '40', 'min_package_fee' => '3',
    ];
    foreach (PaymentSettings::BOX_FEES as $size => $column) {
        $payload[$column] = '2';
    }

    return $overrides + $payload;
}

beforeEach(function () {
    DB::table('paymentsettings')->delete();
    Fixtures::insert('paymentsettings', [
        'id' => 1, 'paypal_url' => 'https://paypal.example', 'paypal_email' => 'pay@example.com', 'paypal_max_amount' => 20000,
        'auth_max_amount' => 50, 'shipping_cost' => 45, 'currency_type' => 'SGD', 'quotation_expiry_day' => 7, 'discount_percentage' => 0,
        'promo_discount_percentage' => 40, 'fuelcharge_percentage' => 36,
    ]);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');
});

it('shows the settings the site uses, grouped, without the unused PayPal fields', function () {
    $this->get(PSET_URL)->assertOk()
        ->assertSeeInOrder(['General', 'Currency Type', 'Free shipping', 'Self Collection Note', 'Charges', 'Packaging Fee (XXS)', 'Discounts'])
        ->assertDontSee('pay@example.com')->assertDontSee('name="paypal_url"', false);
});

it('saves the settings, tidied, keeps the unused columns and logs the changes', function () {
    Log::spy();

    $this->put(PSET_URL . '/1', psetPayload(['promo_discount_percentage' => '35']))
        ->assertRedirect(PSET_URL)->assertSessionHasNoErrors();

    $row = DB::table('paymentsettings')->where('id', 1)->first();
    expect($row->currency_type)->toBe('SGD')
        ->and($row->self_collection_note)->toBe('Collect at Ubi')
        ->and((int) $row->promo_discount_percentage)->toBe(35)
        ->and((float) $row->XXS_package_fee)->toBe(2.0)
        ->and($row->paypal_email)->toBe('pay@example.com')
        ->and((float) $row->shipping_cost)->toBe(45.0);

    Log::shouldHaveReceived('info')->with('Payment settings updated', Mockery::on(
        fn ($context) => $context['changes']['promo_discount_percentage'] === ['from' => 40, 'to' => 35] && !isset($context['changes']['fuelcharge_percentage'])
    ));
});

it('refuses invalid input', function (array $overrides, string $field) {
    $this->put(PSET_URL . '/1', psetPayload($overrides))->assertSessionHasErrors($field);

    expect((int) DB::table('paymentsettings')->value('promo_discount_percentage'))->toBe(40);
})->with([
    'currency not 3 letters' => [['currency_type' => 'S$'], 'currency_type'],
    'no expiry' => [['quotation_expiry_day' => ''], 'quotation_expiry_day'],
    'expiry 0 days' => [['quotation_expiry_day' => '0'], 'quotation_expiry_day'],
    'negative free shipping' => [['free_shipping_amount' => '-1'], 'free_shipping_amount'],
    'message without {amount}' => [['local_free_shipping_msg' => 'Free delivery soon'], 'local_free_shipping_msg'],
    'fuel over 100%' => [['fuelcharge_percentage' => '101'], 'fuelcharge_percentage'],
    'discount with decimals' => [['discount_percentage' => '5.5'], 'discount_percentage'],
    'discount over 100' => [['promo_discount_percentage' => '150'], 'promo_discount_percentage'],
    'box fee not a number' => [['M_package_fee' => 'abc'], 'M_package_fee'],
]);

it('lets a role with only the module view the settings but not save them', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '26']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(PSET_URL)->assertOk()->assertSee('You can view these settings but not change them.')->assertDontSee('>Save</button>', false);
    $this->put(PSET_URL . '/1', psetPayload())->assertForbidden();
});

it('reads the settings once per request, and again after a save', function () {
    DB::enableQueryLog();
    PaymentSettings::current();
    PaymentSettings::current();
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'paymentsettings'))->count())->toBe(1);

    PaymentSettings::current()->forceFill(['promo_discount_percentage' => 12])->save();
    expect((int) PaymentSettings::current()->promo_discount_percentage)->toBe(12);
});
