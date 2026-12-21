<?php

use App\Models\Admin;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Email Templates (module 12): the texts of the emails the site sends, one template per type.

function templateAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function templateRow(array $overrides = []): int
{
    return Fixtures::insert('emailtemplate', $overrides + [
        'templatename' => 'Forgot Password', 'subject' => 'Reset | {companyname}', 'content' => '<p>Hi {customername}, {link}</p>',
        'status' => 1, 'template_type' => 6, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function templatePayload(array $overrides = []): array
{
    return $overrides + ['templatename' => 'Order Success', 'template_type' => '16', 'subject' => 'Paid #{orderid}', 'content' => '<p>Thanks {customername}</p>', 'status' => '1'];
}

beforeEach(function () {
    $this->actingAs(templateAdmin(), 'admin');
});

it('lists the templates by type with S.NO, the type name and a mark on types the site never sends', function () {
    templateRow(['templatename' => 'Registration', 'template_type' => 1]);
    templateRow(['templatename' => 'Old Invoice', 'template_type' => 3]);
    templateRow(['templatename' => 'Gone Template', 'template_type' => 9, 'status' => EmailTemplate::DELETED]);

    $this->get('/admin/emailtemplate')->assertOk()
        ->assertSee('S.NO')
        ->assertSeeInOrder(['Registration', 'Customer Registration', 'Old Invoice', 'not sent'])
        ->assertDontSee('Gone Template');

    $this->get('/admin/emailtemplate?type=3')->assertSee('Old Invoice')->assertDontSee('Registration</td>', false);
    $this->get('/admin/emailtemplate?search=regis')->assertSee('Registration')->assertDontSee('Old Invoice');
});

it('adds a template', function () {
    $this->post('/admin/emailtemplate', templatePayload())->assertRedirect('/admin/emailtemplate')->assertSessionHasNoErrors();

    $row = EmailTemplate::where('template_type', 16)->firstOrFail();
    expect($row->templatename)->toBe('Order Success')->and($row->subject)->toBe('Paid #{orderid}')->and((int) $row->status)->toBe(1);
});

it('allows one template per type, not counting deleted ones', function () {
    templateRow(['template_type' => 16]);
    $this->post('/admin/emailtemplate', templatePayload())->assertSessionHasErrors('template_type');

    DB::table('emailtemplate')->update(['status' => EmailTemplate::DELETED]);
    $this->post('/admin/emailtemplate', templatePayload())->assertSessionHasNoErrors();
});

it('shows the form with taken types disabled and the placeholders of the template', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
    $id = templateRow();
    templateRow(['templatename' => 'Registration', 'template_type' => 1]);

    $this->get('/admin/emailtemplate/create')->assertOk()->assertSee('already used by "Registration"', false);
    $this->get("/admin/emailtemplate/{$id}/edit")->assertOk()
        ->assertSee('{companyname} {customername} {link}')
        ->assertSee('convert_urls: false', false);
});

it('saves an edit and warns when a placeholder is taken out', function () {
    $id = templateRow();

    $this->put("/admin/emailtemplate/{$id}", templatePayload(['template_type' => '6', 'subject' => 'Reset | {companyname}', 'content' => '<p>Hi {customername}, {link}</p>']))
        ->assertSessionHas('success')->assertSessionMissing('warning');

    $this->put("/admin/emailtemplate/{$id}", templatePayload(['template_type' => '6', 'subject' => 'Reset', 'content' => '<p>Hi {customername}</p>']))
        ->assertSessionHas('success')
        ->assertSessionHas('warning', fn ($m) => str_contains($m, '{companyname}') && str_contains($m, '{link}'));

    expect(EmailTemplate::find($id)->subject)->toBe('Reset');
});

it('refuses invalid input', function (array $overrides, string $field) {
    $this->post('/admin/emailtemplate', templatePayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no name' => [['templatename' => ' '], 'templatename'],
    'no subject' => [['subject' => ''], 'subject'],
    'no content' => [['content' => ''], 'content'],
    'unknown type' => [['template_type' => '99'], 'template_type'],
    'unknown status' => [['status' => '2'], 'status'],
]);

it('deletes with status 2, logs it, and the email is no longer picked', function () {
    Log::spy();
    $id = templateRow();

    $this->post("/admin/emailtemplate/{$id}/destroy")->assertSessionHas('success');

    expect((int) DB::table('emailtemplate')->where('id', $id)->value('status'))->toBe(EmailTemplate::DELETED)
        ->and(EmailTemplate::where('template_type', 6)->where('status', 1)->first())->toBeNull();
    Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'Email template deleted'))->once();
});

it('toggles the status from the saved value and checks the rights', function () {
    $id = templateRow(['status' => 1]);

    $this->post("/admin/emailtemplate/{$id}/0/updatestatus");
    expect((int) EmailTemplate::find($id)->status)->toBe(0);

    $this->actingAs(templateAdmin('12'), 'admin');
    $this->get('/admin/emailtemplate')->assertOk()->assertDontSee('/admin/emailtemplate/create', false);
    $this->get('/admin/emailtemplate/create')->assertForbidden();
    $this->post('/admin/emailtemplate', templatePayload())->assertForbidden();
    $this->get("/admin/emailtemplate/{$id}/edit")->assertForbidden();
    $this->put("/admin/emailtemplate/{$id}", templatePayload())->assertForbidden();
    $this->post("/admin/emailtemplate/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/emailtemplate/{$id}/destroy")->assertForbidden();
});
