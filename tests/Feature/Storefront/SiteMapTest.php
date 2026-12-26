<?php

use Tests\Support\Fixtures;

// /site-map: built from the active menu pages, categories and brands.

beforeEach(function () {
    Fixtures::insert('static_pages', ['UniqueKey' => 'site-map', 'EnTitle' => 'Site Map', 'menu_type' => 6, 'display_status' => 1]);
});

it('links to active pages, categories and brands only', function () {
    $support = Fixtures::insert('static_pages', ['UniqueKey' => 'support', 'EnTitle' => 'SUPPORT', 'menu_type' => 5, 'parent_id' => 0, 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'faq', 'EnTitle' => 'FAQ', 'menu_type' => 5, 'parent_id' => $support, 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'new-arrival', 'EnTitle' => 'NEW ARRIVALS', 'menu_type' => 4, 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'secret', 'EnTitle' => 'Secret Page', 'menu_type' => 4, 'display_status' => 0]);
    Fixtures::insert('types', ['TypeId' => 10, 'EnName' => 'Tools', 'UniqueKey' => 'tools', 'ParentLevel' => 0, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 11, 'EnName' => 'Drills & Bits', 'UniqueKey' => 'drills&bits', 'ParentLevel' => 10, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 12, 'EnName' => 'Old Stuff', 'UniqueKey' => 'old-stuff', 'ParentLevel' => 0, 'TypeStatus' => 0]);
    Fixtures::insert('brands', ['EnName' => 'Bosch', 'UniqueKey' => 'bosch', 'BrandStatus' => 1]);
    Fixtures::insert('brands', ['EnName' => 'Gone Brand', 'UniqueKey' => 'gone', 'BrandStatus' => 0]);

    $this->get('/site-map')->assertOk()
        ->assertViewIs('frontend.sitemap')
        ->assertSeeInOrder(['SUPPORT', url('faq'), 'MORE', url('new-arrival')], false)
        ->assertSee(url('categories/tools'), false)
        ->assertSee(url('category/drills%26bits'), false)
        ->assertSee(url('brand/bosch'), false)
        ->assertDontSee('Secret Page')->assertDontSee('Old Stuff')->assertDontSee('Gone Brand');
});

it('works with only the page itself', function () {
    $this->get('/site-map')->assertOk()->assertSee('Site Map');
});
