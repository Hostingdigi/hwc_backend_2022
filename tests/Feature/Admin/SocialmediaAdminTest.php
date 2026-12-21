<?php

use App\Models\Admin;
use App\Models\Socialmedia;
use App\Services\SiteLayout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;

// Admin > Social Media (module 14): the footer's social links, all edited on one page.

function socialAdmin(?string $rights = null)
{
    $priority = $rights === null ? 0 : Fixtures::insert('role_rights', ['rights' => $rights]);

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

beforeEach(function () {
    foreach ([1 => 'Facebook', 2 => 'Instagram', 5 => 'Pinterest'] as $id => $name) {
        Fixtures::insert('socialmedia', ['id' => $id, 'name' => $name, 'sociallink' => $id === 5 ? '' : "https://{$name}.test/hwc", 'status' => $id === 5 ? 0 : 1, 'display_order' => $id]);
    }
    SiteLayout::flush();
    $this->actingAs(socialAdmin(), 'admin');
});

function socialPayload(array $overrides = []): array
{
    return $overrides + [
        'status_1' => '1', 'sociallink_1' => 'https://Facebook.test/hwc', 'display_order_1' => '1',
        'status_2' => '1', 'sociallink_2' => 'https://Instagram.test/hwc', 'display_order_2' => '2',
        'sociallink_5' => '', 'display_order_5' => '5',
    ];
}

it('shows every network with its link, order and footer icon', function () {
    $this->get('/admin/socialmedia')->assertOk()
        ->assertSeeInOrder(['Facebook', 'Instagram', 'Pinterest'])
        ->assertSee('https://Facebook.test/hwc')
        ->assertSee('images/fb.png', false)
        ->assertSee('fa fa-pinterest', false);
});

it('saves only the rows that changed and updates the cached footer', function () {
    expect(SiteLayout::header()['social_media']->pluck('name')->all())->toBe(['Facebook', 'Instagram']); // cached

    DB::enableQueryLog();
    $this->post('/admin/socialmedia', socialPayload([
        'status_5' => '1', 'sociallink_5' => ' https://pinterest.test/hwc ', 'display_order_5' => '0',
        'status_2' => null,
    ]))->assertRedirect('/admin/socialmedia')->assertSessionHasNoErrors()->assertSessionHas('success');

    $updates = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'update `socialmedia`'));
    expect($updates)->toHaveCount(2); // Instagram off, Pinterest on (Facebook unchanged)

    expect(Socialmedia::find(5)->sociallink)->toBe('https://pinterest.test/hwc')
        ->and((int) Socialmedia::find(2)->status)->toBe(0)
        ->and(SiteLayout::header()['social_media']->pluck('name')->all())->toBe(['Pinterest', 'Facebook']);
});

it('refuses a ticked network without a link and links that are not web addresses', function (array $overrides, string $field) {
    $this->post('/admin/socialmedia', socialPayload($overrides))->assertSessionHasErrors($field);
    expect((int) Socialmedia::find(5)->status)->toBe(0);
})->with([
    'ticked with no link' => [['status_5' => '1', 'sociallink_5' => ''], 'sociallink_5'],
    'not a web address' => [['sociallink_1' => 'facebook.com/hwc'], 'sociallink_1'],
    'javascript link' => [['sociallink_1' => 'javascript:alert(1)'], 'sociallink_1'],
    'bad order' => [['display_order_2' => 'first'], 'display_order_2'],
]);

it('shows the footer icons of the active links only', function () {
    auth('admin')->logout();
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('https://Facebook.test/hwc')->toContain('images/insta.png')->not->toContain('fa-pinterest');
});

it('is limited to admins with the Social Media module', function () {
    $this->actingAs(socialAdmin('13'), 'admin');
    $this->get('/admin/socialmedia')->assertForbidden();
    $this->post('/admin/socialmedia', socialPayload())->assertForbidden();

    $this->actingAs(socialAdmin('14'), 'admin');
    $this->get('/admin/socialmedia')->assertOk();
});
