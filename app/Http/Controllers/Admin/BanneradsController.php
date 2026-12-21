<?php

namespace App\Http\Controllers\Admin;

use App\Models\Bannerads;

/**
 * Admin > Banner Ads (module 10): ads shown on one page of the site each (home, types, brands,
 * promotions, new arrivals, invoice, 404 page, any static page), as an image with a link or a video.
 * The screens are shared with the other banners: see BannerAdminController.
 */
class BanneradsController extends BannerAdminController
{
    protected function settings(): array
    {
        return [
            'model' => Bannerads::class,
            'module' => 10,
            'url' => '/admin/banner_ads',
            'title' => 'Manage Banner Ads',
            'form_title' => 'Manage Banner Ads',
            'noun' => 'Banner Ads',
            'ids_field' => 'banneradsid',
            'home_limit' => null,
            'home_badge' => false,
            'mobile_image' => false,
            'ads' => true,
            'note' => 'Each ad is shown on its page, with the other active ads of that page, by display order.',
            'sizes' => ['EnBanimage' => 'any width'],
            'log' => 'Banner ads',
        ];
    }
}
