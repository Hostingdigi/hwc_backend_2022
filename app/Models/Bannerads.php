<?php

namespace App\Models;

use App\Models\Concerns\IsBanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Ads shown on one page of the site (banner_ads): PageId is the page's URL key (static_pages.UniqueKey,
 * e.g. home, types, brands, promotions, new-arrival, invoice, page-not-found). An ad is an image
 * (EnBanimage, with ban_link) or a video (Video: the embed code, e.g. a YouTube iframe).
 */
class Bannerads extends Model
{
    use HasFactory;
    use IsBanner;

    public $table = 'banner_ads';

    /** Folder under public/uploads */
    public const FOLDER = 'bannerads';

    /** Old page keys the code used to look up, read together with the page's real key */
    private const OLD_KEYS = ['new-arrival' => ['newarrivals']];

    /** Active ads of a page, in display order */
    public function scopeOnPage(Builder $query, string $pageKey): Builder
    {
        return $query->whereIn('PageId', array_merge([$pageKey], self::OLD_KEYS[$pageKey] ?? []))->shown();
    }
}
