<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A static page (static_pages), also used for the site's menus: menu_type says where it is listed
 * and parent_id under which heading. The page text is in ChContent; EnContent holds the "menu notes".
 * display_status: 0 in-active, 1 active, 2 deleted (kept so a delete can be traced and undone).
 */
class PageContent extends Model
{
    use HasFactory;

    public $table = 'static_pages';

    protected $primaryKey = 'Id';

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public const MENU_TYPES = [
        1 => 'Not in menu',
        2 => 'Main and Footer Menu',
        3 => 'Sub Menu',
        4 => 'Main Menu',
        5 => 'Footer Menu',
        6 => 'Footer Bottom Menu',
    ];

    public const BANNER_TYPES = [1 => 'Flash', 2 => 'Image'];

    /** Admin users that may edit the page (stored, not checked anywhere). */
    public const RIGHTS = [1 => 'Superadmin Only', 2 => 'hardwarecityonline', 5 => 'subadmin', 6 => 'pioneer', 8 => 'superstore', 9 => 'cckadmin'];

    /**
     * Pages the code looks up by their URL key (404 page, home meta, mobile app terms / FAQ / privacy,
     * menu items that open a route or a dropdown). They cannot be deleted and their URL cannot change.
     */
    public const SYSTEM_KEYS = [
        'page-not-found', 'home', 'about-hardwarecity', 'terms-and-conditions', 'privacy-policy', 'faq',
        'contact-us', 'feedback', 'types', 'brands', 'promotions', 'new-arrival', 'login', 'invoice', 'site-map',
    ];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('display_status', '!=', self::DELETED)->orWhereNull('display_status'));
    }

    public function isSystem(): bool
    {
        return in_array(strtolower((string) $this->UniqueKey), self::SYSTEM_KEYS, true);
    }

    public function menuTypeLabel(): string
    {
        return self::MENU_TYPES[(int) $this->menu_type] ?? '';
    }
}
