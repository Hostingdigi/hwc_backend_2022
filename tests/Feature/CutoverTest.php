<?php

use App\Models\SMS;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// Phase 5 cutover tooling: preflight checks, scrubbing a production copy for staging. See docs/cutover.md.

// The original mobile API stays at /api (it is being optimised, not retired).
it('serves the original mobile API on both copies without deprecation headers', function () {
    $body = (string) app(\App\Http\Controllers\CommonMobileController::class)->allcountries()->getContent();

    foreach (['/api/allcountries', '/allcountries', '/api/mobileversions'] as $uri) {
        $response = $this->get($uri)->assertOk()->assertHeaderMissing('Deprecation')->assertHeaderMissing('Sunset');
        expect($response->headers->get('Link'))->toBeNull();
    }
    expect($this->get('/api/allcountries')->getContent())->toBe($body);
});

describe('app:preflight', function () {
    beforeEach(function () {
        DB::table('paymentmethods')->delete();
    });

    it('fails when a gateway outside production is live, so staging cannot take real payments', function () {
        Fixtures::insert('paymentmethods', ['Id' => 3, 'payment_name' => 'Card', 'status' => 1, 'payment_mode' => 'live',
            'api_key' => 'pk', 'api_signature' => 'sk']);

        $this->artisan('app:preflight')->assertFailed()
            ->expectsOutputToContain('staging would take real payments');
    });

    it('passes on a test-mode staging setup', function () {
        Fixtures::insert('paymentmethods', ['Id' => 3, 'payment_name' => 'Card', 'status' => 1, 'payment_mode' => 'test',
            'test_api_key' => 'pk_test', 'test_api_signature' => 'sk_test']);

        $this->artisan('app:preflight')->assertSuccessful()->expectsOutputToContain('All checks passed');
    });

    it('in production, fails on debug mode, test gateways and a missing Stripe webhook secret', function () {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'services.stripe.webhook_secret' => '']);
        Fixtures::insert('paymentmethods', ['Id' => 3, 'payment_name' => 'Card', 'status' => 1, 'payment_mode' => 'test',
            'test_api_key' => 'pk_test', 'test_api_signature' => 'sk_test']);

        $this->artisan('app:preflight')->assertFailed()
            ->expectsOutputToContain('error pages show code')
            ->expectsOutputToContain('payments go to the test gateway')
            ->expectsOutputToContain('STRIPE_WEBHOOK_SECRET empty');
    });

    it('sees the cron through the scheduled heartbeat', function () {
        Cache::forget('scheduler:last_run');
        $this->artisan('app:preflight')->expectsOutputToContain('never ran');

        Artisan::call('app:heartbeat');
        $this->artisan('app:preflight')->expectsOutputToContain('last ran');
    });
});

describe('app:scrub-staging', function () {
    beforeEach(function () {
        $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'real.person@gmail.com', 'cust_status' => 1]);
        $this->order = Fixtures::insert('order_master', ['ship_email' => 'real.person@gmail.com', 'bill_email' => 'boss@company.sg']);
        DB::table('paymentmethods')->delete();
        Fixtures::insert('paymentmethods', ['Id' => 3, 'payment_name' => 'Card', 'status' => 1, 'payment_mode' => 'live']);
        DB::table('password_resets')->insert(['email' => 'real.person@gmail.com', 'token' => 'x', 'created_at' => now()]);
    });

    it('switches gateways to test and makes customer addresses undeliverable', function () {
        $this->artisan('app:scrub-staging', ['--force' => true])->assertSuccessful();

        expect(DB::table('paymentmethods')->where('Id', 3)->value('payment_mode'))->toBe('test')
            ->and(DB::table('customer_master')->where('cust_id', $this->customer)->value('cust_email'))
            ->toBe("customer_master-{$this->customer}-cust_email@example.invalid")
            ->and(DB::table('order_master')->where('order_id', $this->order)->value('bill_email'))->toEndWith('@example.invalid')
            ->and(DB::table('order_master')->where('order_id', $this->order)->value('ship_email'))->toEndWith('@example.invalid')
            ->and(DB::table('password_resets')->count())->toBe(0);

        // running it twice changes nothing more
        $this->artisan('app:scrub-staging', ['--force' => true])->assertSuccessful();
        expect(DB::table('customer_master')->where('cust_id', $this->customer)->value('cust_email'))
            ->toBe("customer_master-{$this->customer}-cust_email@example.invalid");
    });

    it('refuses to run in production', function () {
        $this->app['env'] = 'production';

        $this->artisan('app:scrub-staging', ['--force' => true])->assertFailed();

        expect(DB::table('customer_master')->where('cust_id', $this->customer)->value('cust_email'))->toBe('real.person@gmail.com')
            ->and(DB::table('paymentmethods')->where('Id', 3)->value('payment_mode'))->toBe('live');
    });

    it('does nothing unless confirmed', function () {
        $this->artisan('app:scrub-staging')->expectsConfirmation(
            'Rewrite customer emails and switch gateways to test mode in database "'.DB::connection()->getDatabaseName().'"?', 'no'
        )->assertFailed();

        expect(DB::table('paymentmethods')->where('Id', 3)->value('payment_mode'))->toBe('live');
    });
});

it('keeps the Twilio credentials out of the code and skips SMS when they are not configured', function () {
    expect(file_get_contents(app_path('Models/SMS.php')))->not->toContain('AC91d9285115')->not->toContain('8b016a2dac');

    config(['services.twilio.sid' => null, 'services.twilio.token' => null]);
    expect((new SMS)->sendSMS('81234567', 'SG', 1, 'Shipped'))->toBeNull();
});
