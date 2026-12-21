<?php

use App\Models\Admin;
use App\Models\PaymentMethods;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Payment Methods (module 27): the gateway rows and their keys.

const PMM_URL = '/admin/paymentmethods';

function pmmRow(array $attrs): PaymentMethods
{
    Fixtures::insert('paymentmethods', $attrs + ['type' => 1, 'status' => 1, 'payment_mode' => 'test', 'email' => '']);

    return PaymentMethods::find($attrs['Id']);
}

function pmmPayload(array $overrides = []): array
{
    return $overrides + ['payment_name' => 'Debit / Credit Card', 'payment_mode' => 'live', 'status' => '1'];
}

beforeEach(function () {
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'Root', 'username' => 'root-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => 0,
    ])), 'admin');

    $this->stripe = pmmRow(['Id' => 3, 'payment_name' => 'Debit / Credit Card', 'payment_mode' => 'live',
        'api_key' => 'pk_live_PUBLIC', 'api_signature' => 'sk_live_SECRETVALUE1234', 'webhook_secret' => 'whsec_HOOKSECRET9876',
        'test_api_key' => 'pk_test_PUBLIC', 'test_api_signature' => 'sk_test_TESTSECRET5555']);
    $this->paypal = pmmRow(['Id' => 6, 'payment_name' => 'Paypal', 'api_key' => 'paypal-client', 'api_signature' => 'paypal-SECRET-abcd']);
    $this->atome = pmmRow(['Id' => 7, 'payment_name' => 'Atome', 'status' => 0, 'testing_url' => 'https://api.apaylater.net/v2']);
    $this->apple = pmmRow(['Id' => 101, 'payment_name' => 'ApplePay', 'type' => 2, 'payment_mode' => null]);
});

it('lists the methods with S.NO, search and status filter, and no Add or Delete', function () {
    $this->get(PMM_URL)->assertOk()
        ->assertSee('S.NO')->assertSeeInOrder(['Debit / Credit Card', 'Paypal', 'Atome', 'ApplePay'])
        ->assertSee('iOS app (Apple Pay)')->assertSee('Uses Debit / Credit Card')
        ->assertDontSee('/admin/paymentmethods/create', false)->assertDontSee('destroy');

    $this->get(PMM_URL . '?search=pay')->assertSee('Paypal')->assertSee('ApplePay')->assertDontSee('Atome');
    $this->get(PMM_URL . '?status=0')->assertSee('Atome')->assertDontSee('Paypal');
});

it('has no add or delete routes', function () {
    $this->get(PMM_URL . '/create')->assertStatus(405);
    $this->post(PMM_URL, pmmPayload())->assertStatus(405);
    $this->delete(PMM_URL . '/3')->assertStatus(405);

    expect(PaymentMethods::count())->toBe(4);
});

it('has no destroy link route', function () {
    $this->withoutExceptionHandling();
    $this->post(PMM_URL . '/3/destroy');
})->throws(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);

it('never sends saved secrets to the edit page', function () {
    $this->get(PMM_URL . '/3/edit')->assertOk()
        ->assertSee('pk_live_PUBLIC')->assertSee('Saved (ends 1234)')
        ->assertDontSee('sk_live_SECRETVALUE1234')->assertDontSee('whsec_HOOKSECRET9876')->assertDontSee('sk_test_TESTSECRET5555');

    $this->get(PMM_URL . '/6/edit')->assertOk()
        ->assertSee('Client ID')->assertDontSee('paypal-SECRET-abcd')
        ->assertDontSee('name="live_url"', false); // PayPal's address is fixed
});

it('keeps a secret left empty and saves the new ones', function () {
    $this->put(PMM_URL . '/3', pmmPayload(['api_key' => 'pk_live_NEW', 'api_signature' => '', 'webhook_secret' => 'whsec_NEW']))
        ->assertRedirect(PMM_URL)->assertSessionHasNoErrors();

    $row = $this->stripe->fresh();
    expect($row->api_key)->toBe('pk_live_NEW')
        ->and($row->api_signature)->toBe('sk_live_SECRETVALUE1234')
        ->and($row->webhook_secret)->toBe('whsec_NEW');
});

it('refuses a test key in a live field', function () {
    $this->put(PMM_URL . '/3', pmmPayload(['api_signature' => 'sk_test_WRONG']))
        ->assertSessionHasErrors('api_signature');

    expect($this->stripe->fresh()->api_signature)->toBe('sk_live_SECRETVALUE1234');
});

it('validates the fields', function (array $payload, string $error) {
    $this->put(PMM_URL . '/7', pmmPayload($payload + ['payment_name' => 'Atome']))->assertSessionHasErrors($error);
})->with([
    'name required' => [['payment_name' => ''], 'payment_name'],
    'name too long' => [['payment_name' => str_repeat('x', 51)], 'payment_name'],
    'bad mode' => [['payment_mode' => 'prod'], 'payment_mode'],
    'bad status' => [['status' => '2'], 'status'],
    'API URL' => [['live_url' => 'not a url'], 'live_url'],
]);

it('saves without a new logo and refuses a non-image', function () {
    Storage::fake('uploads');

    $this->put(PMM_URL . '/6', pmmPayload(['payment_name' => 'PayPal', 'status' => '0', 'ExistPaymentImage' => '../../evil.php']))
        ->assertSessionHasNoErrors();
    expect($this->paypal->fresh())->payment_name->toBe('PayPal')->status->toBe(0)->payment_logo->toBeNull();

    $this->put(PMM_URL . '/6', pmmPayload(['payment_logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))
        ->assertSessionHasErrors('payment_logo');

    $this->put(PMM_URL . '/6', pmmPayload(['payment_logo' => UploadedFile::fake()->image('paypal.png')]))->assertSessionHasNoErrors();
    $logo = $this->paypal->fresh()->payment_logo;
    expect($logo)->toEndWith('.png');
    Storage::disk('uploads')->assertExists('images/' . $logo);
});

it('edits an app wallet without keys or a mode', function () {
    $this->get(PMM_URL . '/101/edit')->assertOk()
        ->assertSee('no keys of its own')->assertDontSee('name="payment_mode"', false);

    $this->put(PMM_URL . '/101', ['payment_name' => 'Apple Pay', 'status' => '0', 'payment_mode' => 'live', 'api_key' => 'x'])
        ->assertSessionHasNoErrors();

    expect($this->apple->fresh())->payment_name->toBe('Apple Pay')->status->toBe(0)
        ->payment_mode->toBeNull()->api_key->toBeNull();
});

it('updates the row in the URL, not the hidden id', function () {
    $this->put(PMM_URL . '/6', pmmPayload(['id' => 3, 'payment_name' => 'PayPal']))->assertSessionHasNoErrors();

    expect($this->paypal->fresh()->payment_name)->toBe('PayPal')
        ->and($this->stripe->fresh()->payment_name)->toBe('Debit / Credit Card');
});

it('logs the changed field names, not the values', function () {
    Log::spy();

    $this->put(PMM_URL . '/3', pmmPayload(['api_signature' => 'sk_live_BRANDNEW']))->assertRedirect(PMM_URL)->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => $message === 'Payment method updated'
        && $context['fields'] === ['api_signature'] && !str_contains(json_encode($context), 'BRANDNEW'));
});

it('flips the stored status, whatever the link says', function () {
    $this->post(PMM_URL . '/7/1/updatestatus')->assertRedirect(PMM_URL);
    expect($this->atome->fresh()->status)->toBe(1);

    $this->post(PMM_URL . '/7/0/updatestatus');
    expect($this->atome->fresh()->status)->toBe(0);
});

it('checks the Edit and Status rights', function () {
    $role = Fixtures::insert('role_rights', ['role_name' => 'Viewer', 'rights' => '27']);
    $this->actingAs(Admin::find(Fixtures::insert('admins', [
        'name' => 'V', 'username' => 'viewer-' . uniqid(), 'designation' => '', 'password' => Hash::make('x'), 'priority' => $role,
    ])), 'admin');

    $this->get(PMM_URL)->assertOk()->assertDontSee('/edit"', false)->assertDontSee('chkupdatestatus(3');
    $this->get(PMM_URL . '/3/edit')->assertForbidden();
    $this->put(PMM_URL . '/3', pmmPayload())->assertForbidden();
    $this->post(PMM_URL . '/7/0/updatestatus')->assertForbidden();
});

it('gives 404 for a missing method', function () {
    $this->withoutExceptionHandling();
    $this->get(PMM_URL . '/999/edit');
})->throws(Illuminate\Database\Eloquent\ModelNotFoundException::class);
