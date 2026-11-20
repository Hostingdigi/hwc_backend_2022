<?php

namespace App\Http\Middleware;

use App\Services\SiteLayout;
use Closure;
use Illuminate\Http\Request;

/**
 * Clears the cached menus / header / footer (SiteLayout) after the admin saves anything they are
 * built from. The admin screens update with bulk queries (no model events), so this is what makes
 * changes show on the site straight away instead of after the cache expires.
 */
class FlushSiteLayoutCache
{
    /** Admin sections whose data appears in the storefront header, menus or footer. */
    private const SECTIONS = ['category', 'brands', 'brand', 'static_pages', 'announcement', 'socialmedia', 'subadmin_settings'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD') && $this->isLayoutSection($request)) {
            SiteLayout::flush();
        }

        return $response;
    }

    private function isLayoutSection(Request $request): bool
    {
        foreach (self::SECTIONS as $section) {
            if ($request->is('admin/' . $section, 'admin/' . $section . '/*')) {
                return true;
            }
        }

        return false;
    }
}
