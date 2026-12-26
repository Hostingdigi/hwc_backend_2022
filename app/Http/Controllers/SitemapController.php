<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\PageContent;
use App\Models\Product;
use App\Services\SiteLayout;
use Illuminate\Support\Carbon;

/**
 * /sitemap.xml, for search engines (named in public/robots.txt): the public pages, categories, brands
 * and products, read from the database on every request so it is never out of date. The page for
 * visitors is /site-map (HomeController::sitemap).
 *
 * One file may hold 50,000 URLs; the shop has about 15,000. Past that it must be split (sitemap index).
 */
class SitemapController extends Controller
{
    /** Pages with their own route, so they need no text in static_pages */
    private const ROUTE_PAGES = ['types', 'brands', 'promotions', 'new-arrival'];

    /** Static pages shown without text of their own */
    private const PAGES_WITHOUT_TEXT = ['contact-us', 'feedback', 'site-map'];

    /** Active static pages that are not for search results */
    private const EXCLUDED = ['home', 'page-not-found', 'thankyou', 'login', 'invoice'];

    public function __invoke()
    {
        return response()->stream(function () {
            echo '<?xml version="1.0" encoding="UTF-8"?>', "\n",
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";

            $this->url('/');
            foreach (self::ROUTE_PAGES as $path) {
                $this->url($path);
            }
            $this->pages();
            $this->categories();
            $this->brands();
            $this->products();

            echo '</urlset>', "\n";
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function pages(): void
    {
        PageContent::where('display_status', PageContent::ACTIVE)
            ->whereNotIn('UniqueKey', array_merge(self::EXCLUDED, self::ROUTE_PAGES))
            // Menu headings (Shopping, Support, ...) are rows without text: not pages
            ->where(fn ($q) => $q->whereRaw("TRIM(IFNULL(ChContent, '')) != ''")->orWhereIn('UniqueKey', self::PAGES_WITHOUT_TEXT))
            ->where('UniqueKey', '!=', '')->orderBy('Id')->toBase()->get(['UniqueKey', 'updated_at'])
            ->each(fn ($page) => $this->url(rawurlencode($page->UniqueKey), $page->updated_at));
    }

    /** The menu tree, so a category under an inactive one is left out. */
    private function categories(): void
    {
        $walk = function ($categories) use (&$walk) {
            foreach ($categories as $category) {
                $children = collect($category['subcategories'] ?? []);
                // As in the menus: a category with sub categories opens their list, any other its products
                $this->url(($children->isEmpty() ? 'category/' : 'categories/') . rawurlencode($category['unique_key']));
                $walk($children);
            }
        };
        $walk(SiteLayout::categories());
    }

    private function brands(): void
    {
        Brand::where('BrandStatus', Brand::ACTIVE)->where('UniqueKey', '!=', '')
            ->selectRaw('UniqueKey, MAX(updated_at) AS updated_at')->groupBy('UniqueKey')->toBase()->get()
            ->each(fn ($brand) => $this->url('brand/' . rawurlencode($brand->UniqueKey), $brand->updated_at));
    }

    /** Same address as the canonical link of the product page (PageMeta). */
    private function products(): void
    {
        Product::where('ProdStatus', 1)->ofActiveBrand()->where('UniqueKey', '!=', '')
            ->selectRaw('UniqueKey, MAX(updated_at) AS updated_at')->groupBy('UniqueKey')->toBase()->get()
            ->each(fn ($product) => $this->url('prod/' . rawurlencode(trim($product->UniqueKey)), $product->updated_at));
    }

    private function url(string $path, ?string $updated = null): void
    {
        echo '<url><loc>', htmlspecialchars(url($path), ENT_XML1 | ENT_QUOTES), '</loc>',
            $updated ? '<lastmod>' . Carbon::parse($updated)->toDateString() . '</lastmod>' : '',
            "</url>\n";
    }
}
