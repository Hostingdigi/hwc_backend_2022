<?php

use App\Models\Admin;
use App\Models\MastheadImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Banner Master (module 8): home page banners. List with search and filter, add, edit,
// delete (status 2), status, bulk actions.

function bannerAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function bannerRow(array $overrides = []): int
{
    return Fixtures::insert('banner_master', $overrides + [
        'ban_name' => 'Some Banner', 'ban_link' => 'https://example.test/x', 'ban_status' => 1, 'display_order' => 1,
        'EnBanimage' => 'web.jpg', 'EnBanMobileimage' => 'mobile.jpg', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function bannerPayload(array $overrides = []): array
{
    return $overrides + ['ban_name' => 'Makita Sale', 'ban_link' => '/brand/makita', 'ban_caption' => '<p>Sale</p>', 'ban_status' => '1'];
}

beforeEach(function () {
    Storage::fake('uploads');
    $this->actingAs(bannerAdmin(), 'admin');
});

it('lists banners by display order with S.NO, marks the two on the home page and hides deleted ones', function () {
    bannerRow(['ban_name' => 'Third Banner', 'display_order' => 3]);
    bannerRow(['ban_name' => 'First Banner', 'display_order' => 1]);
    bannerRow(['ban_name' => 'Second Banner', 'display_order' => 2]);
    bannerRow(['ban_name' => 'Gone Banner', 'display_order' => 0, 'ban_status' => MastheadImage::DELETED]);

    $response = $this->get('/admin/banner_master')->assertOk()
        ->assertSee('S.NO')
        ->assertSeeInOrder(['First Banner', 'On home page', 'Second Banner', 'On home page', 'Third Banner'])
        ->assertDontSee('Gone Banner');

    expect(substr_count($response->getContent(), 'On home page'))->toBe(2);
});

it('searches by title or link and filters by status', function () {
    bannerRow(['ban_name' => 'Makita Banner', 'ban_link' => '/brand/makita']);
    bannerRow(['ban_name' => 'Bosch Banner', 'ban_link' => '/brand/bosch', 'ban_status' => 0]);

    $this->get('/admin/banner_master?search=makita')->assertSee('Makita Banner')->assertDontSee('Bosch Banner');
    $this->get('/admin/banner_master?search=brand/bosch')->assertSee('Bosch Banner')->assertDontSee('Makita Banner');
    $this->get('/admin/banner_master?status=0')->assertSee('Bosch Banner')->assertDontSee('Makita Banner');
    $this->get('/admin/banner_master?search=' . urlencode('%'))->assertSee('No Records Found');
});

it('creates a banner with both images, placed last', function () {
    bannerRow(['display_order' => 4]);

    $this->post('/admin/banner_master', bannerPayload([
        'EnBanimage' => UploadedFile::fake()->image('Web Banner.jpg'),
        'EnBanMobileimage' => UploadedFile::fake()->image('Mobile Banner.png'),
    ]))->assertRedirect('/admin/banner_master')->assertSessionHasNoErrors()->assertSessionHas('success');

    $banner = MastheadImage::where('ban_name', 'Makita Sale')->firstOrFail();
    expect((int) $banner->display_order)->toBe(5)
        ->and($banner->ban_link)->toBe('/brand/makita')
        ->and($banner->EnBanimage)->toEndWith('_web-banner.jpg')
        ->and($banner->EnBanMobileimage)->toEndWith('_mobile-banner.png');
    Storage::disk('uploads')->assertExists('bannermaster/' . $banner->EnBanimage);
    Storage::disk('uploads')->assertExists('bannermaster/' . $banner->EnBanMobileimage);
});

it('needs the banner image for a new banner but not on edit', function () {
    $this->post('/admin/banner_master', bannerPayload())->assertSessionHasErrors('EnBanimage');

    $id = bannerRow(['EnBanimage' => 'old-web.jpg', 'EnBanMobileimage' => 'old-mobile.jpg']);
    $this->put("/admin/banner_master/{$id}", bannerPayload(['ban_link' => '']))->assertSessionHasNoErrors();

    $banner = MastheadImage::find($id);
    expect($banner->EnBanimage)->toBe('old-web.jpg')
        ->and($banner->EnBanMobileimage)->toBe('old-mobile.jpg')
        ->and($banner->ban_link)->toBe('')
        ->and($banner->ban_name)->toBe('Makita Sale');
});

it('refuses invalid input', function (array $overrides, string $field) {
    $id = bannerRow();

    $this->put("/admin/banner_master/{$id}", bannerPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no title' => [['ban_name' => ' '], 'ban_name'],
    'link without http or /' => [['ban_link' => 'www.example.com'], 'ban_link'],
    'link with a space' => [['ban_link' => '/brand/a b'], 'ban_link'],
    'javascript link' => [['ban_link' => 'javascript:alert(1)'], 'ban_link'],
    'pdf as image' => [['EnBanimage' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], 'EnBanimage'],
    'mobile image too big' => [['EnBanMobileimage' => UploadedFile::fake()->image('a.jpg')->size(6000)], 'EnBanMobileimage'],
    'unknown status' => [['ban_status' => '2'], 'ban_status'],
]);

it('shows the add and edit forms', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
    $id = bannerRow(['ban_name' => 'Edit Me', 'ban_caption' => 'Caption text']);

    $this->get('/admin/banner_master/create')->assertOk()->assertSee('Add New');
    $this->get("/admin/banner_master/{$id}/edit")->assertOk()->assertSee('Edit Me')->assertSee('Caption text')->assertSee('bannermaster/web.jpg', false);
});

it('deletes a banner by setting status 2 and logs it', function () {
    Log::spy();
    $id = bannerRow(['ban_name' => 'Old Banner']);

    $this->post("/admin/banner_master/{$id}/destroy")->assertRedirect('/admin/banner_master')->assertSessionHas('success');

    expect((int) DB::table('banner_master')->where('ban_id', $id)->value('ban_status'))->toBe(MastheadImage::DELETED);
    Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'banners deleted'))->once();

    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/admin/banner_master/{$id}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('toggles the status from the saved value', function () {
    $id = bannerRow(['ban_status' => 1]);

    $this->post("/admin/banner_master/{$id}/0/updatestatus")->assertSessionHas('success');
    expect((int) MastheadImage::find($id)->ban_status)->toBe(0);

    $this->post("/admin/banner_master/{$id}/0/updatestatus");
    expect((int) MastheadImage::find($id)->ban_status)->toBe(1);
});

it('bulk deletes and bulk updates the display order of the ticked banners', function () {
    $a = bannerRow(['display_order' => 1]);
    $b = bannerRow(['display_order' => 1]);
    $c = bannerRow();

    $this->post('/admin/banner_master/bulkupdate', [
        'bulk_action' => 'update_disporder', 'mastheadimageid' => [$a], "display_order{$a}" => '6', "display_order{$b}" => '9',
    ])->assertSessionHas('success');
    expect((int) MastheadImage::find($a)->display_order)->toBe(6)->and((int) MastheadImage::find($b)->display_order)->toBe(1);

    $this->post('/admin/banner_master/bulkupdate', ['bulk_action' => 'update_disporder', 'mastheadimageid' => [$a], "display_order{$a}" => '-1'])
        ->assertSessionHas('error');

    $this->post('/admin/banner_master/bulkupdate', ['bulk_action' => 'delete', 'mastheadimageid' => [$a, $b]])
        ->assertSessionHas('success', '2 banner(s) deleted.');
    expect(MastheadImage::notDeleted()->pluck('ban_id')->all())->toBe([$c]);
});

it('checks the add, edit, delete, status and bulk rights', function () {
    $id = bannerRow();
    $this->actingAs(bannerAdmin('8'), 'admin');

    $this->get('/admin/banner_master')->assertOk()->assertDontSee('/admin/banner_master/create', false)->assertDontSee('bulk_action', false);
    $this->get('/admin/banner_master/create')->assertForbidden();
    $this->post('/admin/banner_master', bannerPayload())->assertForbidden();
    $this->get("/admin/banner_master/{$id}/edit")->assertForbidden();
    $this->put("/admin/banner_master/{$id}", bannerPayload())->assertForbidden();
    $this->post("/admin/banner_master/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/banner_master/{$id}/destroy")->assertForbidden();
    $this->post('/admin/banner_master/bulkupdate', ['bulk_action' => 'delete', 'mastheadimageid' => [$id]])->assertForbidden();

    $this->actingAs(bannerAdmin('8,8_Bulk Action'), 'admin');
    $this->post('/admin/banner_master/bulkupdate', ['bulk_action' => 'delete', 'mastheadimageid' => [$id]])->assertForbidden();

    expect(MastheadImage::notDeleted()->count())->toBe(1);
});

it('shows the first two active banners on the home page and leaves out in-active and deleted ones', function () {
    bannerRow(['ban_name' => 'Hidden', 'display_order' => 0, 'ban_status' => 0]);
    bannerRow(['ban_name' => 'Gone', 'display_order' => 0, 'ban_status' => MastheadImage::DELETED]);
    bannerRow(['ban_name' => 'Second', 'display_order' => 2]);
    bannerRow(['ban_name' => 'First', 'display_order' => 1]);
    bannerRow(['ban_name' => 'Third', 'display_order' => 3]);

    expect(MastheadImage::shown()->take(2)->pluck('ban_name')->all())->toBe(['First', 'Second']);
});
