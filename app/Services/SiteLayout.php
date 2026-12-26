<?php

namespace App\Services;

use App\Models\Announcements;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PageContent;
use App\Models\Settings;
use App\Models\Socialmedia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The parts of every storefront page that are the same for every visitor: the category menu, the
 * header (announcements, contact, main menu, popular brands) and the footer menus.
 *
 * They used to be rebuilt on every page view with one query per category and per sub category
 * (~350 queries). Now they are built with a handful of queries and cached.
 *
 * Cached as plain arrays (cache.serializable_classes is false: objects cannot be read back from the
 * cache) and turned back into the collections / objects the views use when read.
 *
 * The cache is cleared when the admin saves categories, brands, pages, announcements, social media or
 * settings (FlushSiteLayoutCache middleware), when one of those models is saved / deleted directly
 * (AppServiceProvider), and in any case expires after TTL seconds.
 */
class SiteLayout
{
    public const TTL = 600; // 10 minutes: backstop for changes made outside the admin screens

    private const KEYS = ['site:category-menu', 'site:header', 'site:footer-menus', 'site:bottom-menus'];

    /**
     * Active categories as a 3-level tree, same shape as before (collections at every level):
     * [['id', 'name', 'unique_key', 'subcategories' => [['id', 'name', 'unique_key', 'subcategories' => [['id', 'name', 'unique_key']]]]]]
     */
    public static function categories(): Collection
    {
        $tree = Cache::remember('site:category-menu', self::TTL, function () {
            // One query for every level, then the tree is built in memory.
            $byParent = Category::selectRaw('TypeId, ParentLevel, LOWER(UniqueKey) as UniqueKey, EnName')
                ->where('TypeStatus', 1)->orderBy('DisplayOrder')->get()
                ->groupBy('ParentLevel');

            $node = fn ($c) => ['id' => $c->TypeId, 'name' => $c->EnName, 'unique_key' => $c->UniqueKey];
            $children = fn ($parentId) => $byParent->get($parentId, collect());

            return $children(0)->map(fn ($category) => $node($category) + [
                'subcategories' => $children($category->TypeId)->map(fn ($sub) => $node($sub) + [
                    'subcategories' => $children($sub->TypeId)->map($node)->values()->all(),
                ])->values()->all(),
            ])->values()->all();
        });

        return collect($tree)->map(fn ($category) => array_merge($category, [
            'subcategories' => collect($category['subcategories'])->map(fn ($sub) => array_merge($sub, [
                'subcategories' => collect($sub['subcategories']),
            ])),
        ]));
    }

    /**
     * @return array{announcements: string, settings: array, main_menus: Collection, brands: Collection, social_media: Collection}
     *         (main_menus / brands / social_media hold objects: $menu->UniqueKey, $brand->Image, ...)
     */
    public static function header(): array
    {
        $header = Cache::remember('site:header', self::TTL, function () {
            $settings = Settings::select('company_phone', 'admin_email')->first();

            return [
                'announcements' => Announcements::shown()->pluck('message')
                    ->map(fn ($message) => Announcements::plainText($message))->implode(''),
                'settings' => [
                    'company_phone' => (string) ($settings->company_phone ?? ''),
                    'admin_email' => (string) ($settings->admin_email ?? ''),
                ],
                'main_menus' => PageContent::select(['UniqueKey', 'EnTitle'])->whereIn('menu_type', [2, 4])
                    // ->where(['parent_id' => 0, 'display_status' => 1])->orderBy('display_order')->get()->toArray(),
                    ->where('display_status', 1)->orderBy('display_order')->get()->toArray(),
                'brands' => Brand::selectRaw('Image, LOWER(UniqueKey) as UniqueKey, EnName')
                    ->where(['BrandStatus' => 1, 'ParentLevel' => 0, 'PopularBrand' => 1])->orderBy('DisplayOrder')->get()->toArray(),
                'social_media' => Socialmedia::shown()->get(['id', 'name', 'sociallink'])->toArray(),
            ];
        });

        $objects = fn (array $rows) => collect($rows)->map(fn ($row) => (object) $row);

        // The cache is shared by all visitors, so brands hidden from the current
        // punchout client are removed here, after reading it.
        $brands = $header['brands'];
        $hiddenBrandIds = Brand::listHiddenForPunchoutIds();
        if ($hiddenBrandIds) {
            $hiddenKeys = Brand::whereIn('BrandId', $hiddenBrandIds)
                ->selectRaw('LOWER(UniqueKey) as UniqueKey')->pluck('UniqueKey')->all();
            $brands = array_values(array_filter($brands, fn ($row) => !in_array($row['UniqueKey'] ?? null, $hiddenKeys, true)));
        }

        // For tel: links: the phone number without spaces, e.g. +6562660802
        $header['settings']['phone_link'] = 'tel:' . preg_replace('/[^+\d]/', '', $header['settings']['company_phone']);

        return array_merge($header, [
            'main_menus' => $objects($header['main_menus']),
            'brands' => $objects($brands),
            'social_media' => $objects($header['social_media']),
        ]);
    }

    /** Footer menus with their sub menus (2 queries instead of 1 per menu). Same shape as before. */
    public static function footerMenus(): Collection
    {
        return collect(Cache::remember('site:footer-menus', self::TTL, function () {
            $menus = PageContent::where(['menu_type' => 5, 'display_status' => 1, 'parent_id' => 0])->orderBy('display_order')->get();

            $subMenus = PageContent::select('Id', 'parent_id', 'UniqueKey as url', 'EnTitle as title')
                ->where('display_status', 1)->whereIn('parent_id', $menus->pluck('Id'))
                ->orderBy('display_order')->get()->groupBy('parent_id');

            return $menus->map(fn ($menu) => [
                'id' => $menu->Id,
                'title' => $menu->EnTitle,
                'sub_menus' => ($subMenus->get($menu->Id) ?? collect())
                    ->map(fn ($s) => ['Id' => $s->Id, 'url' => $s->url, 'title' => $s->title])->values()->all(),
            ])->all();
        }));
    }

    /** Links in the bottom bar of the footer (menu_type 6): objects with UniqueKey and EnTitle. */
    public static function bottomMenus(): Collection
    {
        return collect(Cache::remember('site:bottom-menus', self::TTL, fn () => PageContent::select(['UniqueKey', 'EnTitle'])
            ->where(['menu_type' => 6, 'display_status' => 1])->orderBy('display_order')->get()->toArray()))
            ->map(fn ($row) => (object) $row);
    }

    public static function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
