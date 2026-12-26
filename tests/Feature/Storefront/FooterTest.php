<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// Storefront footer (includes/footer.blade.php): cached menus and social links, plus the Blog link.

it('shows the bottom menu links, the social links and the Blog link', function () {
    Fixtures::insert('static_pages', ['UniqueKey' => 'privacy-policy', 'EnTitle' => 'Privacy Policy', 'menu_type' => 6, 'display_status' => 1, 'display_order' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'terms', 'EnTitle' => 'Terms of Use', 'menu_type' => 6, 'display_status' => 1, 'display_order' => 2]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'hidden', 'EnTitle' => 'Hidden Page', 'menu_type' => 6, 'display_status' => 0, 'display_order' => 3]);
    Fixtures::insert('socialmedia', ['id' => 1, 'sociallink' => 'https://facebook.example/hwc', 'status' => 1, 'display_order' => 1]);

    $this->get('/login')->assertOk()
        ->assertSeeInOrder(['Privacy Policy', 'Terms of Use', 'Blog'])
        ->assertDontSee('Hidden Page')
        ->assertSee('https://facebook.example/hwc')
        ->assertSee('https://blogs.hardwarecity.com.sg/');
});

it('reads the footer menus from the cache after the first page', function () {
    Fixtures::insert('static_pages', ['UniqueKey' => 'privacy-policy', 'EnTitle' => 'Privacy Policy', 'menu_type' => 6, 'display_status' => 1]);
    $this->get('/login')->assertOk();

    DB::enableQueryLog();
    $this->get('/login')->assertOk()->assertSee('Privacy Policy');
    // Menu and social link queries only (the page's own meta tags still read static_pages)
    $footerQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '`menu_type`') || str_contains($q['query'], '`socialmedia`'));

    expect($footerQueries->pluck('query')->all())->toBe([]);
});

it('links the phone number in the header and footer', function () {
    DB::table('settings')->delete();
    Fixtures::insert('settings', ['id' => 1, 'company_phone' => '+65 6266 0802', 'admin_email' => 'sales@example.com']);

    // header, mobile header, footer
    expect(substr_count($this->get('/login')->assertOk()->getContent(), 'href="tel:+6562660802"'))->toBe(3);
});
