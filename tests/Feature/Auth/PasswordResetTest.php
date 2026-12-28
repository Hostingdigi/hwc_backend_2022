<?php

use App\Jobs\SendForgotPasswordEmail;
use App\Mail\TemplateMail;
use App\Models\Customer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Fixtures;

// Customer password reset (web + mobile). The old flow let anyone set any
// customer's password: the link was base64(email) and the form posted the
// customer id with no token.

beforeEach(function () {
    Mail::fake();
    Fixtures::insert('settings', ['id' => 1, 'company_name' => 'HardwareCity', 'admin_email' => 'admin@example.test']);
    Fixtures::insert('emailtemplate', ['template_type' => 6, 'status' => 1, 'subject' => 'Reset your password', 'content' => 'Click {resetpasswordlink}']);
    $this->customer = Fixtures::insert('customer_master', ['cust_email' => 'buyer@example.test', 'cust_username' => 'buyer',
        'cust_firstname' => 'Tan', 'cust_password' => Hash::make('old-password'), 'cust_status' => 1, 'password_reset_count' => 0]);
});

function resetLinkFromMail()
{
    // Web: sent by the SendForgotPasswordEmail job; mobile: the mail itself is queued
    $mail = Mail::sent(TemplateMail::class)->concat(Mail::queued(TemplateMail::class))->last();
    expect($mail)->not->toBeNull();
    preg_match('#href="([^"]+)"#', $mail->body, $m);

    return html_entity_decode($m[1] ?? '');
}

function passwordOf($id)
{
    return DB::table('customer_master')->where('cust_id', $id)->value('cust_password');
}

it('can no longer reset a password by posting a customer id', function () {
    // The exact request that used to work for any account
    $this->post('/updateresetpassword', ['id' => $this->customer, 'new_password' => 'Hacked@123', 'confirm_password' => 'Hacked@123'])
        ->assertRedirect();

    expect(Hash::check('old-password', passwordOf($this->customer)))->toBeTrue();
});

it('no longer accepts the old base64(email) link', function () {
    $this->post('/updateresetpassword', ['token' => base64_encode('buyer@example.test'), 'email' => 'buyer@example.test',
        'new_password' => 'Hacked@123', 'confirm_password' => 'Hacked@123']);

    expect(Hash::check('old-password', passwordOf($this->customer)))->toBeTrue();
});

it('emails a tokenised link and resets the password with it, once', function () {
    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test'])->assertRedirect('/forgotpassword');

    $link = resetLinkFromMail();
    expect($link)->toContain('/resetpassword/')->and($link)->toContain('email=buyer%40example.test');

    $parts = parse_url($link);
    parse_str($parts['query'], $query);
    $token = basename($parts['path']);

    $this->get($parts['path'] . '?' . $parts['query'])->assertOk()
        ->assertSee('name="token" value="' . $token . '"', false)->assertSee('name="email" value="buyer@example.test"', false);

    $this->post('/updateresetpassword', ['token' => $token, 'email' => $query['email'], 'new_password' => 'New-passw0rd', 'confirm_password' => 'New-passw0rd'])
        ->assertRedirect('/login');
    expect(Hash::check('New-passw0rd', passwordOf($this->customer)))->toBeTrue();

    // Single use
    $this->post('/updateresetpassword', ['token' => $token, 'email' => $query['email'], 'new_password' => 'Third-pass1', 'confirm_password' => 'Third-pass1']);
    expect(Hash::check('New-passw0rd', passwordOf($this->customer)))->toBeTrue();
});

it('shows an error when an expired, used, replaced or changed link is opened', function () {
    $open = fn (string $link) => $this->get(parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY));
    $refused = fn ($response) => $response->assertRedirect('/forgotpassword')->assertSessionHas('message', fn ($text) => str_contains($text, 'has expired or was already used'));

    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test']);
    $first = resetLinkFromMail();
    $this->travel(59)->minutes();
    $open($first)->assertOk();
    $this->travel(2)->minutes();
    $refused($open($first));
    $this->followingRedirects()->get(parse_url($first, PHP_URL_PATH) . '?email=buyer%40example.test')->assertOk()->assertSee('has expired or was already used');

    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test']);
    $second = resetLinkFromMail();
    $this->travel(2)->minutes();
    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test']);
    $third = resetLinkFromMail();
    $refused($open($second)); // replaced by the third
    $refused($open(str_replace('buyer', 'other', $third)));
    $refused($this->get(parse_url($third, PHP_URL_PATH))); // no email
    $open($third)->assertOk();

    $this->post('/updateresetpassword', ['token' => basename(parse_url($third, PHP_URL_PATH)), 'email' => 'buyer@example.test',
        'new_password' => 'New-passw0rd', 'confirm_password' => 'New-passw0rd'])->assertRedirect('/login');
    $refused($open($third)); // used
});

it('says in the email when the link expires', function (string $address, string $field) {
    $this->post($address, [$field => 'buyer@example.test']);

    $mail = Mail::sent(TemplateMail::class)->concat(Mail::queued(TemplateMail::class))->last();
    expect($mail->body)->toContain('This link expires in 60 minutes');
})->with([['/sendforgotemail', 'cust_email'], ['/api/customerforgotpassword', 'email'], ['/api/v2/auth/forgot-password', 'email']]);

it('rejects a valid token used for another customer\'s email', function () {
    Fixtures::insert('customer_master', ['cust_email' => 'victim@example.test', 'cust_password' => Hash::make('victim-pass'), 'cust_status' => 1]);
    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test']);
    $token = basename(parse_url(resetLinkFromMail(), PHP_URL_PATH));

    $this->post('/updateresetpassword', ['token' => $token, 'email' => 'victim@example.test', 'new_password' => 'Hacked@123', 'confirm_password' => 'Hacked@123']);

    expect(Hash::check('victim-pass', DB::table('customer_master')->where('cust_email', 'victim@example.test')->value('cust_password')))->toBeTrue();
});

it('sends the same tokenised link from the mobile forgot-password endpoint', function () {
    $this->postJson('/api/customerforgotpassword', ['email' => 'buyer@example.test'])
        ->assertJson(['response' => 'success', 'message' => 'Reset password Link sent']);

    expect(resetLinkFromMail())->toMatch('#/resetpassword/[A-Za-z0-9]{40,}\?email=#');
});

it('queues the web email without a reset link in the job, and sends one email when the worker runs', function () {
    config(['queue.default' => 'database']);

    $this->post('/sendforgotemail', ['cust_email' => 'buyer'])->assertRedirect('/forgotpassword')->assertSessionHas('success');

    Mail::assertNothingOutgoing();
    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('payload'))->toContain('SendForgotPasswordEmail')->not->toContain('resetpassword')
        ->and(DB::table('password_resets')->count())->toBe(0);

    Artisan::call('queue:work', ['--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
    Mail::assertSentCount(1);
    Mail::assertSent(TemplateMail::class, fn ($mail) => $mail->hasTo('buyer@example.test'));
    expect(resetLinkFromMail())->toContain('/resetpassword/');
});

it('links to the site the customer was on, not to APP_URL', function () {
    (new SendForgotPasswordEmail(Customer::find($this->customer), 'https://shop.example'))->handle();

    expect(resetLinkFromMail())->toStartWith('https://shop.example/resetpassword/');
});

it('does not match a customer without a username when the field is empty', function ($method) {
    Queue::fake();
    Fixtures::insert('customer_master', ['cust_email' => 'noname@example.test', 'cust_username' => null, 'cust_status' => 1, 'password_reset_count' => 0]);

    $this->from('/forgotpassword')->$method('/sendforgotemail')->assertRedirect('/forgotpassword')->assertSessionHasErrors('cust_email');

    Queue::assertNothingPushed();
})->with(['get', 'post']);

it('sends no email to an unknown address or after 3 requests', function () {
    Queue::fake();

    $this->post('/sendforgotemail', ['cust_email' => 'nobody@example.test'])->assertSessionHas('message', 'Invalid Username / Email!');
    Queue::assertNothingPushed();

    foreach (range(1, 4) as $i) {
        $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test'])->assertRedirect('/forgotpassword');
    }
    Queue::assertPushed(SendForgotPasswordEmail::class, 3);
    expect(session('message'))->toContain('already sent 3 reset links', 'try again in 60 minutes');

    // An hour later it works again (it used to stay blocked until support stepped in)
    $this->travel(61)->minutes();
    $this->post('/sendforgotemail', ['cust_email' => 'buyer@example.test'])->assertSessionHas('success');
});

it('does not count wrong usernames, and frees customers the old permanent count had blocked', function () {
    Queue::fake();
    DB::table('customer_master')->where('cust_id', $this->customer)->update(['password_reset_count' => 3]);

    foreach (range(1, 6) as $i) {
        $this->post('/sendforgotemail', ['cust_email' => "wrong{$i}"])->assertSessionHas('message', 'Invalid Username / Email!');
    }
    $this->post('/sendforgotemail', ['cust_email' => 'buyer'])->assertSessionHas('success');
    Queue::assertPushed(SendForgotPasswordEmail::class, 1);
});
