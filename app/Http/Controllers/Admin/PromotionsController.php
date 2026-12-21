<?php

namespace App\Http\Controllers\Admin;

use App\Models\Promotions;

/**
 * Admin > Promotions (module 9): the home page slider. The slider shows all active banners by display
 * order (desktop image); the mobile app (v1 homebanners) lists them too (mobile image). The screens are
 * shared with the Banner Master: see BannerAdminController.
 */
class PromotionsController extends BannerAdminController
{
    protected function settings(): array
    {
        return [
            'model' => Promotions::class,
            'module' => 9,
            'url' => '/admin/promotions',
            'title' => 'Manage Promotions',
            'form_title' => 'Manage Promotions',
            'noun' => 'Promotions',
            'ids_field' => 'promotionsid',
            'home_limit' => null,
            'note' => 'The home page slider and the mobile app show all active banners, by display order.',
            'sizes' => ['EnBanimage' => '1920px x 720px', 'EnBanMobileimage' => '1944px x 1180px'],
            'log' => 'Promotion banners',
        ];
    }
}
