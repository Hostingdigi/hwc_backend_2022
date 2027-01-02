<?php

use App\Support\WebpImages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\ApiV2\ApiV2Fixtures;
use Tests\Support\Fixtures;

// Home page speed: category product counts, WebP copies of pictures, and the preloaded first slide.

uses(ApiV2Fixtures::class);

const SPEED_FILE = 'zz speed test.jpg';

afterEach(function () {
    File::delete([public_path('uploads/promotionsbanner/' . SPEED_FILE), WebpImages::copyPath('promotionsbanner', SPEED_FILE)]);
    // remove the folders this test made, when nothing else is in them
    foreach (['uploads/promotionsbanner', 'uploads/webp/promotionsbanner', 'uploads/webp'] as $dir) {
        @rmdir(public_path($dir));
    }
});

function speedPicture(): string
{
    File::ensureDirectoryExists(public_path('uploads/promotionsbanner'));
    $image = imagecreatetruecolor(2400, 400);
    for ($x = 0; $x < 2400; $x += 4) {
        imagefilledrectangle($image, $x, 0, $x + 3, 399, imagecolorallocate($image, (int) ($x / 10), 120, 255 - (int) ($x / 10)));
    }
    imagejpeg($image, $path = public_path('uploads/promotionsbanner/' . SPEED_FILE), 100);

    return $path;
}

it('counts the products of the home categories with their sub categories in one query', function () {
    $this->seedStore();
    Cache::forget('home:category-counts');
    DB::table('types')->where('TypeId', 10)->update(['offerCategory' => 1]);
    $shown = DB::table('products')->where('ProdStatus', 1)->count();

    DB::enableQueryLog();
    $this->get('/')->assertOk()->assertSee("<p>{$shown} Products</p>", false);
    $counting = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'count(*)') && str_contains($sql, '`products`'));
    expect($counting)->toHaveCount(1);
});

it('makes a smaller WebP copy, keeps the original, and uses the copy only while it is current', function () {
    $path = speedPicture();
    $original = url('uploads/promotionsbanner/zz%20speed%20test.jpg');
    expect(WebpImages::url('promotionsbanner', SPEED_FILE, $original))->toBe($original);

    $this->artisan('images:webp', ['--folder' => 'promotionsbanner'])->assertSuccessful();
    $copy = WebpImages::copyPath('promotionsbanner', SPEED_FILE);
    expect(is_file($path))->toBeTrue()->and(filesize($copy))->toBeGreaterThan(0)->toBeLessThan(filesize($path))
        ->and(getimagesize($copy)[0])->toBe(1920)
        ->and(WebpImages::url('promotionsbanner', SPEED_FILE, $original))->toBe(url('uploads/webp/promotionsbanner/zz%20speed%20test.jpg.webp'))
        // the original is on another site: leave its address alone
        ->and(WebpImages::url('promotionsbanner', SPEED_FILE, 'https://elsewhere.test/uploads/promotionsbanner/x.png'))->toBe('https://elsewhere.test/uploads/promotionsbanner/x.png');

    touch($path, time() + 60); // replaced in admin
    clearstatcache();
    expect(WebpImages::url('promotionsbanner', SPEED_FILE, $original))->toBe($original);
});

it('removes the copy of a deleted picture, and nothing else', function () {
    $path = speedPicture();
    $this->artisan('images:webp', ['--folder' => 'promotionsbanner'])->assertSuccessful();
    $copy = WebpImages::copyPath('promotionsbanner', SPEED_FILE);

    $this->artisan('images:webp', ['--folder' => 'promotionsbanner'])->assertSuccessful();
    expect(is_file($copy))->toBeTrue()->and(is_file($path))->toBeTrue();

    unlink($path);
    $this->artisan('images:webp', ['--folder' => 'promotionsbanner'])->expectsOutputToContain('removed (original gone): 1')->assertSuccessful();
    expect(is_file($copy))->toBeFalse();
});

it('shrinks card pictures to 660px, and leaves banners at full width', function () {
    // an empty public folder of its own, so the real uploads are not touched
    $public = storage_path('framework/testing/webp-public');
    $this->app->usePublicPath($public);
    foreach (['product' => 660, 'brands' => 660, 'category' => 660, 'bannermaster' => 1920] as $folder => $width) {
        File::ensureDirectoryExists("{$public}/uploads/{$folder}");
        imagejpeg(imagecreatetruecolor(2000, 500), "{$public}/uploads/{$folder}/a.jpg", 100);

        WebpImages::generate(10, $folder);
        expect(getimagesize(WebpImages::copyPath($folder, 'a.jpg'))[0])->toBe($width);
    }
    File::deleteDirectory($public);
});

it('loads the "By Brands" menu pictures only when needed', function () {
    $this->seedStore();
    Cache::forget('site:header');
    DB::table('brands')->update(['PopularBrand' => 1, 'ParentLevel' => 0]);

    $html = $this->get('/')->assertOk()->getContent();
    preg_match('/<div id="brand_menu">.*?VIEW ALL BRANDS/s', $html, $menu);
    expect($menu[0] ?? '')->toContain('<img data-src=')->and(preg_match('/<img[^>]*\ssrc=/', $menu[0]))->toBe(0);
});

it('names the slider links for screen readers, and claims no list box', function () {
    $this->seedStore();
    Fixtures::insert('promotions', ['ban_name' => 'Makita "Big" Sale', 'ban_link' => '#', 'EnBanimage' => 'a.jpg', 'ban_status' => 1, 'display_order' => 1]);
    Fixtures::insert('banner_ads', ['ban_name' => 'Ad', 'PageId' => 'home', 'EnBanimage' => 'b.jpg', 'ban_status' => 1, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()]);

    $this->get('/')->assertOk()->assertSee('aria-label="Makita &quot;Big&quot; Sale"', false)
        ->assertSee('carousel-inner mb-5', false)->assertDontSee('role="listbox"', false);
});

it('preloads the first slide of the home page', function () {
    $this->seedStore();
    Fixtures::insert('promotions', ['ban_name' => 'Slide', 'ban_link' => '#', 'EnBanimage' => 'first slide.jpg', 'ban_status' => 1, 'display_order' => 1]);
    config(['shop.img_url' => 'https://media.test']);

    // before the stylesheets, so it is the first thing fetched
    $this->get('/')->assertOk()->assertSeeInOrder(['<link rel="preload" as="image" href="https://media.test/uploads/promotionsbanner/first%20slide.jpg" fetchpriority="high">', 'rel="stylesheet"'], false);
});
