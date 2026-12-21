<?php

use App\Models\Admin;
use App\Models\Promotions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Promotions (module 9): the home page slider. Same screens as the Banner Master
// (BannerAdminController, tested in full in MastheadImageAdminTest); this checks the promotions settings.

function promoAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function promoRow(array $overrides = []): int
{
    return Fixtures::insert('promotions', $overrides + [
        'ban_name' => 'Some Promo', 'ban_link' => 'https://example.test/promotions', 'ban_status' => 1, 'display_order' => 1,
        'EnBanimage' => 'web.jpg', 'EnBanMobileimage' => 'mobile.jpg', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    Storage::fake('uploads');
    $this->actingAs(promoAdmin(), 'admin');
});

it('lists the promotions with the slider note, all active ones marked, deleted ones hidden', function () {
    promoRow(['ban_name' => 'Makita Promo', 'display_order' => 2]);
    promoRow(['ban_name' => 'Bosch Promo', 'display_order' => 1]);
    promoRow(['ban_name' => 'Old Promo', 'ban_status' => 0]);
    promoRow(['ban_name' => 'Gone Promo', 'ban_status' => Promotions::DELETED]);

    $response = $this->get('/admin/promotions')->assertOk()
        ->assertSee('Manage Promotions')->assertSee('slider')
        ->assertSeeInOrder(['Bosch Promo', 'Makita Promo'])
        ->assertSee('Old Promo')->assertDontSee('Gone Promo')
        ->assertSee('name="promotionsid[]"', false);

    expect(substr_count($response->getContent(), 'On home page'))->toBe(2);
});

it('creates a promotion in the promotions folder, placed last', function () {
    promoRow(['display_order' => 7]);

    $this->post('/admin/promotions', [
        'ban_name' => 'CNY Sale', 'ban_link' => '/promotions', 'ban_status' => '1',
        'EnBanimage' => UploadedFile::fake()->image('cny web.jpg'), 'EnBanMobileimage' => UploadedFile::fake()->image('cny mbl.jpg'),
    ])->assertRedirect('/admin/promotions')->assertSessionHas('success', 'Promotions Successfully Created!');

    $promo = Promotions::where('ban_name', 'CNY Sale')->firstOrFail();
    expect((int) $promo->display_order)->toBe(8);
    Storage::disk('uploads')->assertExists('promotionsbanner/' . $promo->EnBanimage);
    Storage::disk('uploads')->assertExists('promotionsbanner/' . $promo->EnBanMobileimage);
});

it('shows the forms with the slider image sizes', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes();
    $id = promoRow(['ban_name' => 'Edit Promo']);

    $this->get('/admin/promotions/create')->assertOk()->assertSee('Add New')->assertSee('1920px x 720px')->assertSee('1944px x 1180px');
    $this->get("/admin/promotions/{$id}/edit")->assertOk()->assertSee('Edit Promo')->assertSee('promotionsbanner/web.jpg', false);
});

it('deletes with status 2 and bulk updates the display order', function () {
    $a = promoRow();
    $b = promoRow();

    $this->post("/admin/promotions/{$a}/destroy")->assertSessionHas('success', 'Promotions Successfully Deleted!');
    expect((int) DB::table('promotions')->where('ban_id', $a)->value('ban_status'))->toBe(Promotions::DELETED);

    $this->post('/admin/promotions/bulkupdate', ['bulk_action' => 'update_disporder', 'promotionsid' => [$b], "display_order{$b}" => '5'])
        ->assertSessionHas('success');
    expect((int) Promotions::find($b)->display_order)->toBe(5);
});

it('checks the promotions rights (module 9)', function () {
    $id = promoRow();

    $this->actingAs(promoAdmin('9'), 'admin');
    $this->get('/admin/promotions')->assertOk();
    $this->get('/admin/promotions/create')->assertForbidden();
    $this->post("/admin/promotions/{$id}/destroy")->assertForbidden();

    // the Banner Master rights do not open promotions
    $this->actingAs(promoAdmin('9,8_Add,8_Delete'), 'admin');
    $this->get('/admin/promotions/create')->assertForbidden();

    $this->actingAs(promoAdmin('9,9_Add'), 'admin');
    $this->get('/admin/promotions/create')->assertOk();
});

it('shows the active promotions in the home slider, in display order', function () {
    promoRow(['ban_name' => 'Second', 'display_order' => 2, 'EnBanimage' => 'second.jpg']);
    promoRow(['ban_name' => 'First', 'display_order' => 1, 'EnBanimage' => 'first.jpg']);
    promoRow(['ban_name' => 'Off', 'display_order' => 0, 'ban_status' => 0, 'EnBanimage' => 'off.jpg']);
    promoRow(['ban_name' => 'Gone', 'display_order' => 0, 'ban_status' => Promotions::DELETED, 'EnBanimage' => 'gone.jpg']);

    $html = view('banner', ['promotions' => Promotions::shown()->get()])->render();

    expect($html)->toContain('promotionsbanner/first.jpg')->toContain('promotionsbanner/second.jpg')
        ->not->toContain('off.jpg')->not->toContain('gone.jpg')
        ->and(strpos($html, 'first.jpg'))->toBeLessThan(strpos($html, 'second.jpg'));
});
