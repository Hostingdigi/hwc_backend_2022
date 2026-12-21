<?php

use App\Models\Admin;
use App\Models\Bannerads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Banner Ads (module 10): ads shown on one page each, as an image or a video. Same screens as
// the Banner Master (BannerAdminController, tested in full in MastheadImageAdminTest) plus the ad fields.

const YOUTUBE = '<iframe width="560" height="315" src="https://www.youtube.com/embed/abc" frameborder="0" allowfullscreen></iframe>';

function adAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function adRow(array $overrides = []): int
{
    return Fixtures::insert('banner_ads', $overrides + [
        'ban_name' => 'Some Ad', 'ban_link' => 'https://example.test/x', 'ban_status' => 1, 'display_order' => 1,
        'EnBanimage' => 'ad.jpg', 'PageId' => 'home', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function adPage(string $key, string $title): void
{
    Fixtures::insert('static_pages', ['UniqueKey' => $key, 'EnTitle' => $title, 'page_link' => $key, 'display_status' => 1, 'meta_keywords' => '', 'meta_description' => '', 'rights_to_visible' => '1']);
}

function adPayload(array $overrides = []): array
{
    return $overrides + ['ban_name' => 'Drill Ad', 'ban_link' => '/brand/makita', 'PageId' => 'home', 'ban_status' => '1', 'display_order' => ''];
}

beforeEach(function () {
    Storage::fake('uploads');
    adPage('home', 'Home');
    adPage('types', 'By Category');
    $this->actingAs(adAdmin(), 'admin');
});

it('lists the ads with their page, a video badge and a page filter', function () {
    adRow(['ban_name' => 'Home Image Ad']);
    adRow(['ban_name' => 'Home Video Ad', 'EnBanimage' => null, 'Video' => YOUTUBE, 'display_order' => 2]);
    adRow(['ban_name' => 'Category Ad', 'PageId' => 'types']);
    adRow(['ban_name' => 'Gone Ad', 'ban_status' => Bannerads::DELETED]);

    $this->get('/admin/banner_ads')->assertOk()
        ->assertSee('Manage Banner Ads')->assertSee('PAGE')->assertSee('By Category')
        ->assertSee('Video')->assertDontSee('Gone Ad')->assertDontSee('No mobile image')->assertDontSee('On home page')
        ->assertSee('name="banneradsid[]"', false);

    $this->get('/admin/banner_ads?page_key=types')->assertSee('Category Ad')->assertDontSee('Home Image Ad');
});

it('creates an image ad placed after the other ads of its page', function () {
    adRow(['PageId' => 'home', 'display_order' => 4]);
    adRow(['PageId' => 'types', 'display_order' => 9]);

    $this->post('/admin/banner_ads', adPayload(['EnBanimage' => UploadedFile::fake()->image('drill.jpg')]))
        ->assertRedirect('/admin/banner_ads')->assertSessionHasNoErrors()->assertSessionHas('success', 'Banner Ads Successfully Created!');

    $ad = Bannerads::where('ban_name', 'Drill Ad')->firstOrFail();
    expect($ad->PageId)->toBe('home')->and((int) $ad->display_order)->toBe(5);
    Storage::disk('uploads')->assertExists('bannerads/' . $ad->EnBanimage);
});

it('creates a video ad with no image, and keeps a given display order', function () {
    $this->post('/admin/banner_ads', adPayload(['Video' => YOUTUBE, 'ban_link' => '', 'display_order' => '3']))->assertSessionHasNoErrors();

    $ad = Bannerads::where('ban_name', 'Drill Ad')->firstOrFail();
    expect($ad->Video)->toBe(YOUTUBE)->and($ad->EnBanimage)->toBe('')->and((int) $ad->display_order)->toBe(3);
});

it('refuses invalid ads', function (array $overrides, string $field) {
    $this->post('/admin/banner_ads', adPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no image and no video' => [[], 'EnBanimage'],
    'no page' => [['PageId' => '', 'Video' => YOUTUBE], 'PageId'],
    'unknown page' => [['PageId' => 'nowhere', 'Video' => YOUTUBE], 'PageId'],
    'video that is not an embed' => [['Video' => 'https://youtu.be/abc'], 'Video'],
    'video with a script' => [['Video' => '<script>alert(1)</script>'], 'Video'],
    'video over http' => [['Video' => '<iframe src="http://example.test/v"></iframe>'], 'Video'],
    'bad display order' => [['Video' => YOUTUBE, 'display_order' => '-2'], 'display_order'],
]);

it('edits an ad and keeps its image and its page even if that page is gone', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
    $id = adRow(['ban_name' => 'Old Ad', 'PageId' => 'newarrivals', 'display_order' => 6]);

    $this->get("/admin/banner_ads/{$id}/edit")->assertOk()->assertSee('Old Ad')->assertSee('newarrivals (page not found)')->assertSee('bannerads/ad.jpg', false);
    $this->put("/admin/banner_ads/{$id}", adPayload(['PageId' => 'newarrivals']))->assertSessionHasNoErrors();

    $ad = Bannerads::find($id);
    expect($ad->ban_name)->toBe('Drill Ad')->and($ad->EnBanimage)->toBe('ad.jpg')->and($ad->PageId)->toBe('newarrivals')
        ->and((int) $ad->display_order)->toBe(6); // empty order on edit: unchanged
});

it('deletes with status 2 and checks the module 10 rights', function () {
    $id = adRow();

    $this->actingAs(adAdmin('10'), 'admin');
    $this->post("/admin/banner_ads/{$id}/destroy")->assertForbidden();
    $this->get('/admin/banner_ads/create')->assertForbidden();

    $this->actingAs(adAdmin('10,10_Delete'), 'admin');
    $this->post("/admin/banner_ads/{$id}/destroy")->assertSessionHas('success');
    expect((int) DB::table('banner_ads')->where('ban_id', $id)->value('ban_status'))->toBe(Bannerads::DELETED);
});

it('shows each page its active ads in display order, new arrivals included', function () {
    adRow(['ban_name' => 'Second', 'display_order' => 2]);
    adRow(['ban_name' => 'First', 'display_order' => 1]);
    adRow(['ban_name' => 'Off', 'ban_status' => 0]);
    adRow(['ban_name' => 'Gone', 'ban_status' => Bannerads::DELETED]);
    adRow(['ban_name' => 'Other Page', 'PageId' => 'types']);
    adRow(['ban_name' => 'New Arrivals Old Key', 'PageId' => 'newarrivals']);
    adRow(['ban_name' => 'New Arrivals', 'PageId' => 'new-arrival', 'display_order' => 0]);

    expect(Bannerads::onPage('home')->pluck('ban_name')->all())->toBe(['First', 'Second'])
        ->and(Bannerads::onPage('new-arrival')->pluck('ban_name')->all())->toBe(['New Arrivals', 'New Arrivals Old Key']);
});
