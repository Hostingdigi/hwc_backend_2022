<?php

namespace App\Models;

use App\Models\Concerns\IsBanner;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Home page slider banners (promotions). The site's slider shows all active banners, by display_order
 * (EnBanimage); the mobile app (v1 homebanners) lists them too (EnBanMobileimage).
 */
class Promotions extends Model
{
    use HasFactory;
    use IsBanner;

    public $table = 'promotions';

    /** Folder under public/uploads */
    public const FOLDER = 'promotionsbanner';
}
