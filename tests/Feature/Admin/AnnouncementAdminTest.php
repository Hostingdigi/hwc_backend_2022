<?php

use App\Models\Admin;
use App\Models\Announcements;
use App\Services\SiteLayout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures;

// Admin > Announcements (module 11): the scrolling bar at the top of the site and the app's offer messages.

function announcementAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function announcementRow(array $overrides = []): int
{
    return Fixtures::insert('announcements', $overrides + ['message' => '<h1>Free delivery</h1>', 'display_order' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

beforeEach(function () {
    SiteLayout::flush();
    $this->actingAs(announcementAdmin(), 'admin');
});

it('lists the messages as text in display order, with S.NO and what the site shows', function () {
    announcementRow(['message' => '<h1>Second &amp; last</h1>', 'display_order' => 2]);
    announcementRow(['message' => '<table><tr><td><h1>First</h1></td></tr></table>', 'display_order' => 1]);
    announcementRow(['message' => '<p>Paused</p>', 'status' => 0]);
    announcementRow(['message' => '<p>Gone</p>', 'status' => Announcements::DELETED]);

    $this->get('/admin/announcement')->assertOk()
        ->assertSee('S.NO')
        ->assertSeeInOrder(['Shown on the site now:', 'First', 'Second &amp; last'], false)
        ->assertSee('Paused')
        ->assertDontSee('Gone')
        ->assertDontSee('&lt;h1&gt;', false);

    // the "shown on the site" box lists the active messages whatever the filter: check the count
    $this->get('/admin/announcement?status=0')->assertSee('Paused')->assertSee('1 message(s)');
    $this->get('/admin/announcement?search=Second')->assertSee('1 message(s)')->assertDontSee('Paused');
});

it('adds a message after the others and updates the cached site bar', function () {
    announcementRow(['message' => '<h1>Old</h1>', 'display_order' => 3]);
    expect(SiteLayout::header()['announcements'])->toBe('Old'); // cached

    $this->post('/admin/announcement', ['message' => '<h1>New offer</h1>', 'display_order' => '', 'status' => '1'])
        ->assertRedirect('/admin/announcement')->assertSessionHasNoErrors()->assertSessionHas('success');

    expect((int) Announcements::where('message', '<h1>New offer</h1>')->value('display_order'))->toBe(4)
        ->and(SiteLayout::header()['announcements'])->toBe('OldNew offer');
});

it('edits a message and keeps its order when the order is left empty', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
    $id = announcementRow(['display_order' => 5]);

    $this->get('/admin/announcement/create')->assertOk()->assertSee('Add New');
    $this->get("/admin/announcement/{$id}/edit")->assertOk()->assertSee('Free delivery');

    $this->put("/admin/announcement/{$id}", ['message' => '<p>Changed</p>', 'display_order' => '', 'status' => '0'])->assertSessionHasNoErrors();
    $row = Announcements::find($id);
    expect($row->message)->toBe('<p>Changed</p>')->and((int) $row->display_order)->toBe(5)->and((int) $row->status)->toBe(0);

    $this->put("/admin/announcement/{$id}", ['message' => '<p>Changed</p>', 'display_order' => '2', 'status' => '1']);
    expect((int) Announcements::find($id)->display_order)->toBe(2);
});

it('refuses invalid input', function (array $payload, string $field) {
    $this->post('/admin/announcement', $payload + ['message' => '<p>Hi</p>', 'status' => '1'])->assertSessionHasErrors($field);
})->with([
    'no message' => [['message' => ''], 'message'],
    'message with no text' => [['message' => '<p>&nbsp;</p><br>'], 'message'],
    'bad order' => [['display_order' => 'x'], 'display_order'],
    'unknown status' => [['status' => '2'], 'status'],
]);

it('deletes with status 2, logs it and leaves it out of the site and the app', function () {
    Log::spy();
    $id = announcementRow(['message' => '<h1>Old sale</h1>']);
    announcementRow(['message' => '<h1>Keep</h1>']);

    $this->post("/admin/announcement/{$id}/destroy")->assertSessionHas('success');

    expect((int) DB::table('announcements')->where('id', $id)->value('status'))->toBe(Announcements::DELETED)
        ->and(SiteLayout::header()['announcements'])->toBe('Keep');
    Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'Announcement deleted'))->once();

    $this->getJson('/api/offermessages')->assertJsonPath('offers.0.message', 'Keep');
});

it('toggles the status from the saved value', function () {
    $id = announcementRow(['status' => 1]);

    $this->post("/admin/announcement/{$id}/0/updatestatus");
    expect((int) Announcements::find($id)->status)->toBe(0);
});

it('checks the add, edit, delete and status rights', function () {
    $id = announcementRow();
    $this->actingAs(announcementAdmin('11'), 'admin');

    $this->get('/admin/announcement')->assertOk()->assertDontSee('/admin/announcement/create', false);
    $this->get('/admin/announcement/create')->assertForbidden();
    $this->post('/admin/announcement', ['message' => 'x', 'status' => '1'])->assertForbidden();
    $this->get("/admin/announcement/{$id}/edit")->assertForbidden();
    $this->put("/admin/announcement/{$id}", ['message' => 'x', 'status' => '1'])->assertForbidden();
    $this->post("/admin/announcement/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/announcement/{$id}/destroy")->assertForbidden();

    expect(Announcements::notDeleted()->count())->toBe(1);
});
