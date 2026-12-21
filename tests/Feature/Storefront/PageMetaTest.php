<?php

use App\Providers\AppServiceProvider;
use App\Services\PageMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;

// Storefront <title> / meta tags (App\Services\PageMeta) and the header cart badge (AppServiceProvider).

function metaFor(string $path): array
{
    $request = Request::create($path);
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);

    return app(PageMeta::class)->forRequest($request);
}

beforeEach(function () {
    Fixtures::insert('static_pages', ['UniqueKey' => 'home', 'EnTitle' => 'Home', 'meta_title' => 'HardwareCity Home', 'meta_keywords' => 'hardware, tools', 'meta_description' => 'Best hardware store']);
});

it('uses the home page meta on other pages', function () {
    expect(metaFor('/types'))
        ->title->toBe('HardwareCity Home')
        ->description->toBe('Best hardware store')
        ->keywords->toBe('hardware, tools')
        ->canonical_url->toBeNull();
});

it('uses a product\'s own meta, with an encoded canonical link', function () {
    Fixtures::insert('products', ['UniqueKey' => 'drill & bits', 'EnName' => 'Drill and Bits', 'MetaTitle' => 'Cordless Drill', 'MetaKey' => 'drill', 'MetaDesc' => 'A good drill', 'ProdStatus' => 1]);

    expect(metaFor('/prod/' . rawurlencode('drill & bits')))
        ->title->toBe('Cordless Drill')
        ->description->toBe('A good drill')
        ->keywords->toBe('drill')
        ->canonical->toBe(1)
        ->canonical_url->toBe(url('prod/drill%20%26%20bits'));
});

it('falls back to the product name and the home description when the product meta is empty', function () {
    Fixtures::insert('products', ['UniqueKey' => 'hammer', 'EnName' => 'Claw Hammer', 'MetaTitle' => '', 'MetaKey' => '', 'MetaDesc' => '', 'ProdStatus' => 1]);

    expect(metaFor('/prod/hammer'))
        ->title->toBe('Claw Hammer')
        ->description->toBe('Best hardware store')
        ->keywords->toBe('hardware, tools');
});

it('uses brand, category and static page meta, with the name as the fallback title', function () {
    Fixtures::insert('brands', ['UniqueKey' => 'bosch', 'EnName' => 'Bosch', 'meta_title' => 'Bosch Tools', 'meta_keywords' => 'bosch', 'meta_description' => 'Bosch range']);
    Fixtures::insert('types', ['UniqueKey' => 'power-tools', 'EnName' => 'Power Tools', 'meta_title' => '', 'meta_keywords' => '', 'meta_description' => 'All power tools']);
    Fixtures::insert('static_pages', ['UniqueKey' => 'about-us', 'EnTitle' => 'About Us', 'meta_title' => 'About HardwareCity', 'meta_keywords' => '', 'meta_description' => '', 'display_status' => 1]);
    Fixtures::insert('static_pages', ['UniqueKey' => 'promotions', 'EnTitle' => 'Promotions', 'meta_title' => 'Deals', 'meta_keywords' => 'deals', 'meta_description' => 'This month', 'display_status' => 1]);

    expect(metaFor('/brand/bosch'))->title->toBe('Bosch Tools')->description->toBe('Bosch range');
    expect(metaFor('/category/power-tools'))->title->toBe('Power Tools')->description->toBe('All power tools')->keywords->toBe('hardware, tools');
    expect(metaFor('/categories/power-tools'))->title->toBe('Power Tools');
    expect(metaFor('/about-us'))->title->toBe('About HardwareCity')->description->toBe('Best hardware store');
    expect(metaFor('/promotions'))->title->toBe('Deals')->keywords->toBe('deals');
});

it('uses the home meta for a product that does not exist', function () {
    expect(metaFor('/prod/missing'))->title->toBe('HardwareCity Home')->canonical->toBe(1);
});

it('keeps the last path segment for the success page check', function () {
    expect(metaFor('/types')['seo_url'])->toBe('types');
});

function headerCartCount(): int
{
    $provider = new AppServiceProvider(app());

    return (fn () => $this->headerCartCount())->call($provider);
}

it('counts a guest\'s session cart in the header badge', function () {
    session(['cartdata' => [['row_key' => 1, 'productId' => 5], ['row_key' => 2, 'productId' => 6]]]);

    expect(headerCartCount())->toBe(2);
});

it('counts a customer\'s cart lines with one query, leaving out unavailable products', function () {
    $customer = Fixtures::insert('customer_master', ['cust_email' => 'c@example.test', 'cust_status' => 1]);
    $inStock = Fixtures::insert('products', ['UniqueKey' => 'a', 'ProdStatus' => 1, 'Quantity' => 5]);
    $soldOut = Fixtures::insert('products', ['UniqueKey' => 'b', 'ProdStatus' => 1, 'Quantity' => 0]);
    $hidden = Fixtures::insert('products', ['UniqueKey' => 'c', 'ProdStatus' => 0, 'Quantity' => 5]);
    foreach ([$inStock, $inStock, $soldOut, $hidden] as $product) {
        Fixtures::insert('cart_details', ['user_id' => $customer, 'prod_id' => $product, 'prod_quantity' => 1]);
    }
    $this->actingAs(\App\Models\Customer::where('cust_id', $customer)->first(), 'web');

    DB::enableQueryLog();
    expect(headerCartCount())->toBe(2)
        ->and(count(DB::getQueryLog()))->toBe(1);
});
