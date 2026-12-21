<?php

namespace App\Http\Controllers\Admin;

use App\Models\MastheadImage;

/**
 * Admin > Banner Master (module 8): the home page banners. The home page shows the first two active
 * banners by display order (desktop image); the mobile app (v1 adbanners) lists all active banners
 * (mobile image). The screens are shared with the slider banners: see BannerAdminController.
 */
class MastheadImageController extends BannerAdminController
{
    protected function settings(): array
    {
        return [
            'model' => MastheadImage::class,
            'module' => 8,
            'url' => '/admin/banner_master',
            'title' => 'Manage Banner Master',
            'form_title' => 'Manage Masthead',
            'noun' => 'Banner',
            'ids_field' => 'mastheadimageid',
            'home_limit' => 2,
            'note' => 'The home page shows the first two active banners by display order; the mobile app shows all active banners.',
            'sizes' => ['EnBanimage' => '1920px x 225px', 'EnBanMobileimage' => '1920px x 450px'],
            'log' => 'Home page banners',
        ];
    }
}
