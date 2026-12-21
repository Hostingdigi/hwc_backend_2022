<?php

use App\Models\Admin;
use App\Models\PageContent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

// Admin > Page Content (module 7): list with search and filters, add, edit, delete (status 2), status, bulk actions.

function pageAdmin(?string $rights = null)
{
    $priority = 0;
    if ($rights !== null) {
        $priority = Fixtures::insert('role_rights', ['rights' => $rights]);
    }

    return Admin::find(Fixtures::insert('admins', [
        'name' => 'Staff', 'username' => 'staff-' . uniqid(), 'designation' => 'Staff', 'password' => Hash::make('x'), 'priority' => $priority,
    ]));
}

function pageRow(array $overrides = []): int
{
    $key = $overrides['UniqueKey'] ?? 'page-' . uniqid();

    return Fixtures::insert('static_pages', $overrides + [
        'EnTitle' => 'Some Page', 'UniqueKey' => $key, 'page_link' => $key, 'menu_type' => 1, 'parent_id' => 0,
        'display_order' => 1, 'display_status' => 1, 'banner_type' => 2, 'rights_to_visible' => '1',
        'meta_keywords' => '', 'meta_description' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function pagePayload(array $overrides = []): array
{
    return $overrides + [
        'EnTitle' => 'Warranty', 'ShortDesc' => 'Notes', 'parent_id' => '0', 'UniqueKey' => 'warranty', 'menu_type' => '5',
        'banner_type' => '2', 'ChContent' => '<p>Two years.</p>', 'meta_title' => 'Warranty', 'meta_keywords' => '',
        'meta_description' => '', 'rights_to_visible' => '1', 'display_status' => '1',
    ];
}

beforeEach(function () {
    $this->actingAs(pageAdmin(), 'admin');
});

it('lists pages with S.NO, menu level and a system badge, without deleted pages', function () {
    $support = pageRow(['EnTitle' => 'SUPPORT', 'UniqueKey' => 'support-x', 'menu_type' => 5]);
    pageRow(['EnTitle' => 'Delivery Info', 'parent_id' => $support, 'menu_type' => 5]);
    pageRow(['EnTitle' => 'FAQ', 'UniqueKey' => 'faq']);
    pageRow(['EnTitle' => 'Old Gone Page', 'display_status' => PageContent::DELETED]);

    $this->get('/admin/static_pages')->assertOk()
        ->assertSee('S.NO')
        ->assertSeeInOrder(['Delivery Info', 'SUPPORT', 'Footer Menu'])
        ->assertSee('System')
        ->assertDontSee('Old Gone Page');
});

it('reads the parent titles and sub page counts in a fixed number of queries', function () {
    $parent = pageRow(['EnTitle' => 'CORPORATE']);
    foreach (range(1, 8) as $i) {
        pageRow(['EnTitle' => "Child {$i}", 'parent_id' => $parent]);
    }

    DB::enableQueryLog();
    $this->get('/admin/static_pages')->assertOk();
    $pageQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'static_pages'));

    expect($pageQueries->count())->toBeLessThanOrEqual(4); // parents, count, page, sub page counts
});

it('searches by title or URL and filters by menu type, level and status', function () {
    $parent = pageRow(['EnTitle' => 'SHOPPING']);
    pageRow(['EnTitle' => 'Gift Cards', 'UniqueKey' => 'gift-cards', 'menu_type' => 5, 'parent_id' => $parent]);
    pageRow(['EnTitle' => 'Careers', 'UniqueKey' => 'jobs', 'menu_type' => 6, 'display_status' => 0]);

    // checked by page URL: a top level title also shows in the "menu level" filter
    $this->get('/admin/static_pages?search=jobs')->assertSee('/jobs')->assertDontSee('/gift-cards');
    $this->get('/admin/static_pages?search=Gift')->assertSee('/gift-cards')->assertDontSee('/jobs');
    $this->get('/admin/static_pages?menu_type=5')->assertSee('/gift-cards')->assertDontSee('/jobs');
    $this->get('/admin/static_pages?parent=' . $parent)->assertSee('/gift-cards')->assertDontSee('/jobs');
    $this->get('/admin/static_pages?parent=top')->assertSee('/jobs')->assertDontSee('/gift-cards');
    $this->get('/admin/static_pages?status=0')->assertSee('/jobs')->assertDontSee('/gift-cards');
    $this->get('/admin/static_pages?search=' . urlencode("%'"))->assertOk()->assertSee('No Records Found');
});

it('shows the add form with the defaults and only top level pages as parents', function () {
    \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes(); // as in local / dev
    $top = pageRow(['EnTitle' => 'TOP HEADING']);
    pageRow(['EnTitle' => 'Child Page', 'parent_id' => $top]);

    $this->get('/admin/static_pages/create')->assertOk()
        ->assertSee('Manage Page Content')->assertSee('sandbox_iframes: false', false)
        ->assertSee('<option value="' . $top . '"', false)
        ->assertDontSee('Child Page');
});

it('creates a page and saves the menu notes, content and empty meta as text', function () {
    $this->post('/admin/static_pages', pagePayload())
        ->assertRedirect('/admin/static_pages')->assertSessionHasNoErrors()->assertSessionHas('success');

    $page = PageContent::where('UniqueKey', 'warranty')->firstOrFail();
    expect($page->EnTitle)->toBe('Warranty')
        ->and($page->page_link)->toBe('warranty')
        ->and($page->EnContent)->toBe('Notes')
        ->and($page->ChContent)->toBe('<p>Two years.</p>')
        ->and($page->meta_keywords)->toBe('')
        ->and((int) $page->menu_type)->toBe(5)
        ->and((int) $page->display_status)->toBe(1);
});

it('shows the saved menu notes on the edit form and keeps them on save', function () {
    $id = pageRow(['EnContent' => 'Keep these notes', 'UniqueKey' => 'warranty']);

    $this->get("/admin/static_pages/{$id}/edit")->assertOk()->assertSee('Keep these notes');
    $this->put("/admin/static_pages/{$id}", pagePayload(['ShortDesc' => 'Keep these notes']))->assertSessionHasNoErrors();

    expect(PageContent::find($id)->EnContent)->toBe('Keep these notes');
});

it('stores a banner image and keeps the old one when none is uploaded', function () {
    Storage::fake('uploads');
    $id = pageRow(['UniqueKey' => 'warranty', 'banner_image' => 'old.jpg']);

    $this->put("/admin/static_pages/{$id}", pagePayload())->assertSessionHasNoErrors();
    expect(PageContent::find($id)->banner_image)->toBe('old.jpg');

    $this->put("/admin/static_pages/{$id}", pagePayload(['banner_image' => UploadedFile::fake()->image('Top Banner.png')]))->assertSessionHasNoErrors();
    $name = PageContent::find($id)->banner_image;
    expect($name)->toEndWith('_top-banner.png');
    Storage::disk('uploads')->assertExists('pagecontent/' . $name);

    $this->put("/admin/static_pages/{$id}", pagePayload(['banner_image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]))
        ->assertSessionHasErrors('banner_image');
});

it('refuses invalid input', function (array $overrides, string $field) {
    pageRow(['UniqueKey' => 'taken']);

    $this->post('/admin/static_pages', pagePayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no title' => [['EnTitle' => ' '], 'EnTitle'],
    'no URL' => [['UniqueKey' => ''], 'UniqueKey'],
    'URL with a slash' => [['UniqueKey' => 'a/b'], 'UniqueKey'],
    'URL with a space' => [['UniqueKey' => 'a b'], 'UniqueKey'],
    'URL already used' => [['UniqueKey' => 'taken'], 'UniqueKey'],
    'URL of a site page' => [['UniqueKey' => 'cart'], 'UniqueKey'],
    'unknown menu type' => [['menu_type' => '9'], 'menu_type'],
    'unknown parent' => [['parent_id' => '999999'], 'parent_id'],
    'unknown status' => [['display_status' => '2'], 'display_status'],
]);

it('lets a new page reuse the URL of a deleted page', function () {
    pageRow(['UniqueKey' => 'warranty', 'display_status' => PageContent::DELETED]);

    $this->post('/admin/static_pages', pagePayload())->assertSessionHasNoErrors();
});

it('only offers top level pages as parents and keeps a page with sub pages at the top', function () {
    $top = pageRow(['EnTitle' => 'TOP HEADING']);
    $child = pageRow(['EnTitle' => 'Child Page', 'parent_id' => $top]);
    $other = pageRow(['EnTitle' => 'Other', 'UniqueKey' => 'warranty']);

    // a sub page cannot be a parent (menus have two levels)
    $this->put("/admin/static_pages/{$other}", pagePayload(['parent_id' => (string) $child]))->assertSessionHasErrors('parent_id');
    // a page cannot be its own parent
    $this->put("/admin/static_pages/{$top}", pagePayload(['UniqueKey' => 'top-heading', 'parent_id' => (string) $top]))->assertSessionHasErrors('parent_id');
    // a page with sub pages cannot move under another page
    $this->put("/admin/static_pages/{$top}", pagePayload(['UniqueKey' => 'top-heading', 'parent_id' => (string) $other]))->assertSessionHasErrors('parent_id');

    $this->put("/admin/static_pages/{$other}", pagePayload(['parent_id' => (string) $top]))->assertSessionHasNoErrors();
    expect((int) PageContent::find($other)->parent_id)->toBe($top);
});

it('keeps the URL of a system page', function () {
    $id = pageRow(['EnTitle' => 'FAQ', 'UniqueKey' => 'faq']);

    $this->get("/admin/static_pages/{$id}/edit")->assertOk()->assertSee('readonly', false);
    $this->put("/admin/static_pages/{$id}", pagePayload(['EnTitle' => 'Questions', 'UniqueKey' => 'questions']))->assertSessionHasNoErrors();

    $page = PageContent::find($id);
    expect($page->UniqueKey)->toBe('faq')->and($page->EnTitle)->toBe('Questions');
});

it('deletes a page by setting status 2 and logs it', function () {
    Log::spy();
    $id = pageRow(['EnTitle' => 'Old Promo']);

    $this->post("/admin/static_pages/{$id}/destroy")->assertRedirect('/admin/static_pages')->assertSessionHas('success');

    expect((int) DB::table('static_pages')->where('Id', $id)->value('display_status'))->toBe(PageContent::DELETED);
    Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'Static pages deleted'))->once();

    // gone from the edit screen
    $this->withoutExceptionHandling();
    expect(fn () => $this->get("/admin/static_pages/{$id}/edit"))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('refuses to delete a system page or a page with sub pages', function () {
    $faq = pageRow(['EnTitle' => 'FAQ', 'UniqueKey' => 'faq']);
    $parent = pageRow(['EnTitle' => 'SUPPORT']);
    pageRow(['parent_id' => $parent]);

    $this->post("/admin/static_pages/{$faq}/destroy")->assertSessionHas('error', fn ($m) => str_contains($m, 'used by the site'));
    $this->post("/admin/static_pages/{$parent}/destroy")->assertSessionHas('error', fn ($m) => str_contains($m, 'sub pages'));

    expect(PageContent::notDeleted()->count())->toBe(3);
});

it('toggles the status from the saved value', function () {
    $id = pageRow(['display_status' => 1]);

    $this->post("/admin/static_pages/{$id}/0/updatestatus")->assertSessionHas('success'); // URL says 0, saved is 1
    expect((int) PageContent::find($id)->display_status)->toBe(0);

    $this->post("/admin/static_pages/{$id}/0/updatestatus");
    expect((int) PageContent::find($id)->display_status)->toBe(1);
});

it('bulk deletes the pages it can and explains the ones it cannot', function () {
    $a = pageRow();
    $b = pageRow();
    $faq = pageRow(['EnTitle' => 'FAQ', 'UniqueKey' => 'faq']);

    $this->post('/admin/static_pages/bulkupdate', ['bulk_action' => 'delete', 'pagecontentids' => [$a, $b, $faq]])
        ->assertSessionHas('success', '2 page(s) deleted.')
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'FAQ'));

    expect(PageContent::notDeleted()->pluck('Id')->all())->toBe([$faq]);
});

it('bulk updates the display order of the ticked pages', function () {
    $a = pageRow(['display_order' => 1]);
    $b = pageRow(['display_order' => 1]);

    $this->post('/admin/static_pages/bulkupdate', [
        'bulk_action' => 'update_disporder', 'pagecontentids' => [$a], "display_order{$a}" => '7', "display_order{$b}" => '9',
    ])->assertSessionHas('success');

    expect((int) PageContent::find($a)->display_order)->toBe(7)
        ->and((int) PageContent::find($b)->display_order)->toBe(1); // not ticked

    $this->post('/admin/static_pages/bulkupdate', ['bulk_action' => 'update_disporder', 'pagecontentids' => [$a], "display_order{$a}" => 'x'])
        ->assertSessionHas('error');
    expect((int) PageContent::find($a)->display_order)->toBe(7);
});

it('checks the add, edit, delete, status and bulk rights', function () {
    $id = pageRow();
    $this->actingAs(pageAdmin('7'), 'admin');

    $this->get('/admin/static_pages')->assertOk()->assertDontSee('/admin/static_pages/create', false)->assertDontSee('bulk_action', false);
    $this->get('/admin/static_pages/create')->assertForbidden();
    $this->post('/admin/static_pages', pagePayload())->assertForbidden();
    $this->get("/admin/static_pages/{$id}/edit")->assertForbidden();
    $this->put("/admin/static_pages/{$id}", pagePayload())->assertForbidden();
    $this->post("/admin/static_pages/{$id}/1/updatestatus")->assertForbidden();
    $this->post("/admin/static_pages/{$id}/destroy")->assertForbidden();
    $this->post('/admin/static_pages/bulkupdate', ['bulk_action' => 'delete', 'pagecontentids' => [$id]])->assertForbidden();

    // bulk rights alone do not allow deleting
    $this->actingAs(pageAdmin('7,7_Bulk Action'), 'admin');
    $this->post('/admin/static_pages/bulkupdate', ['bulk_action' => 'delete', 'pagecontentids' => [$id]])->assertForbidden();

    expect(PageContent::notDeleted()->count())->toBe(1);
});

it('shows "page not found" for the URL of a deleted page', function () {
    pageRow(['EnTitle' => 'Page Not Found', 'UniqueKey' => 'page-not-found', 'ChContent' => 'Sorry, no such page']);
    pageRow(['EnTitle' => 'Old Promo', 'UniqueKey' => 'old-promo', 'ChContent' => 'Old promo text', 'display_status' => PageContent::DELETED]);

    $controller = app(\App\Http\Controllers\HomeController::class);
    $view = $controller->staticpages('old-promo');

    expect($view->getData()['staticpage']->UniqueKey)->toBe('page-not-found');
});

it('shows "page not found" for an in-active page and the page itself when active', function () {
    pageRow(['EnTitle' => 'Page Not Found', 'UniqueKey' => 'page-not-found', 'ChContent' => 'Sorry, no such page']);
    $id = pageRow(['EnTitle' => 'Now Page', 'UniqueKey' => 'no-w', 'ChContent' => 'Now text', 'display_status' => PageContent::INACTIVE]);
    $controller = app(\App\Http\Controllers\HomeController::class);

    expect($controller->staticpages('no-w')->getData()['staticpage']->UniqueKey)->toBe('page-not-found');

    DB::table('static_pages')->where('Id', $id)->update(['display_status' => PageContent::ACTIVE]);
    expect($controller->staticpages('no-w')->getData()['staticpage']->UniqueKey)->toBe('no-w');
});
