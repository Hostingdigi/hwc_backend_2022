<?php

use Tests\Support\Fixtures;

// /sitemap.xml (SitemapController): the URLs search engines may index.

function sitemapUrls($test): array
{
    $response = $test->get('/sitemap.xml')->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/xml; charset=UTF-8')
        ->and($response->headers->getCookies())->toBe([]);

    $xml = simplexml_load_string($response->streamedContent());
    expect($xml)->not->toBeFalse()->and($xml->getName())->toBe('urlset');

    $urls = [];
    foreach ($xml->url as $url) {
        $urls[(string) $url->loc] = (string) $url->lastmod;
    }

    return $urls;
}

it('is valid XML without any data', function () {
    expect(sitemapUrls($this))->toHaveKeys([url('/'), url('types'), url('brands'), url('promotions'), url('new-arrival')]);
});

it('lists public pages, categories, brands and products only', function () {
    Fixtures::insert('static_pages', ['UniqueKey' => 'about-us', 'EnTitle' => 'About', 'ChContent' => 'Text', 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'contact-us', 'EnTitle' => 'Contact', 'ChContent' => '', 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'support', 'EnTitle' => 'SUPPORT', 'ChContent' => '', 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'page-not-found', 'EnTitle' => '404', 'ChContent' => 'Sorry', 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'draft', 'EnTitle' => 'Draft', 'ChContent' => 'Text', 'display_status' => 0]);
    Fixtures::insert('types', ['TypeId' => 10, 'EnName' => 'Tools', 'UniqueKey' => 'tools', 'ParentLevel' => 0, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 11, 'EnName' => 'Drills & Bits', 'UniqueKey' => 'drills&bits', 'ParentLevel' => 10, 'TypeStatus' => 1]);
    Fixtures::insert('types', ['TypeId' => 12, 'EnName' => 'Old', 'UniqueKey' => 'old', 'ParentLevel' => 0, 'TypeStatus' => 0]);
    Fixtures::insert('brands', ['BrandId' => 7, 'EnName' => 'Bosch', 'UniqueKey' => 'bosch', 'BrandStatus' => 1]);
    Fixtures::insert('brands', ['BrandId' => 8, 'EnName' => 'Gone', 'UniqueKey' => 'gone', 'BrandStatus' => 0]);
    Fixtures::insert('products', ['UniqueKey' => 'drill & "bit" <1>', 'EnName' => 'Drill', 'ProdStatus' => 1, 'Brand' => 7, 'updated_at' => '2026-03-05 10:00:00']);
    Fixtures::insert('products', ['UniqueKey' => 'inactive', 'EnName' => 'Inactive', 'ProdStatus' => 0, 'Brand' => 7]);
    Fixtures::insert('products', ['UniqueKey' => 'gone-brand', 'EnName' => 'Gone brand', 'ProdStatus' => 1, 'Brand' => 8]);

    $urls = sitemapUrls($this);

    expect(array_keys($urls))->toEqualCanonicalizing([
        url('/'), url('types'), url('brands'), url('promotions'), url('new-arrival'),
        url('about-us'), url('contact-us'),
        url('categories/tools'), url('category/drills%26bits'), url('brand/bosch'),
        url('prod/' . rawurlencode('drill & "bit" <1>')),
    ])->and($urls[url('prod/' . rawurlencode('drill & "bit" <1>'))])->toBe('2026-03-05');
});
