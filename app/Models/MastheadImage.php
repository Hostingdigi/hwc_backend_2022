<?php

namespace App\Models;

use App\Models\Concerns\IsBanner;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Home page banners (banner_master). The site shows the first two active banners, by display_order,
 * on the home page (EnBanimage); the mobile app (v1 adbanners) lists all active ones (EnBanMobileimage).
 */
class MastheadImage extends Model
{
    use HasFactory;
    use IsBanner;

    public $table = 'banner_master';

    /** Folder under public/uploads */
    public const FOLDER = 'bannermaster';
}
