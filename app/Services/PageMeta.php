<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PageContent;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * The <title>, meta description / keywords and canonical link of a storefront page (layouts.app).
 *
 * Product, brand, category and static pages use their own meta fields; an empty one falls back to
 * the page's name (title) or to the home page's meta (description, keywords). Every other page uses
 * the home page's meta. The key comes from the route parameter, already URL-decoded, so keys with
 * "&", "%" or spaces work. One or two small queries per page.
 */
class PageMeta
{
    private ?array $home = null;

    /**
     * @return array{title: string, description: string, keywords: string, canonical: int, canonical_url: ?string, seo_url: string}
     */
    public function forRequest(Request $request): array
    {
        $route = $request->route();
        $segments = $request->segments();

        $meta = [
            'title' => '', 'description' => '', 'keywords' => '',
            'canonical' => 0, 'canonical_url' => null,
            // Last path segment, decoded; the layout also uses it to spot the order success page
            'seo_url' => rawurldecode((string) end($segments)),
        ];

        $page = null; // [title, description, keywords, fallback title]
        $key = fn (string $name) => $route && is_string($route->parameter($name)) ? trim($route->parameter($name)) : '';

        if ($request->is('prod/*') && ($k = $key('product')) !== '') {
            $product = Product::where('UniqueKey', $k)->where('ProdStatus', 1)->ofActiveBrand()->first(['EnName', 'MetaTitle', 'MetaKey', 'MetaDesc']);
            $page = $product ? [$product->MetaTitle, $product->MetaDesc, $product->MetaKey, $product->EnName] : null;
            $meta['canonical'] = 1;
            $meta['canonical_url'] = url('prod/' . rawurlencode($k));
        } elseif ($request->is('promotions')) {
            $page = $this->pageContent('promotions');
        } elseif ($request->is('brand/*') && ($k = $key('brand')) !== '') {
            $brand = Brand::where('UniqueKey', $k)->where('BrandStatus', Brand::ACTIVE)->first(['EnName', 'meta_title', 'meta_keywords', 'meta_description']);
            $page = $brand ? [$brand->meta_title, $brand->meta_description, $brand->meta_keywords, $brand->EnName] : null;
        } elseif ($request->is('category/*', 'categories/*') && ($k = $key('category')) !== '') {
            $category = Category::where('UniqueKey', $k)->first(['EnName', 'meta_title', 'meta_keywords', 'meta_description']);
            $page = $category ? [$category->meta_title, $category->meta_description, $category->meta_keywords, $category->EnName] : null;
        } elseif (str_contains((string) $route?->getActionName(), '@staticpages') && ($k = $key('urlkey')) !== '') {
            $page = $this->pageContent($k);
        }

        [$title, $description, $keywords, $name] = $page ?? ['', '', '', ''];
        $home = (trim((string) $title) === '' && trim((string) $name) === '') || trim((string) $description) === '' || trim((string) $keywords) === ''
            ? $this->home() : null;

        $meta['title'] = $this->first($title, $name, $home['title'] ?? '', config('app.name'));
        $meta['description'] = $this->first($description, $home['description'] ?? '');
        $meta['keywords'] = $this->first($keywords, $home['keywords'] ?? '');

        return $meta;
    }

    /** [meta title, description, keywords, page title] of a static page, or null */
    private function pageContent(string $key): ?array
    {
        $page = PageContent::where('UniqueKey', $key)->where('display_status', PageContent::ACTIVE)->first(['EnTitle', 'meta_title', 'meta_keywords', 'meta_description']);

        return $page ? [$page->meta_title, $page->meta_description, $page->meta_keywords, $page->EnTitle] : null;
    }

    private function home(): array
    {
        if ($this->home === null) {
            $page = PageContent::where('UniqueKey', 'home')->first(['meta_title', 'meta_keywords', 'meta_description']);
            $this->home = [
                'title' => (string) $page?->meta_title,
                'description' => (string) $page?->meta_description,
                'keywords' => (string) $page?->meta_keywords,
            ];
        }

        return $this->home;
    }

    private function first(...$values): string
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }
}
